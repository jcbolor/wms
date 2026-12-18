<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CurrentCustomer;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('warepro:create-admin {--company= : Company code, e.g. 88PB} {--company-name= : Company name, when the company is new} {--name= : Full name} {--email= : Sign-in email}')]
#[Description('Create (or reset) a company administrator. The password is always typed at the prompt, never passed as an option.')]
class CreateAdmin extends Command
{
    /**
     * Set up the first administrator on a server, where demo data and its factories are not installed.
     *
     * Running it again for the same email resets that user's password and makes sure they are an administrator.
     */
    public function handle(CurrentCustomer $currentCustomer, AuditLogger $auditLogger): int
    {
        $this->call('warepro:sync-permissions');

        $code = strtoupper($this->option('company') ?: text('Company code', placeholder: 'e.g. 88PB', required: true));
        $customer = Customer::query()->where('code', $code)->first();
        $companyName = $customer?->name ?? ($this->option('company-name') ?: text('Company name (new company)', required: true));

        $email = strtolower($this->option('email') ?: text('Sign-in email', required: true));
        $existing = User::query()->where('email', $email)->first();
        $name = $existing?->name ?? ($this->option('name') ?: text('Full name', required: true));
        $plain = password('Password (at least 8 characters)', required: true);

        $validator = Validator::make(
            ['company' => $code, 'company_name' => $companyName, 'name' => $name, 'email' => $email, 'password' => $plain],
            [
                'company' => ['required', 'string', 'max:20', 'alpha_dash'],
                'company_name' => ['required', 'string', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', Password::defaults()],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }
        if ($existing && $existing->customer_id !== $customer?->id) {
            $this->components->error("{$email} already belongs to another company.");

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($customer, $code, $companyName, $existing, $email, $name, $plain, $currentCustomer, $auditLogger): User {
            $customer ??= Customer::create(['code' => $code, 'name' => $companyName, 'is_active' => true]);
            app(DefaultRolesSeeder::class)->forCustomer($customer);

            return $currentCustomer->runAs($customer->id, function () use ($customer, $existing, $email, $name, $plain, $auditLogger): User {
                $user = $existing ?? new User;
                $user->forceFill(['customer_id' => $customer->id, 'name' => $name, 'email' => $email, 'password' => $plain, 'is_active' => true])->save();

                if ($existing) {
                    $auditLogger->record('auth.password_reset', $customer->id, $user);
                }

                $administrator = Role::query()->where('code', 'administrator')->value('id');
                $user->syncRoles(array_values(array_unique([...$user->roles()->pluck('roles.id')->all(), $administrator])));

                return $user;
            });
        });

        $this->components->info(($existing ? 'Password reset for ' : 'Administrator created: ')."{$user->email} ({$companyName}). Sign in at ".url('/login'));

        return self::SUCCESS;
    }
}
