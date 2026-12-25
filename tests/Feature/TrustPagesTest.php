<?php

use App\Mail\ServerErrorAlert;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

// Error pages, Privacy and Terms, the home page and "Download my data"

it('shows the home, privacy and terms pages to everyone', function (string $url, string $component) {
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/', 'Welcome'],
    ['/privacy', 'Legal/Privacy'],
    ['/terms', 'Legal/Terms'],
]);

it('tells the legal pages who runs the service', function () {
    config(['app.legal_name' => 'Acme Ltd.', 'app.contact_email' => 'privacy@acme.test']);

    $this->get('/privacy')->assertInertia(fn ($page) => $page
        ->where('company', 'Acme Ltd.')
        ->where('contactEmail', 'privacy@acme.test')
        ->has('updated'));
});

it('shows the app error page for a missing page', function () {
    $this->get('/no-such-page')->assertNotFound()
        ->assertInertia(fn ($page) => $page->component('Error')->where('status', 404)->has('appVersion'));
});

it('shows the app error page for a forbidden page', function () {
    $owner = User::factory()->create();
    $viewer = User::factory()->create();
    $owner->currentTeam->users()->attach($viewer, ['role' => 'viewer']);
    $viewer->switchTeam($owner->currentTeam);

    $this->actingAs($viewer)->get('/invoices/create')->assertForbidden()
        ->assertInertia(fn ($page) => $page->component('Error')->where('status', 403));
});

it('shows the app error page for server errors when debug is off', function () {
    config(['app.debug' => false]);
    Route::get('/boom', fn () => throw new RuntimeException('boom'))->middleware('web');

    $this->get('/boom')->assertStatus(500)
        ->assertInertia(fn ($page) => $page->component('Error')->where('status', 500));
});

it('keeps the stack trace for server errors when debug is on', function () {
    config(['app.debug' => true]);
    Route::get('/boom', fn () => throw new RuntimeException('boom'))->middleware('web');

    $this->get('/boom')->assertStatus(500)->assertDontSee('"component":"Error"', false);
});

it('shows the maintenance page', function () {
    $this->artisan('down')->assertSuccessful();

    try {
        $this->get('/')->assertStatus(503)
            ->assertInertia(fn ($page) => $page->component('Error')->where('status', 503));
    } finally {
        $this->artisan('up');
    }
});

it('leaves JSON errors as JSON', function () {
    $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
});

it('downloads the account and the teams it owns as JSON', function () {
    $user = User::factory()->create(['name' => 'Pat Owner']);
    $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'name' => 'Northwind']);
    Invoice::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'client_id' => $client->id, 'invoice_number' => 'INV-7']);
    $user->currentTeam->forceFill(['stripe_secret' => 'sk_test_secret'])->save();

    // A team they were invited to: listed by name only
    $other = User::factory()->create();
    $other->currentTeam->update(['name' => 'Someone Else']);
    Invoice::factory()->create(['user_id' => $other->id, 'team_id' => $other->current_team_id, 'invoice_number' => 'NOT-MINE']);
    $other->currentTeam->users()->attach($user, ['role' => 'viewer']);

    $response = $this->actingAs($user)->get('/profile/export')->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('attachment; filename="involeaf-data-');
    $body = $response->getContent();
    $data = json_decode($body, true);

    expect($data['account']['name'])->toBe('Pat Owner')
        ->and($data['teams_you_own'])->toHaveCount(1)
        ->and($data['teams_you_own'][0]['clients'][0]['name'])->toBe('Northwind')
        ->and($data['teams_you_own'][0]['invoices'][0]['invoice_number'])->toBe('INV-7')
        ->and($data['teams_you_belong_to'])->toBe([['name' => 'Someone Else', 'role' => 'viewer']])
        ->and($body)->not->toContain('NOT-MINE')
        ->and($body)->not->toContain('sk_test_secret')
        ->and($body)->not->toContain('public_token')
        ->and($body)->not->toContain('password');
});

it('needs a signed-in user to download data', function () {
    $this->get('/profile/export')->assertRedirect('/login');
});

it('gives server errors a reference code on the page and in the log (#160)', function () {
    config(['app.debug' => false]);
    Route::get('/boom', fn () => throw new RuntimeException('boom'))->middleware('web');
    $logged = null;
    Log::listen(function ($event) use (&$logged) {
        $logged = $event->context['ref'] ?? $logged;
    });

    $this->get('/boom')->assertStatus(500)
        ->assertInertia(fn ($page) => $page->component('Error')->where('reference', fn ($ref) => is_string($ref) && strlen($ref) === 8 && $ref === $logged));
});

it('shows no reference on pages that are not server errors', function () {
    $this->get('/no-such-page')->assertNotFound()->assertInertia(fn ($page) => $page->where('reference', null));
});

it('emails the alert address once an hour for the same server error (#160)', function () {
    Mail::fake();
    config(['app.debug' => false, 'app.alert_email' => 'alerts@example.com']);
    Route::get('/boom', fn () => throw new RuntimeException('boom'))->middleware('web');

    $this->get('/boom')->assertStatus(500);
    $this->get('/boom')->assertStatus(500);

    Mail::assertSent(ServerErrorAlert::class, 1);
    Mail::assertSent(ServerErrorAlert::class, fn ($mail) => $mail->hasTo('alerts@example.com')
        && collect($mail->lines)->contains(fn ($line) => str_contains($line, 'RuntimeException: boom'))
        && collect($mail->lines)->contains('Reference: '.$mail->reference));
});

it('sends no alert without an alert address, or for a missing page', function () {
    Mail::fake();
    config(['app.debug' => false]);
    Route::get('/boom', fn () => throw new RuntimeException('boom'))->middleware('web');
    $this->get('/boom')->assertStatus(500);

    config(['app.alert_email' => 'alerts@example.com']);
    $this->get('/no-such-page')->assertNotFound();

    Mail::assertNothingSent();
});
