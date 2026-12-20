<?php

test('uses the dark theme by default when no appearance cookie is set', function () {
    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false);
});

test('respects an explicit light appearance cookie', function () {
    $response = $this->withUnencryptedCookie('appearance', 'light')
        ->get(route('login'));

    $response->assertOk()
        ->assertSee('<meta name="color-scheme" content="light">', false);

    expect($response->getContent())->not->toContain('class="dark"');
});

test('supports the system appearance cookie', function () {
    $response = $this->withUnencryptedCookie('appearance', 'system')
        ->get(route('login'));

    $response->assertOk()
        ->assertSee('<meta name="color-scheme" content="light dark">', false);
});

test('falls back to the dark theme for an unknown appearance cookie', function () {
    $response = $this->withUnencryptedCookie('appearance', 'sepia')
        ->get(route('login'));

    $response->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false);
});
