<?php

beforeEach(fn () => $this->withoutVite());

it('serves the app shell for app pages', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertViewIs('app')
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('rel="manifest"', false);
})->with(['/', '/login', '/dashboard', '/some/deep/link']);

it('does not serve the app shell for API paths', function () {
    $this->getJson('/api/does-not-exist')->assertNotFound();
});
