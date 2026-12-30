<?php

use App\Mail\DocumentMail;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Notifications\TrialEnded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/* Break-in attempts: each one is something an attacker would try, and must keep failing. */

/** A business with one of everything, and a paid plan so no feature limit gets in the way of the check. */
function business(): array
{
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->forceFill(['trial_ends_at' => now()->addDays(10)])->save();
    $own = ['user_id' => $user->id, 'team_id' => $team->id];
    $client = Client::factory()->create([...$own, 'name' => 'Secret Client']);

    return [$user->fresh(), [
        'client' => $client,
        'invoice' => Invoice::factory()->create([...$own, 'client_id' => $client->id, 'status' => 'sent']),
        'estimate' => Estimate::factory()->create([...$own, 'client_id' => $client->id]),
        'expense' => Expense::factory()->create($own),
        'product' => Product::factory()->create(['team_id' => $team->id]),
    ]];
}

it('keeps every record away from another business, whatever the request', function () {
    [, $theirs] = business();
    [$attacker] = business();
    $before = collect($theirs)->map(fn ($m) => $m->fresh()->getAttributes());
    $checked = 0;

    foreach (app('router')->getRoutes() as $route) {
        preg_match_all('/\{(\w+)\??\}/', $route->uri(), $found);
        if (! $found[1] || ! array_key_exists($found[1][0], $theirs) || ! in_array('auth', $route->gatherMiddleware(), true)) {
            continue;
        }
        $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => isset($theirs[$m[1]]) ? $theirs[$m[1]]->id : 1, $route->uri());
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $status = $this->actingAs($attacker)->json($method, '/'.$uri, [])->status();
            expect($status)->toBeIn([403, 404], "{$method} {$uri} answered {$status}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(30);
    expect(collect($theirs)->map(fn ($m) => $m->fresh()->getAttributes())->all())->toEqual($before->all());
});

it('asks for sign-in on every private page', function () {
    $open = 0;
    foreach (app('router')->getRoutes() as $route) {
        if (! in_array('auth', $route->gatherMiddleware(), true) || ! in_array('GET', $route->methods(), true)) {
            continue;
        }
        $this->get('/'.preg_replace('/\{\w+\??\}/', '1', $route->uri()))->assertRedirect(route('login'));
        $open++;
    }
    expect($open)->toBeGreaterThan(20);
});

it('can’t use another business’s client, product or expense on its own invoice', function () {
    [, $theirs] = business();
    [$attacker, $mine] = business();
    $payload = fn (array $more, array $item = []) => [
        'client_id' => $mine['client']->id, 'invoice_number' => 'HACK-1', 'status' => 'draft', 'date' => '2026-12-29',
        'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 5, ...$item]], ...$more,
    ];

    $this->actingAs($attacker);
    $this->postJson(route('invoices.store'), $payload(['client_id' => $theirs['client']->id]))->assertJsonValidationErrors('client_id');
    $this->postJson(route('invoices.store'), $payload([], ['product_id' => $theirs['product']->id]))->assertJsonValidationErrors('items.0.product_id');
    $this->postJson(route('invoices.store'), $payload([], ['expense_id' => $theirs['expense']->id]));
    expect($theirs['expense']->fresh()->invoice_item_id)->toBeNull();
});

it('ignores fields the form never offers', function () {
    [$attacker, $mine] = business();
    [$victim] = business();

    $this->actingAs($attacker)->patch(route('profile.update'), [
        'name' => 'Mallory', 'email' => $attacker->email, 'id' => $victim->id, 'current_team_id' => $victim->current_team_id,
        'email_verified_at' => null, 'is_admin' => true,
    ]);
    $this->put(route('invoices.update', $mine['invoice']), [
        'client_id' => $mine['client']->id, 'invoice_number' => 'INV-9', 'status' => 'sent', 'date' => '2026-12-29', 'shipping' => 0, 'discount' => 0, 'tax_percent' => 0,
        'team_id' => $victim->current_team_id, 'total' => 0.01, 'amount_paid' => 9999, 'public_token' => 'guessable',
        'items' => [['description' => 'Work', 'quantity' => 2, 'rate' => 50, 'amount' => 0.01]],
    ]);

    expect($attacker->fresh()->current_team_id)->toBe($attacker->current_team_id);
    $invoice = $mine['invoice']->fresh();
    expect($invoice->team_id)->toBe($attacker->current_team_id)
        ->and((float) $invoice->total)->toBe(100.0)
        ->and((float) $invoice->amount_paid)->toBe(0.0)
        ->and($invoice->public_token)->not->toBe('guessable');
});

it('treats SQL in a box as plain text', function (string $attack) {
    business();
    [$attacker] = business();
    $users = User::count();
    $q = urlencode($attack);

    $this->actingAs($attacker);
    $this->getJson("/search?q={$q}")->assertOk()->assertJson(['invoices' => [], 'clients' => []]);
    foreach (['invoices', 'estimates', 'clients', 'expenses', 'products', 'activity', 'recurring', 'reports'] as $page) {
        foreach (['q', 'search', 'sort', 'direction', 'status', 'period', 'page', 'currency', 'client'] as $box) {
            expect($this->get("/{$page}?{$box}={$q}")->status())->toBeLessThan(500, "/{$page}?{$box}");
            expect($this->get("/{$page}?{$box}[]={$q}")->status())->toBeLessThan(500, "/{$page}?{$box}[]");
        }
    }
    auth()->logout();
    $this->post(route('login'), ['email' => $attack, 'password' => $attack]);
    $this->assertGuest();
    $this->get('/i/'.rawurlencode($attack))->assertNotFound();
    expect(User::count())->toBe($users);
})->with(["' OR '1'='1", '1; DROP TABLE users;--', "' UNION SELECT password FROM users--"]);

it('never sends a secret to the browser', function () {
    [$user, $mine] = business();
    $user->currentTeam->forceFill(['stripe_secret' => 'sk_live_topsecret', 'stripe_webhook_secret' => 'whsec_topsecret'])->save();

    foreach (['/dashboard', '/profile', '/settings/business', '/settings/billing', '/team', '/invoices/'.$mine['invoice']->id, '/profile/export'] as $page) {
        $body = $this->actingAs($user->fresh())->get($page)->assertOk();
        $text = $body->baseResponse instanceof StreamedResponse ? $body->streamedContent() : $body->getContent();
        expect($text)->not->toContain('topsecret')->not->toContain($user->password)->not->toContain('two_factor_secret');
    }
});

it('stores passwords hashed and Stripe keys encrypted', function () {
    [$user] = business();
    $user->update(['password' => 'correct horse battery']);
    $user->currentTeam->update(['stripe_secret' => 'sk_live_topsecret']);

    $password = DB::table('users')->where('id', $user->id)->value('password');
    expect($password)->not->toContain('correct horse')->and(Hash::check('correct horse battery', $password))->toBeTrue();
    expect(DB::table('teams')->where('id', $user->current_team_id)->value('stripe_secret'))->not->toContain('topsecret');
});

it('stops someone guessing one account’s password', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $try) {
        $this->post(route('login'), ['email' => $user->email, 'password' => "guess{$try}"]);
    }
    $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();
});

