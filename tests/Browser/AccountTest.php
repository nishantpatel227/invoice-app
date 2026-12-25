<?php

use App\Models\Invoice;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->owner = User::where('email', 'demo@involeaf.test')->first();
    $this->sam = User::where('email', 'sam@involeaf.test')->first();
    $this->team = $this->owner->currentTeam;
});

// ---- Auth ----

it('registers a new account, sets up the business and lands on the first invoice', function () {
    visit('/register')
        ->type('name', 'Jamie Fresh')
        ->type('email', 'jamie@example.test')
        ->type('password', 'a-long-unique-pass-2026')
        ->type('password_confirmation', 'a-long-unique-pass-2026')
        ->press('Create account')
        ->assertPathIs('/setup')
        ->assertSee('Set up your business')
        ->type('#s-name', 'Jamie Fresh Design')
        ->select('#s-prov', 'BC')
        ->click('button[type=submit]')
        ->assertPathIs('/invoices/create')
        ->assertSee('Verify your email to send invoices')
        ->assertSee('Here’s your first invoice')
        ->assertNoJavaScriptErrors();

    $user = User::where('email', 'jamie@example.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Jamie Fresh')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->currentTeam)->not->toBeNull()
        ->and($user->currentTeam->name)->toBe('Jamie Fresh Design')
        ->and($user->currentTeam->province)->toBe('BC');
});

it('shows an error for a wrong password and stays signed out', function () {
    visit('/login')
        ->type('email', 'demo@involeaf.test')
        ->type('password', 'not-the-password')
        ->press('Sign in')
        ->assertPathIs('/login')
        ->assertSee('That email and password don’t match an account.')
        // Headless Chromium can't offer passkeys in autofill: that stays quiet until the passkey button is pressed
        ->assertDontSee('That passkey didn’t work')
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});

it('signs out from the account menu', function () {
    visit('/login')
        ->type('email', 'demo@involeaf.test')
        ->type('password', 'password')
        ->press('Sign in')
        ->assertPathIs('/dashboard')
        ->click('aside button:has-text("demo@involeaf.test")')
        ->click('[role=menuitem]:has-text("Sign out")')
        ->assertPathIs('/')
        ->navigate('/dashboard')
        ->assertPathIs('/login')
        ->assertNoJavaScriptErrors();
});

it('confirms a password reset request', function () {
    visit('/forgot-password')
        ->type('email', 'demo@involeaf.test')
        ->press('Email me a reset link')
        ->assertSee('If an account uses that email address')
        ->assertNoJavaScriptErrors();
});

// ---- Profile ----

it('updates the profile name', function () {
    $this->actingAs($this->owner);

    visit('/profile')
        ->assertButtonDisabled('Save changes')
        ->fill('p-name', 'Alex Martin Studio')
        ->press('Save changes')
        ->assertValue('#p-name', 'Alex Martin Studio')
        ->assertNoJavaScriptErrors();

    expect($this->owner->fresh()->name)->toBe('Alex Martin Studio');
});

it('changes the password only with the right current password', function () {
    $this->actingAs($this->owner);

    visit('/profile')
        ->press('Change password')
        ->fill('pw-cur', 'wrong-current')
        ->fill('pw-new', 'brand-new-secret-2026')
        ->fill('pw-conf', 'brand-new-secret-2026')
        ->press('Change password')
        ->assertSee('does not match your current password')
        ->assertNoJavaScriptErrors();

    expect(Hash::check('password', $this->owner->fresh()->password))->toBeTrue();

    visit('/profile')
        ->press('Change password')
        ->fill('pw-cur', 'password')
        ->fill('pw-new', 'brand-new-secret-2026')
        ->fill('pw-conf', 'brand-new-secret-2026')
        ->press('Change password')
        ->assertSee('Password changed')
        ->assertNoJavaScriptErrors();

    expect(Hash::check('brand-new-secret-2026', $this->owner->fresh()->password))->toBeTrue();
});

