<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LoginEvent;
use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use App\Notifications\PaymentFailed;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\TeamInvitationNotification;
use App\Notifications\TrialEnded;
use App\Notifications\TrialEndingSoon;
use App\Support\Devices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ActivityAndSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function invoiceFor(User $user, array $attributes = []): Invoice
    {
        $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id]);

        return Invoice::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'client_id' => $client->id, 'status' => 'draft', ...$attributes]);
    }

    // ---- Sign-in history and devices ----

    public function test_sign_ins_and_failed_attempts_are_recorded(): void
    {
        $user = User::factory()->create();

        // The test client doesn't keep cookies between requests, so send the device cookie each time
        $this->withCookie(Devices::COOKIE, 'laptop')->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
        $this->withCookie(Devices::COOKIE, 'laptop')->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $events = $user->loginEvents()->orderBy('id')->pluck('event')->all();
        $this->assertSame(['failed', 'signed_in'], $events);
        $this->assertSame('password', $user->loginEvents()->where('event', 'signed_in')->value('method'));
        $this->assertSame(1, $user->devices()->count());

        $this->actingAs($user)->withCookie(Devices::COOKIE, 'laptop')->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page->has('signIns', 2)->has('devices', 1)->where('devices.0.current', true));
    }

    public function test_failed_attempts_for_unknown_emails_are_kept_without_a_user(): void
    {
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'nope']);

        $this->assertDatabaseHas('login_events', ['user_id' => null, 'email' => 'nobody@example.com', 'event' => 'failed']);
    }

    public function test_a_new_device_gets_an_email_but_the_first_and_known_devices_dont(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // First ever sign-in: no alert
        $this->withCookie(Devices::COOKIE, 'laptop')->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('logout'));
        Notification::assertNothingSent();

        // Same device again: no alert
        $this->withCookie(Devices::COOKIE, 'laptop')->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('logout'));
        Notification::assertNothingSent();

        // A new browser: alert
        $this->withCookie(Devices::COOKIE, 'phone')->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        Notification::assertSentTo($user, NewDeviceSignIn::class);
    }

    public function test_a_failing_mail_service_never_blocks_signing_in(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->devices()->create(['device_id' => 'laptop', 'last_active_at' => now()->subDay()]);
        $user->loginEvents()->create(['event' => 'signed_in', 'email' => $user->email]);

        // The alert goes to the queue, so the sign-in answers whatever the mail service is doing
        $this->withCookie(Devices::COOKIE, 'phone')->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof NewDeviceSignIn);
        foreach ([QueuedVerifyEmail::class, QueuedResetPassword::class, NewDeviceSignIn::class, PaymentFailed::class, TeamInvitationNotification::class, TrialEnded::class, TrialEndingSoon::class] as $class) {
            $this->assertTrue(is_subclass_of($class, ShouldQueue::class), "{$class} should be queued");
        }
    }

    public function test_a_failing_mail_service_never_blocks_signing_up_or_resetting_a_password(): void
    {
        Queue::fake();

        $this->post('/register', [
            'name' => 'Jamie Fresh', 'email' => 'jamie@example.test',
            'password' => 'a-long-unique-pass-2026', 'password_confirmation' => 'a-long-unique-pass-2026',
        ])->assertRedirect(route('setup'));
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof QueuedVerifyEmail);

        auth()->logout();
        $this->post(route('password.email'), ['email' => 'jamie@example.test'])->assertSessionHasNoErrors();
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof QueuedResetPassword);
    }

    public function test_signing_out_a_device_ends_its_next_visit(): void
    {
        $user = User::factory()->create();
        $other = $user->devices()->create(['device_id' => 'other-browser', 'last_active_at' => now()]);

        $this->actingAs($user)->withCookie(Devices::COOKIE, 'this-browser')->delete(route('devices.destroy', $other))->assertRedirect();
        $this->assertNotNull($other->fresh()->signed_out_at);

        // The signed-out browser comes back: it's sent to sign in
        $this->actingAs($user)->withCookie(Devices::COOKIE, 'other-browser')->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_you_cant_sign_out_this_device_or_someone_elses(): void
    {
        $user = User::factory()->create();
        $mine = $user->devices()->create(['device_id' => 'this-browser', 'last_active_at' => now()]);
        $theirs = User::factory()->create()->devices()->create(['device_id' => 'x', 'last_active_at' => now()]);

        $this->actingAs($user)->withCookie(Devices::COOKIE, 'this-browser')->delete(route('devices.destroy', $mine))->assertStatus(422);
        $this->actingAs($user)->withCookie(Devices::COOKIE, 'this-browser')->delete(route('devices.destroy', $theirs))->assertNotFound();
    }

    public function test_signing_out_other_devices_needs_the_password(): void
    {
        $user = User::factory()->create();
        $user->devices()->create(['device_id' => 'this-browser', 'last_active_at' => now()]);
        $other = $user->devices()->create(['device_id' => 'other', 'last_active_at' => now()]);

        $this->actingAs($user)->withCookie(Devices::COOKIE, 'this-browser')
            ->post(route('devices.destroy-others'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNull($other->fresh()->signed_out_at);

        $this->actingAs($user)->withCookie(Devices::COOKIE, 'this-browser')
            ->post(route('devices.destroy-others'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotNull($other->fresh()->signed_out_at);
        $this->assertNull($user->devices()->where('device_id', 'this-browser')->value('signed_out_at'));
    }

    // ---- Activity history ----

    public function test_changes_are_recorded_with_who_made_them_and_shown_per_team(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $this->actingAs($user)->put(route('invoices.updateStatus', $invoice), ['status' => 'sent']);

        $entry = Activity::forSubject($invoice)->where('event', 'updated')->latest('id')->first();
        $this->assertSame($user->id, $entry->causer_id);
        $this->assertSame($user->current_team_id, $entry->team_id);

        $this->actingAs($user)->get(route('activity.index'))
            ->assertInertia(fn ($page) => $page->component('Activity/Index')
                ->where('entries.0.text', "marked {$invoice->invoice_number} sent")
                ->where('entries.0.is_you', true));

        // Someone on another team sees none of it
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('activity.index'))->assertInertia(fn ($page) => $page->has('entries', 0));
    }

    public function test_invoice_page_loads_its_history_after_the_first_paint(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $this->actingAs($user)->put(route('invoices.updateStatus', $invoice), ['status' => 'sent']);

        $this->actingAs($user)->get(route('invoices.show', $invoice))
            ->assertInertia(fn ($page) => $page->missing('history')
                ->loadDeferredProps(fn ($reload) => $reload->has('history', 2)->where('history.0.kind', 'status')));
    }

    public function test_autosaves_make_one_history_entry_not_one_per_save(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $payload = fn ($total) => [
            'client_id' => $invoice->client_id, 'invoice_number' => $invoice->invoice_number,
            'date' => '2026-12-01', 'due_date' => '2026-12-31', 'status' => 'draft',
            'subtotal' => $total, 'tax_percent' => 0, 'discount' => 0, 'shipping' => 0, 'total' => $total,
            'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => $total, 'amount' => $total]],
        ];

        $this->actingAs($user)->putJson(route('invoices.autosave', $invoice), $payload(100))->assertOk();
        $this->actingAs($user)->putJson(route('invoices.autosave', $invoice), $payload(150))->assertOk();
        $this->actingAs($user)->putJson(route('invoices.autosave', $invoice), $payload(175))->assertOk();

        $this->assertSame(1, Activity::forSubject($invoice)->where('event', 'updated')->count());
        $this->assertSame('edited the draft', Activity::forSubject($invoice)->where('event', 'updated')->value('description'));
    }

    public function test_team_changes_show_in_the_history(): void
    {
        Notification::fake();
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'sam@example.com', 'role' => 'viewer']);

        $this->actingAs($owner)->get(route('activity.index', ['type' => 'team']))
            ->assertInertia(fn ($page) => $page->where('entries.0.text', 'invited sam@example.com as a viewer'));
    }

    // ---- Trash ----

    public function test_deleted_invoices_go_to_the_trash_and_can_be_restored(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $invoice->items()->create(['description' => 'Work', 'quantity' => 1, 'rate' => 10, 'amount' => 10]);

        $this->actingAs($user)->delete(route('invoices.destroy', $invoice))->assertRedirect(route('invoices.index'));
        $this->assertSoftDeleted($invoice);
        $this->assertSame(1, $invoice->items()->count());

        $this->actingAs($user)->get(route('trash.index'))
            ->assertInertia(fn ($page) => $page->has('invoices', 1)->where('invoices.0.days_left', 30));
        $this->actingAs($user)->get(route('invoices.index'))->assertInertia(fn ($page) => $page->where('invoices.total', 0));

        $this->actingAs($user)->post(route('trash.restore'), ['type' => 'invoice', 'ids' => [$invoice->id]])->assertRedirect();
        $this->assertNotSoftDeleted($invoice);
    }

    public function test_deleting_for_good_removes_the_invoice_and_its_lines(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $invoice->items()->create(['description' => 'Work', 'quantity' => 1, 'rate' => 10, 'amount' => 10]);
        $invoice->delete();

        $this->actingAs($user)->delete(route('trash.destroy'), ['type' => 'invoice', 'ids' => [$invoice->id]]);

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => $invoice->id]);
    }

    public function test_viewers_and_other_teams_cant_restore_or_empty_the_trash(): void
    {
        $owner = User::factory()->create();
        $invoice = $this->invoiceFor($owner);
        $invoice->delete();

        $viewer = User::factory()->create();
        $owner->currentTeam->users()->attach($viewer, ['role' => 'viewer']);
        $viewer->switchTeam($owner->currentTeam);
        $this->actingAs($viewer)->post(route('trash.restore'), ['type' => 'invoice', 'ids' => [$invoice->id]])->assertForbidden();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->delete(route('trash.destroy'), ['type' => 'invoice', 'ids' => [$invoice->id]]);
        $this->assertSoftDeleted($invoice);
    }

    public function test_a_trashed_invoices_number_stays_taken(): void
    {
        $user = User::factory()->create();
        $this->invoiceFor($user, ['invoice_number' => 'INV-00007'])->delete();

        $this->actingAs($user)->get(route('invoices.create'))
            ->assertInertia(fn ($page) => $page->where('nextInvoiceNumber', 'INV-00008'));
    }

    public function test_the_trash_empties_itself_after_30_days(): void
    {
        $user = User::factory()->create();
        $old = $this->invoiceFor($user);
        $recent = $this->invoiceFor($user);
        $old->delete();
        $recent->delete();
        Invoice::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('model:prune', ['--model' => [Invoice::class]])->assertSuccessful();

        $this->assertDatabaseMissing('invoices', ['id' => $old->id]);
        $this->assertSoftDeleted($recent);
    }

    // ---- Remembered filters ----

    public function test_list_filters_and_dashboard_range_are_remembered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('invoices.index', ['status' => 'paid', 'sort' => 'total', 'dir' => 'asc']));
        $this->actingAs($user)->get(route('invoices.index'))
            ->assertInertia(fn ($page) => $page->where('filters.status', 'paid')->where('filters.sort', 'total')->where('filters.dir', 'asc'));

        $this->actingAs($user)->get(route('dashboard', ['period' => 'year']));
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('period', 'year'));
    }

    public function test_remembered_filters_are_kept_per_team(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('invoices.index', ['status' => 'paid']));

        $this->actingAs($user)->post(route('teams.store'), ['name' => 'Second']);
        $this->actingAs($user->fresh())->get(route('invoices.index'))->assertInertia(fn ($page) => $page->where('filters.status', 'all'));
    }

    // ---- Session hardening ----

    public function test_idle_timeout_applies_unless_they_chose_to_stay_signed_in(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('idleMinutes', config('session.lifetime')));
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('idleMinutes', null));
    }

    public function test_an_idle_session_is_signed_out_with_a_reason(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('session.expire'))
            ->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
    }

    public function test_pages_send_security_headers(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_sign_in_history_is_kept_for_180_days(): void
    {
        $user = User::factory()->create();
        $old = LoginEvent::create(['user_id' => $user->id, 'event' => 'signed_in']);
        LoginEvent::whereKey($old->id)->update(['created_at' => now()->subDays(181)]);
        $new = LoginEvent::create(['user_id' => $user->id, 'event' => 'signed_in']);

        $this->artisan('model:prune', ['--model' => [LoginEvent::class]])->assertSuccessful();

        $this->assertDatabaseMissing('login_events', ['id' => $old->id]);
        $this->assertDatabaseHas('login_events', ['id' => $new->id]);
    }
}
