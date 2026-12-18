<?php

namespace App\Http\Requests;

use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::defaults()],
            'is_active' => ['boolean'],
            'role_ids' => ['array'],
            'role_ids.*' => ['integer', 'distinct', Rule::exists('roles', 'id')->where('customer_id', app(CurrentCustomer::class)->id())],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Another user already signs in with this email.',
            'role_ids.*.exists' => 'One of the selected roles does not exist.',
        ];
    }
}
