<?php

namespace App\Console\Commands;

use App\Enums\Permission as PermissionKey;
use App\Models\Permission;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('warepro:sync-permissions')]
#[Description('Add any permissions from the code catalog that are missing from the database')]
class SyncPermissions extends Command
{
    /**
     * Execute the console command.
     *
     * Existing rows keep their labels, so wording edited in the database is not overwritten.
     */
    public function handle(): int
    {
        $added = 0;

        foreach (PermissionKey::cases() as $permission) {
            $row = Permission::firstOrCreate(
                ['key' => $permission->value],
                ['group' => $permission->group(), 'label' => $permission->label()],
            );

            $added += (int) $row->wasRecentlyCreated;
        }

        $this->components->info("Permissions synced: {$added} added, ".count(PermissionKey::cases()).' in the catalog.');

        return self::SUCCESS;
    }
}
