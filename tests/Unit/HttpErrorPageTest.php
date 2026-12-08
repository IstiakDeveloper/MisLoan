<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Models\LoanApplication;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

it('serves a standalone Bengali page for a missing link and hides framework details', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()->assertViewIs('errors.http')
        ->assertSee('পেজ খুঁজে পাওয়া যায়নি')->assertSee('href="/"', false)
        ->assertDontSee('this-page-does-not-exist')->assertDontSee('data-page');

    Route::get('/testing/missing-model', fn () => throw (new ModelNotFoundException)->setModel(LoanApplication::class, [123]));
    $this->get('/testing/missing-model')->assertNotFound()->assertDontSee('LoanApplication');
});

it('displays explicit client errors as text on direct and Inertia visits', function () {
    Route::get('/testing/missing-member', fn () => abort(404, 'Member is missing.'));
    $this->get('/testing/missing-member')->assertNotFound()->assertSee('Member is missing.');

    $message = 'এই দফার তথ্য বদলেছে।';
    Route::patch('/testing/conflict', fn () => abort(409, $message));
    $this->patch('/testing/conflict', [], ['X-Inertia' => 'true', 'Accept' => 'text/html'])
        ->assertStatus(409)->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errors/HttpError')
        ->assertJsonPath('props.status', 409)->assertJsonPath('props.message', $message)
        ->assertJsonPath('props.errors.error', $message);
});

it('keeps the status and headers for browser errors', function (int $code) {
    Route::get('/testing/http-error', fn () => abort($code, '', ['Retry-After' => '30']));
    $this->get('/testing/http-error')->assertStatus($code)->assertHeader('Retry-After', '30')
        ->assertSee("HTTP {$code}")->assertViewIs('errors.http');
})->with([400, 401, 403, 408, 410, 413, 415, 419, 422, 423, 429, 451, 499, 500, 502, 503, 504, 507, 599]);

it('keeps the allowed methods on a routing error', function () {
    Route::post('/testing/post-only', fn () => 'ok');
    $this->get('/testing/post-only')->assertStatus(405)->assertHeader('Allow', 'POST')->assertSee('HTTP 405');
});

it('shows a safe server error even with debug enabled', function () {
    config(['app.debug' => true]);
    Route::get('/testing/server-error', fn () => throw new RuntimeException('internal-diagnostic'));
    $this->get('/testing/server-error')->assertStatus(500)->assertSee('সার্ভারে সমস্যা হয়েছে')->assertDontSee('internal-diagnostic');
    $this->get('/testing/server-error', ['X-Inertia' => 'true'])->assertStatus(500)
        ->assertJsonPath('component', 'errors/HttpError')->assertDontSee('internal-diagnostic');
});

it('serves session expiry and leaves normal authentication and form redirects working', function () {
    Route::post('/testing/expired', fn () => throw new TokenMismatchException);
    Route::get('/testing/auth', fn () => throw new AuthenticationException);
    Route::post('/testing/invalid', fn () => throw ValidationException::withMessages(['amount' => 'পরিমাণ লিখুন।']));
    $this->post('/testing/expired')->assertStatus(419)->assertSee('লগইন করুন');
    $this->get('/testing/auth')->assertRedirect(route('login'));
    $this->from('/testing/form')->post('/testing/invalid')->assertRedirect('/testing/form')->assertSessionHasErrors('amount');
    $this->postJson('/testing/invalid')->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('keeps API and JSON errors machine readable', function () {
    $this->get('/api/this-page-does-not-exist', ['Accept' => 'text/html'])
        ->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('component');
    $this->getJson('/this-page-does-not-exist')
        ->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('component');
});

it('serves maintenance to direct, Inertia and JSON requests', function () {
    Route::get('/testing/maintenance', fn () => 'ok')->middleware(CheckMaintenanceMode::class);
    Cache::put('site_maintenance', true);
    $this->get('/testing/maintenance')->assertStatus(503)->assertSee('WhatsApp');
    $this->get('/testing/maintenance', ['X-Inertia' => 'true'])->assertStatus(503)
        ->assertJsonPath('props.title', 'সাইট রক্ষণাবেক্ষণে রয়েছে')->assertJsonPath('props.action.href', 'https://wa.me/8801717893432');
    $this->getJson('/testing/maintenance')->assertStatus(503)->assertJsonStructure(['message']);
});
