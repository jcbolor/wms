<?php

use App\Enums\Permission;

it('requires a description for a new product', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);

    $this->actingAs($manager)->postJson('/api/products', ['code' => 'P-NEW', 'name' => 'New product'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['description' => 'Enter a description.']);

    $this->postJson('/api/products', ['code' => 'P-NEW', 'name' => 'New product', 'description' => 'Polarised sport sunglasses'])
        ->assertCreated()
        ->assertJsonPath('data.description', 'Polarised sport sunglasses');
});
