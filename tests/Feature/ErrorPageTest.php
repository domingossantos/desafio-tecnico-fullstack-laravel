<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('missing page renders the app error page with 404 status', function () {
    $this->get('/nao-existe')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 404));
});

test('supported error statuses render the app error page', function (int $status) {
    Route::get("/test-error-{$status}", fn () => abort($status));

    $this->get("/test-error-{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', $status));
})->with([403, 419, 500, 503]);

test('validation errors are not intercepted by the error page', function () {
    Route::get('/test-error-422', fn () => validator([], [
        'email' => ['required'],
    ])->validate());

    $this->getJson('/test-error-422')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('inertia validation errors redirect with session errors without error page', function () {
    Route::get('/test-error-422', fn () => validator([], [
        'email' => ['required'],
    ])->validate());

    $this->withHeader('X-Inertia', 'true')
        ->get('/test-error-422')
        ->assertStatus(302)
        ->assertSessionHasErrors('email');
});

test('inertia json requests still render the error page for supported statuses', function () {
    Route::get('/test-error-404', fn () => abort(404));

    $this->withHeaders([
        'X-Inertia' => 'true',
        'Accept' => 'application/json',
    ])
        ->get('/test-error-404')
        ->assertNotFound()
        ->assertJsonPath('component', 'error')
        ->assertJsonPath('props.status', 404);
});

test('json requests keep the default json error response', function () {
    $this->getJson('/nao-existe')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

test('500 in local debug keeps the default debug response instead of error page', function () {
    $this->app['env'] = 'local';
    config(['app.debug' => true]);

    Route::get('/test-error-500-debug', fn () => abort(500, 'Falha de teste'));

    $this->get('/test-error-500-debug')
        ->assertStatus(500)
        ->assertSee('<title>Server Error</title>', false)
        ->assertDontSee('data-page=', false)
        ->assertDontSee('id="app"', false);
});

test('preserves relevant headers from the original error response', function () {
    Route::get('/test-error-503-headers', fn () => abort(503, '', [
        'Retry-After' => '60',
        'Cache-Control' => 'no-store',
        'X-Frame-Options' => 'DENY',
    ]));

    $response = $this->get('/test-error-503-headers')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 503));

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('inertia requests for 500 and 503 receive error page payload with header and status', function (int $status) {
    Route::get("/test-error-inertia-{$status}", fn () => abort($status));

    $this->withHeaders([
        'X-Inertia' => 'true',
        'Accept' => 'application/json',
    ])
        ->get("/test-error-inertia-{$status}")
        ->assertStatus($status)
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'error')
        ->assertJsonPath('props.status', $status);
})->with([500, 503]);

test('error page respects the appearance cookie on first paint', function () {
    $response = $this->withUnencryptedCookie('appearance', 'light')
        ->get('/nao-existe');

    $response
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 404)
            ->where('appearance', 'light'));

    $response->assertSee('<meta name="color-scheme" content="light">', false);

    expect($response->getContent())
        ->not->toMatch('/<html[^>]*\bclass="[^"]*dark/');
});
