<?php

use App\Enums\Permission;
use App\Models\DocumentSequence;

it('shows the defaults until a customer saves its own settings', function () {
    $this->actingAs(userWithPermissions([Permission::SettingsManage]))->getJson('/api/settings')
        ->assertOk()
        ->assertJsonPath('data.allocation_strategy', config('warepro.settings.allocation_strategy'))
        ->assertJsonPath('data.document_prefixes.receipt', config('warepro.document_prefixes.receipt'));
});

it('saves settings and document prefixes, which new numbers then use', function () {
    $admin = userWithPermissions([Permission::SettingsManage]);

    $this->actingAs($admin)->putJson('/api/settings', [
        'allocation_strategy' => 'fefo',
        'over_receipt_tolerance_percent' => 5,
        'require_receiving_check' => false,
        'require_pack_verification' => true,
        'create_backorders' => false,
        'duplicate_reference_days' => 14,
        'email_notifications' => false,
        'notification_history_days' => 60,
        'document_prefixes' => ['receipt' => 'gr'],
    ])->assertOk()->assertJsonPath('data.allocation_strategy', 'fefo')->assertJsonPath('data.document_prefixes.receipt', 'GR');

    expect(asCustomer($admin->customer, fn () => DocumentSequence::next('receipt')))->toBe('GR-000001')
        ->and(asCustomer($admin->customer, fn () => DocumentSequence::next('receipt')))->toBe('GR-000002');
});

it('returns 403 without the settings permission', function () {
    $this->actingAs(userWithPermissions([Permission::MasterDataManage]))->getJson('/api/settings')->assertForbidden();
});