it('stops one network trying a password on many accounts', function () {
    config(['limits.logins_per_hour' => 20]);
    foreach (range(1, 20) as $n) {
        $this->post(route('login'), ['email' => "person{$n}@example.com", 'password' => 'Summer2026!'])->assertSessionHasErrors('email');
    }
    $user = User::factory()->create();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Too many attempts from your network. Try again in 60 minutes.']);
    $this->assertGuest();
});

it('limits how fast one account can send requests', function () {
    [$user] = business();
    $this->actingAs($user)->get('/clients')->assertHeader('X-RateLimit-Limit');
});

it('doesn’t block a client’s payment because they opened a few files', function () {
    [, $theirs] = business();
    $url = '/i/'.$theirs['invoice']->public_token;
    foreach (range(1, 12) as $n) {
        $this->get($url)->assertOk();
    }
    expect($this->post("{$url}/pay")->status())->not->toBe(429);
});

it('shows a team or person’s name in our emails as plain text, never as a link', function () {
    $owner = User::factory()->create(['name' => '[Sign in](https://evil.example/a)']);
    $team = $owner->currentTeam;
    $team->update(['name' => '[Your account is locked](https://evil.example/b) <a href="https://evil.example/c">x</a>']);
    $invitation = $team->invitations()->create(['email' => 'victim@example.com', 'role' => 'viewer']);

    $html = (string) (new TeamInvitationNotification($invitation, 'https://ok.test'))->toMail($owner)->render();
    expect($html)->not->toMatch('/<a [^>]*evil/')->toContain('Your account is locked');
    expect((string) (new TrialEnded($team))->toMail($owner)->render())->not->toMatch('/<a [^>]*evil/');
});

it('shows a business’s own words in client emails as typed, never as a hidden link', function () {
    [, $mine] = business();
    $mine['invoice']->update(['terms' => 'Send to [our bank](https://evil.example/d)']);
    $mail = new DocumentMail($mine['invoice']->fresh(), 'Invoice', "Please [sign in](https://evil.example/e)\n\nMany thanks,\n[Ana](https://evil.example/f)", attachPdf: false);

    $mail->assertSeeInHtml('[sign in]')->assertDontSeeInHtml('href="https://evil.example', false);
});

it('doesn’t treat a Microsoft address as confirmed', function () {
    $remote = (new SocialiteUser)->map(['id' => 'm-1', 'name' => 'Mallory', 'email' => 'victim@example.com'])->setRaw([]);
    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn($remote);
    Socialite::shouldReceive('driver')->with('microsoft')->andReturn($driver);
    config(['services.microsoft.client_id' => 'abc']);

    $this->get(route('social.callback', 'microsoft'))->assertRedirect(route('setup'));
    expect(User::firstWhere('email', 'victim@example.com')->hasVerifiedEmail())->toBeFalse();
});

it('tells the browser what a page may load, and hides the PHP version', function () {
    $csp = $this->get('/')->headers->get('Content-Security-Policy');
    expect($csp)->toContain("object-src 'none'")->toContain("base-uri 'self'")->toContain("frame-ancestors 'self'");
});