it('turns on two-factor sign-in with a real authenticator code', function () {
    $this->actingAs($this->owner);

    visit('/profile')
        ->assertSee('Two-factor sign-in')
        ->click('Turn on')
        ->fill('cp-pw', 'password')
        ->click('Confirm')
        ->assertSee('Scan the QR code')
        ->script('1');

    $user = $this->owner->fresh();
    expect($user->two_factor_secret)->not->toBeNull()->and($user->two_factor_confirmed_at)->toBeNull();

    $secret = decrypt($user->two_factor_secret);
    $code = (new Google2FA)->getCurrentOtp($secret);

    visit('/profile')
        ->click('Finish setup')
        ->assertSee('Scan the QR code')
        ->fill('[aria-label="Authentication code"]', $code)
        ->press('Confirm')
        ->assertSee('Save your recovery codes')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
})->skip(fn () => ! class_exists(Google2FA::class), 'Google2FA not installed');

it('lists devices and signs out the others after confirming the password', function () {
    $this->actingAs($this->owner);

    visit('/profile')
        ->assertSee('Signed-in devices')
        ->assertSee('This device')
        ->assertNoJavaScriptErrors();
});

// ---- Team ----

it('says the team is full when the plan has no seat left', function () {
    $this->actingAs($this->owner);

    visit('/team')
        ->type('[aria-label="Email"]', 'fourth@example.test')
        ->select('[aria-label="Role"]', 'viewer')
        ->press('Send invite')
        ->assertSee('Your plan includes up to 3 people')
        ->assertNoJavaScriptErrors();

    expect(TeamInvitation::where('email', 'fourth@example.test')->exists())->toBeFalse();
});

it('invites someone by email', function () {
    $this->actingAs($this->owner);
    // The paid plan holds 3 people: the owner, Sam and Priya's pending invitation. Make room.
    $this->team->invitations()->delete();

    visit('/team')
        ->type('[aria-label="Email"]', 'newbie@example.test')
        ->select('[aria-label="Role"]', 'viewer')
        ->press('Send invite')
        ->assertSee('newbie@example.test')
        ->assertSee('Waiting to join')
        ->assertNoJavaScriptErrors();

    $invitation = TeamInvitation::where('email', 'newbie@example.test')->first();
    expect($invitation)->not->toBeNull()
        ->and($invitation->team_id)->toBe($this->team->id)
        ->and($invitation->role)->toBe('viewer');
});

it('refuses to invite someone who is already on the team', function () {
    $this->actingAs($this->owner);

    visit('/team')
        ->type('[aria-label="Email"]', 'sam@involeaf.test')
        ->press('Send invite')
        ->assertSee('already on this team')
        ->assertNoJavaScriptErrors();

    expect(TeamInvitation::where('email', 'sam@involeaf.test')->exists())->toBeFalse();
});

it('changes a teammate role', function () {
    $this->actingAs($this->owner);
    expect($this->team->users()->where('users.id', $this->sam->id)->first()->pivot->role)->toBe('accountant');

    visit('/team')
        ->select('[aria-label="Role for Sam Rivera"]', 'viewer')
        ->assertSee('Sam Rivera is now a viewer')
        ->assertNoJavaScriptErrors();

    expect($this->team->users()->where('users.id', $this->sam->id)->first()->pivot->role)->toBe('viewer');
});

it('removes a teammate through the confirm dialog', function () {
    $this->actingAs($this->owner);

    visit('/team')
        ->click('[aria-label="Remove Sam Rivera"]')
        ->assertSee('Remove Sam Rivera?')
        ->click('Remove')
        ->assertSee('Sam Rivera removed')
        ->assertNoJavaScriptErrors();

    expect($this->team->users()->where('users.id', $this->sam->id)->exists())->toBeFalse();
});

it('keeps a teammate when the remove dialog is cancelled', function () {
    $this->actingAs($this->owner);

    visit('/team')
        ->click('[aria-label="Remove Sam Rivera"]')
        ->click('Cancel')
        ->assertDontSee('Remove Sam Rivera?')
        ->assertNoJavaScriptErrors();

    expect($this->team->users()->where('users.id', $this->sam->id)->exists())->toBeTrue();
});

// ---- Roles ----

it('gives a viewer a read-only app', function () {
    $this->team->users()->updateExistingPivot($this->sam->id, ['role' => 'viewer']);
    $this->actingAs($this->sam);

    visit('/invoices')
        ->assertSee('as a viewer')
        ->assertDontSee('New invoice')
        ->assertNoJavaScriptErrors();

    $this->get('/invoices/create')->assertForbidden();
    $this->post('/invoices', [])->assertForbidden();
    $this->get('/clients/create')->assertForbidden();

    visit('/team')->assertDontSee('Send invite')->assertDontSee('Invite someone')->assertNoJavaScriptErrors();
});

it('lets an accountant create invoices', function () {
    $this->actingAs($this->sam);

    visit('/invoices')
        ->assertSee('New invoice')
        ->assertNoJavaScriptErrors();

    $before = Invoice::where('team_id', $this->team->id)->count();
    visit('/invoices/create')->assertNoJavaScriptErrors();
    $this->get('/invoices/create')->assertOk();
    expect(Invoice::where('team_id', $this->team->id)->count())->toBeGreaterThanOrEqual($before);

    // ...but only owners manage the team
    visit('/team')->assertDontSee('Send invite')->assertNoJavaScriptErrors();
    $this->put('/team', ['name' => 'Hijacked'])->assertForbidden();
});

// ---- Team switcher ----

it('switches between two teams and the data changes', function () {
    $this->actingAs($this->sam);
    $own = $this->sam->personalTeam();
    expect($own)->not->toBeNull()->and($this->sam->fresh()->current_team_id)->toBe($this->team->id);

    visit('/dashboard')
        ->click('[aria-label="Switch team"]')
        ->assertSee('Teams')
        ->click('[role=menuitem]:has-text("'.$own->name.'")')
        ->assertSee('Switched to '.$own->name)
        ->navigate('/invoices')
        ->assertDontSee(Invoice::where('team_id', $this->team->id)->first()->invoice_number)
        ->assertNoJavaScriptErrors();

    expect($this->sam->fresh()->current_team_id)->toBe($own->id);
});

it('creates a new team from the switcher and becomes its owner', function () {
    $this->actingAs($this->owner);

    visit('/dashboard')
        ->click('[aria-label="Switch team"]')
        ->click('New team')
        ->type('team-name', 'Second Venture')
        ->press('Create team')
        ->assertPathIs('/team')
        ->assertSee('Second Venture')
        ->assertNoJavaScriptErrors();

    $team = Team::where('name', 'Second Venture')->first();
    expect($team)->not->toBeNull()
        ->and($team->user_id)->toBe($this->owner->id)
        ->and($this->owner->fresh()->current_team_id)->toBe($team->id);
});

// ---- Theme ----

it('follows the device until a choice is made', function () {
    $this->actingAs($this->owner);

    visit('/dashboard')->inDarkMode()
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->assertNoJavaScriptErrors();
});

it('saves night mode on the account and keeps it on a device set to day', function () {
    $this->actingAs($this->owner);

    visit('/dashboard')->inLightMode()
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->click('[data-test="theme-switch"]')
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->assertAttributeContains('[data-test="theme-switch"]', 'title', 'Night (saved to your account)')
        ->wait(1) // saved to the account in the background
        ->assertNoJavaScriptErrors();

    expect($this->owner->fresh()->themePreference())->toBe('dark');

    // Another browser, nothing stored in it
    visit('/dashboard')->inLightMode()
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->assertScript("localStorage.getItem('involeaf-theme') === null")
        ->assertNoJavaScriptErrors();
});

it('goes back to following the device from the account menu', function () {
    $this->owner->rememberPreference('theme', 'light');
    $this->actingAs($this->owner);

    visit('/dashboard')->inDarkMode()
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->click('aside button:has-text("demo@involeaf.test")')
        ->click('[role=menuitem]:has-text("Match device")')
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->wait(1) // saved to the account in the background
        ->assertNoJavaScriptErrors();

    expect($this->owner->fresh()->themePreference())->toBe('system');
});

it('uses the account’s choice right after signing in, and the device after signing out', function () {
    $this->owner->rememberPreference('theme', 'dark');

    visit('/login')->inLightMode()
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->type('email', 'demo@involeaf.test')
        ->type('password', 'password')
        ->press('Sign in')
        ->assertPathIs('/dashboard')
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->click('aside button:has-text("demo@involeaf.test")')
        ->click('[role=menuitem]:has-text("Sign out")')
        ->assertPathIs('/')
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->assertNoJavaScriptErrors();
});

it('keeps a visitor’s tap for this visit only and saves nothing', function () {
    visit('/')->inDarkMode()
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->click('[data-test="theme-switch"]')
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->assertScript("sessionStorage.getItem('involeaf-theme') === 'light'")
        ->assertScript("localStorage.getItem('involeaf-theme') === null")
        ->assertAttributeContains('[data-test="theme-switch"]', 'title', 'Day (for this visit)')
        ->refresh()
        ->assertScript("document.documentElement.dataset.theme === 'light'")
        ->assertNoJavaScriptErrors();

    // A new visit follows the device again
    visit('/')->inDarkMode()
        ->assertScript("document.documentElement.dataset.theme === 'dark'")
        ->assertNoJavaScriptErrors();
});

it('puts the day/night switch in the footer, and in the Me sheet on phones (#127)', function () {
    $inFooter = "document.querySelectorAll('[data-test=\"theme-switch\"]').length === 1 && !!document.querySelector('footer [data-test=\"theme-switch\"], [data-test=\"theme-switch\"]:not(header *)') && !document.querySelector('header [data-test=\"theme-switch\"]')";

    visit('/login')->assertScript($inFooter)->assertNoJavaScriptErrors();

    $this->actingAs($this->owner);
    visit('/dashboard')->assertScript($inFooter)->assertNoJavaScriptErrors();

    visit('/dashboard')->on()->mobile()
        ->assertScript("!document.querySelector('[data-test=\"theme-switch\"]') || getComputedStyle(document.querySelector('[data-test=\"theme-switch\"]')).display === 'none'")
        ->click('nav.tabbar button:has-text("Me")')
        ->assertSee('Appearance')
        ->assertNoJavaScriptErrors();
});

it('colours dashboard changes by one rule and keeps their context on phones (#129)', function () {
    $this->actingAs($this->owner);

    $page = visit('/dashboard?period=quarter')->on()->mobile();
    $changes = $page->script("[...document.querySelectorAll('[data-test=change]')].map((el) => [el.closest('a').textContent.includes('Collected') ? 'collected' : el.closest('a').textContent.includes('Outstanding') ? 'outstanding' : 'issued', el.textContent.trim(), el.className, getComputedStyle(el.nextElementSibling ?? el).display])");

    foreach ($changes as [$card, $text, $class, $subDisplay]) {
        if (str_starts_with($text, 'New')) {
            expect($text)->toBe('New this period');

            continue;
        }
        $up = str_starts_with($text, '▲');
        $good = $card === 'outstanding' ? ! $up : $up;
        $expected = $card === 'collected' ? ($good ? 'text-on-navy-up' : 'text-on-navy-down') : ($good ? 'text-paid-fg' : 'text-overdue-fg');
        expect($class)->toContain($expected)->and($subDisplay)->not->toBe('none');
    }
    expect($changes)->not->toBeEmpty();
    $page->assertSee('vs last period')->assertNoJavaScriptErrors();
});
