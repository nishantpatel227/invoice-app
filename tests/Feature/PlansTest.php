<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Mail\DocumentMail;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\RecurringProfile;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Plans, the 30-day trial and seat limits (issue #38, config/plans.php). */
class PlansTest extends TestCase
{
    use RefreshDatabase;

    /** An owner whose trial has ended: the free plan. */
    private function freeOwner(): User
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);

        return $user->fresh();
    }

    private function paidOwner(): User
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['plan' => 'paid', 'trial_ends_at' => null]);

        return $user->fresh();
    }

    private function client(User $user): Client
    {
        return Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'email' => 'client@example.com']);
    }

    private function invoice(User $user, array $attrs = []): Invoice
    {
        return Invoice::factory()->create([
            'user_id' => $user->id, 'status' => 'sent', 'date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(), 'total' => 500, 'currency' => 'CAD', ...$attrs,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'to_name' => 'Typed Client', 'invoice_number' => 'INV-90001', 'date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(), 'status' => 'draft', 'discount' => 0, 'shipping' => 0,
            'items' => [['description' => 'Design', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'hst13']],
            ...$overrides,
        ];
    }

    // ---- Trial ----

    private function signUp(array $extra = []): User
    {
        $this->post('/register', [
            'name' => 'Jamie Fresh', 'email' => 'jamie@example.test',
            'password' => 'a-long-unique-pass-2026', 'password_confirmation' => 'a-long-unique-pass-2026', ...$extra,
        ])->assertRedirect(route('setup'));

        return User::where('email', 'jamie@example.test')->firstOrFail();
    }

    public function test_new_sign_ups_start_on_the_free_plan_with_the_trial_on_offer(): void
    {
        $user = $this->signUp();
        $team = $user->currentTeam;

        $this->assertNull($team->trial_ends_at);
        $this->assertSame('free', $team->currentPlan());
        $this->assertTrue($team->canStartTrial());
        $this->assertSame(1, $team->seatLimit());

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.name', 'free')
            ->where('auth.plan.onTrial', false)
            ->where('auth.plan.canStartTrial', true)
            ->where('auth.plan.trialDays', 30)
            ->where('auth.plan.trialEndedAt', null)
            ->where('auth.plan.features.reports', false));
    }

    public function test_signing_up_from_the_paid_plan_starts_the_trial(): void
    {
        $team = $this->signUp(['trial' => '1'])->currentTeam;

        $this->assertSame('free', $team->plan);
        $this->assertTrue($team->onTrial());
        $this->assertSame('paid', $team->currentPlan());
        $this->assertTrue($team->trial_ends_at->between(now()->addDays(29), now()->addDays(30)));
        $this->assertTrue($team->canUse(Feature::Reports));
        $this->assertSame(3, $team->seatLimit());
        $this->assertFalse($team->canStartTrial());
    }

    public function test_the_owner_starts_the_trial_once_without_a_card(): void
    {
        $user = User::factory()->onFreePlan()->create();
        $team = $user->currentTeam;

        $this->actingAs($user)->from(route('billing.show'))->post(route('billing.trial'))->assertRedirect(route('billing.show'));
        $team->refresh();
        $this->assertTrue($team->onTrial());
        $this->assertTrue($team->trial_ends_at->between(now()->addDays(29), now()->addDays(30)));
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.name', 'paid')->where('auth.plan.onTrial', true)->where('auth.plan.canStartTrial', false));

        // Once only: not again during it, nor after it ends
        $endsAt = $team->trial_ends_at->toIso8601String();
        $this->actingAs($user)->post(route('billing.trial'));
        $this->assertSame($endsAt, $team->fresh()->trial_ends_at->toIso8601String());
        $this->travel(31)->days();
        $this->actingAs($user)->post(route('billing.trial'));
        $this->assertSame('free', $team->fresh()->currentPlan());
    }

    public function test_only_the_owner_of_the_sign_up_team_can_start_a_trial(): void
    {
        // (On the free plan a teammate has no seat at all, so this team is on a trial)
        $trialing = User::factory()->create();
        $viewer = User::factory()->create();
        $trialing->currentTeam->users()->attach($viewer, ['role' => 'viewer']);
        $viewer->switchTeam($trialing->currentTeam);
        $this->actingAs($viewer)->post(route('billing.trial'))->assertForbidden();

        $owner = User::factory()->onFreePlan()->create();

        // Teams made later, and teams that have had a subscription, don't get one
        $this->actingAs($owner)->post(route('teams.store'), ['name' => 'Side business']);
        $side = Team::where('name', 'Side business')->firstOrFail();
        $this->assertFalse($side->canStartTrial());
        $this->actingAs($owner->fresh())->post(route('billing.trial'));
        $this->assertNull($side->fresh()->trial_ends_at);

        $signUpTeam = $owner->ownedTeams()->where('personal_team', true)->firstOrFail();
        $this->assertTrue($signUpTeam->canStartTrial());
        $signUpTeam->forceFill(['stripe_subscription_id' => 'sub_old'])->save();
        $this->assertFalse($signUpTeam->canStartTrial());
    }

    public function test_teams_made_later_start_on_the_free_plan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('teams.store'), ['name' => 'Side business'])->assertRedirect();
        $team = Team::where('name', 'Side business')->first();

        $this->assertNull($team->trial_ends_at);
        $this->assertSame('free', $team->currentPlan());
        $this->assertSame(1, $team->seatLimit());
    }

    public function test_when_the_trial_ends_the_team_drops_to_free_and_nothing_is_deleted(): void
    {
        $user = User::factory()->create();
        $client = $this->client($user);
        $invoice = $this->invoice($user, ['client_id' => $client->id]);
        $estimate = Estimate::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'sent']);

        $this->travel(31)->days();

        $user = $user->fresh();
        $this->assertSame('free', $user->currentTeam->currentPlan());
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.name', 'free')->where('auth.plan.onTrial', false)->where('auth.plan.trialEndsAt', null)
            ->where('auth.plan.features.clients', false));

        // Still viewable
        $this->actingAs($user)->get(route('clients.index'))->assertOk();
        $this->actingAs($user)->get(route('clients.show', $client))->assertOk();
        $this->actingAs($user)->get(route('invoices.show', $invoice))->assertOk();
        $this->actingAs($user)->get(route('estimates.index'))->assertOk();
        $this->actingAs($user)->get(route('estimates.show', $estimate))->assertOk();
        $this->actingAs($user)->get(route('estimates.download', $estimate))->assertOk();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'deleted_at' => null]);
    }

    public function test_existing_teams_get_a_fresh_trial_from_the_migration(): void
    {
        $migration = require database_path('migrations/2026_12_12_000100_add_plans_to_teams.php');
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => null]);

        $migration->down();
        $migration->up();

        $team = $user->currentTeam->fresh();
        $this->assertSame('free', $team->plan);
        $this->assertTrue($team->onTrial());
    }

    // ---- Free plan: what stays free ----

    public function test_the_free_plan_keeps_invoices_payments_and_account_basics(): void
    {
        $user = $this->freeOwner();

        $this->actingAs($user)->get(route('invoices.create'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('clients', [])->where('products', []));
        $this->actingAs($user)->post(route('invoices.store'), $this->payload())->assertSessionHasNoErrors();
        $invoice = Invoice::firstWhere('invoice_number', 'INV-90001');
        $this->assertSame('Typed Client', $invoice->to_name);

        $this->actingAs($user)->post(route('invoices.duplicate', $invoice))->assertRedirect();
        $this->actingAs($user)->get(route('invoices.download', $invoice))->assertOk();
        $this->actingAs($user)->put(route('invoices.updateStatus', $invoice), ['status' => 'sent']);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 20, 'paid_at' => today()->toDateString(), 'method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->assertSame(20.0, (float) $invoice->fresh()->amount_paid);

        foreach (['trash.index', 'activity.index', 'business.edit', 'profile.edit', 'products.index', 'recurring.index'] as $page) {
            $this->actingAs($user)->get(route($page))->assertOk();
        }
        $this->actingAs($user)->get(route('profile.export'))->assertOk();
    }

    // ---- Free plan: paid features are enforced on the server ----

    public function test_free_teams_cannot_add_or_change_saved_clients(): void
    {
        $user = $this->freeOwner();
        $client = $this->client($user);

        $this->actingAs($user)->get(route('clients.create'))->assertRedirect()->assertSessionHas('inertia.flash_data.upgrade', ['feature' => 'clients', 'message' => 'Saved clients are part of Pro.']);
        $this->actingAs($user)->post(route('clients.store'), ['name' => 'New', 'type' => 'individual'])->assertRedirect();
        $this->actingAs($user)->put(route('clients.update', $client), ['name' => 'Renamed', 'type' => 'individual'])->assertRedirect();

        $this->assertSame(1, Client::count());
        $this->assertNotSame('Renamed', $client->fresh()->name);

        // Deleting is still allowed
        $this->actingAs($user)->delete(route('clients.destroy', $client))->assertRedirect();
        $this->assertSoftDeleted($client);
    }

    public function test_free_invoices_use_a_typed_bill_to_but_keep_a_saved_client_they_already_had(): void
    {
        $user = $this->freeOwner();
        $client = $this->client($user);
        $other = $this->client($user);
        $old = $this->invoice($user, ['client_id' => $client->id, 'status' => 'draft']);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['client_id' => $client->id]))
            ->assertSessionHasErrors('client_id');

        $this->actingAs($user)->get(route('invoices.edit', $old))->assertOk()
            ->assertInertia(fn ($page) => $page->has('clients', 1)->where('clients.0.id', $client->id));
        $this->actingAs($user)->put(route('invoices.update', $old), $this->payload(['client_id' => $client->id, 'invoice_number' => $old->invoice_number]))
            ->assertSessionHasNoErrors();
        $this->actingAs($user)->put(route('invoices.update', $old), $this->payload(['client_id' => $other->id, 'invoice_number' => $old->invoice_number]))
            ->assertSessionHasErrors('client_id');
    }

    public function test_free_teams_cannot_make_estimates_but_can_delete_old_ones(): void
    {
        $user = $this->freeOwner();
        $estimate = Estimate::factory()->create(['user_id' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->get(route('estimates.create'))->assertRedirect();
        $this->actingAs($user)->post(route('estimates.store'), $this->payload(['invoice_number' => 'EST-1']))->assertRedirect();
        $this->actingAs($user)->post(route('estimates.convert', $estimate))->assertRedirect();
        $this->actingAs($user)->post(route('estimates.duplicate', $estimate))->assertRedirect();
        $this->actingAs($user)->putJson(route('estimates.autosave', $estimate), $this->payload())->assertForbidden();
        $this->assertSame(1, Estimate::count());
        $this->assertSame(0, Invoice::count());

        $this->actingAs($user)->delete(route('estimates.destroy', $estimate))->assertRedirect();
        $this->assertSoftDeleted($estimate);
    }

    public function test_free_teams_email_ten_invoices_a_day(): void
    {
        Mail::fake();
        $user = $this->freeOwner();
        $send = fn (Invoice $invoice) => $this->actingAs($user)->post(route('invoices.send', $invoice), ['to' => 'a@example.com', 'subject' => 'Hi', 'message' => 'Hi']);

        $invoices = collect(range(1, 11))->map(fn () => $this->invoice($user, ['status' => 'draft']));
        $invoices->take(10)->each(fn (Invoice $invoice) => $send($invoice)->assertSessionHasNoErrors());

        Mail::assertQueued(DocumentMail::class, 10);
        $this->assertSame('sent', $invoices[0]->fresh()->status);

        $send($invoices[10])->assertSessionHasErrors(['to' => 'Free accounts can email 10 invoices a day, and today’s are sent. Send more after midnight, or upgrade to Pro for unlimited emailing.']);
        Mail::assertQueued(DocumentMail::class, 10);
        $this->assertSame('draft', $invoices[10]->fresh()->status);

        $this->travelTo(now()->addDay()->startOfDay()->addHour());
        $send($invoices[10])->assertSessionHasNoErrors();
        Mail::assertQueued(DocumentMail::class, 11);
    }

    public function test_pro_teams_email_more_than_ten_invoices_a_day(): void
    {
        Mail::fake();
        $user = $this->paidOwner();

        collect(range(1, 11))->each(fn () => $this->actingAs($user)
            ->post(route('invoices.send', $this->invoice($user, ['status' => 'draft'])), ['to' => 'a@example.com', 'subject' => 'Hi', 'message' => 'Hi'])
            ->assertSessionHasNoErrors());

        Mail::assertQueued(DocumentMail::class, 11);
    }

    public function test_free_teams_cannot_save_products_or_open_reports(): void
    {
        $user = $this->freeOwner();
        $product = Product::create(['team_id' => $user->current_team_id, 'name' => 'Old', 'unit_price' => 10]);

        $this->actingAs($user)->post(route('products.store'), ['name' => 'New', 'unit_price' => 5])->assertRedirect();
        $this->actingAs($user)->put(route('products.update', $product), ['name' => 'Renamed', 'unit_price' => 5])->assertRedirect();
        $this->assertSame(['Old'], Product::pluck('name')->all());
        $this->actingAs($user)->delete(route('products.destroy', $product))->assertRedirect();
        $this->assertSame(0, Product::count());

        $this->actingAs($user)->get(route('reports.index'))->assertRedirect()->assertSessionHas('inertia.flash_data.upgrade.feature', 'reports');
        $this->actingAs($user)->get(route('reports.export', 'invoices'))->assertRedirect();
    }

    public function test_free_teams_cannot_start_or_resume_recurring_invoices_but_can_pause_them(): void
    {
        $user = $this->freeOwner();
        $invoice = $this->invoice($user, ['client_id' => $this->client($user)->id]);
        $active = RecurringProfile::factory()->create(['user_id' => $user->id]);
        $paused = RecurringProfile::factory()->paused()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('recurring.store', $invoice), ['frequency' => 'month', 'next_run_on' => today()->toDateString()])->assertRedirect();
        $this->assertSame(2, RecurringProfile::count());
        $this->actingAs($user)->post(route('recurring.run', $active))->assertRedirect();
        $this->actingAs($user)->put(route('recurring.update', $active), ['frequency' => 'week', 'next_run_on' => today()->toDateString()]);
        $this->assertSame('month', $active->fresh()->frequency);

        $this->actingAs($user)->post(route('recurring.toggle', $paused));
        $this->assertFalse($paused->fresh()->is_active);
        $this->actingAs($user)->post(route('recurring.toggle', $active));
        $this->assertFalse($active->fresh()->is_active);
    }

    public function test_free_teams_cannot_connect_online_payments_and_pay_links_stop(): void
    {
        $user = $this->freeOwner();
        $this->actingAs($user)->put(route('business.stripe'), ['stripe_secret' => 'sk_test_abc', 'stripe_webhook_secret' => 'whsec_abc'])->assertRedirect();
        $this->assertNull($user->currentTeam->fresh()->stripe_secret);

        // Keys saved during the trial: clients no longer see "Pay now"
        $user->currentTeam->update(['stripe_secret' => 'sk_test_abc', 'stripe_webhook_secret' => 'whsec_abc']);
        $invoice = $this->invoice($user);
        $this->get(route('portal.document', $invoice->public_token))->assertOk()
            ->assertInertia(fn ($page) => $page->where('canPay', false)->where('portalUrl', null));
        $this->post(route('portal.pay', $invoice->public_token))->assertNotFound();

        // Disconnecting still works
        $this->actingAs($user)->put(route('business.stripe'), ['disconnect' => true]);
        $this->assertNull($user->currentTeam->fresh()->stripe_secret);
    }

    public function test_on_the_free_plan_sent_links_still_open_but_the_portal_extras_stop(): void
    {
        $user = $this->freeOwner();
        $client = $this->client($user);
        $invoice = $this->invoice($user, ['client_id' => $client->id]);
        $estimate = Estimate::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'sent', 'valid_until' => today()->addWeek()]);

        $this->get(route('portal.document', $invoice->public_token))->assertOk()->assertInertia(fn ($page) => $page->where('business.shows_involeaf', true));
        $this->get(route('portal.pdf', $invoice->public_token))->assertOk();
        $this->get(route('portal.client', $client->portal_token))->assertNotFound();
        $this->get(route('portal.document', $estimate->public_token))->assertInertia(fn ($page) => $page->where('canRespond', false));
        $this->post(route('portal.respond', $estimate->public_token), ['decision' => 'accepted'])->assertNotFound();

        $this->actingAs($user)->get(route('invoices.show', $invoice))->assertInertia(fn ($page) => $page->where('portalUrl', null));
    }

    public function test_scheduled_reminders_skip_free_teams(): void
    {
        Mail::fake();
        $free = $this->freeOwner();
        $free->currentTeam->update(['reminders_enabled' => true, 'reminder_days' => [3]]);
        $this->invoice($free, ['client_id' => $this->client($free)->id, 'due_date' => today()->subDays(5)->toDateString(), 'date' => today()->subDays(20)->toDateString()]);

        $this->artisan('invoices:send-reminders')->assertSuccessful();
        Mail::assertNothingQueued();

        $free->currentTeam->update(['plan' => 'paid']);
        $this->artisan('invoices:send-reminders')->assertSuccessful();
        Mail::assertQueuedCount(1);
    }

    public function test_a_free_teams_due_schedules_are_paused_instead_of_run(): void
    {
        $free = $this->freeOwner();
        $paid = $this->paidOwner();
        $freeProfile = RecurringProfile::factory()->due()->create(['user_id' => $free->id]);
        $paidProfile = RecurringProfile::factory()->due()->create(['user_id' => $paid->id]);
        $notDue = RecurringProfile::factory()->create(['user_id' => $free->id]);

        $this->artisan('invoices:run-recurring')->assertSuccessful();

        $this->assertFalse($freeProfile->fresh()->is_active);
        $this->assertSame(0, Invoice::where('recurring_profile_id', $freeProfile->id)->count());
        $this->assertSame(1, $paidProfile->fresh()->invoices_created);
        $this->assertTrue($notDue->fresh()->is_active);
        $this->assertDatabaseHas('activity_log', ['team_id' => $free->current_team_id, 'description' => 'paused the recurring schedule Monthly retainer (recurring invoices need Pro)']);
    }

    // ---- Seats ----

    public function test_free_teams_cannot_invite_anyone(): void
    {
        Notification::fake();
        $user = $this->freeOwner();

        $this->actingAs($user)->post(route('team-invitations.store'), ['email' => 'sam@example.com', 'role' => 'viewer'])
            ->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.upgrade.feature', 'teams');
        $this->assertSame(0, $user->currentTeam->invitations()->count());
        Notification::assertNothingSent();
    }

    public function test_the_paid_plan_holds_three_people_counting_invitations(): void
    {
        Notification::fake();
        $owner = $this->paidOwner();
        $owner->currentTeam->users()->attach(User::factory()->create(), ['role' => 'viewer']);

        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'two@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'three@example.com', 'role' => 'viewer'])
            ->assertSessionHasErrors('email');
        Notification::assertSentOnDemandTimes(TeamInvitationNotification::class, 1);
    }

    public function test_an_invitation_cannot_be_accepted_once_the_team_is_full(): void
    {
        $owner = $this->paidOwner();
        $team = $owner->currentTeam;
        $invitation = $team->invitations()->create(['email' => 'late@example.com', 'role' => 'viewer']);
        $team->update(['plan' => 'free']);
        $late = User::factory()->create(['email' => 'late@example.com']);

        $this->actingAs($late)->get(URL::signedRoute('team-invitations.accept', $invitation))->assertRedirect(route('dashboard'));

        $this->assertFalse($late->belongsToTeam($team));
        $this->assertDatabaseHas('team_invitations', ['id' => $invitation->id]);
    }

    public function test_teammates_past_the_seat_limit_lose_access_until_there_is_room(): void
    {
        $owner = User::factory()->create();
        $team = $owner->currentTeam;
        [$first, $second] = User::factory()->count(2)->create();
        $team->users()->attach($first, ['role' => 'accountant', 'created_at' => now()->subDays(2)]);
        $team->users()->attach($second, ['role' => 'accountant', 'created_at' => now()->subDay()]);
        $second->switchTeam($team);
        $invoice = $this->invoice($owner);

        // Trial over: free has one seat, the owner's
        $team->update(['trial_ends_at' => now()->subDay()]);

        $second = $second->fresh();
        $this->assertNull($second->teamRole($team));
        $this->actingAs($second)->get(route('invoices.show', $invoice))->assertForbidden();
        $this->actingAs($second)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.team.id', $second->personalTeam()->id)
            ->where('auth.teams', fn ($teams) => collect($teams)->pluck('id')->doesntContain($team->id)));
        $this->actingAs($second)->put(route('current-team.update'), ['team_id' => $team->id])->assertForbidden();
        $this->assertTrue($second->belongsToTeam($team), 'still a member, nothing removed');

        // The owner still sees everyone, and who has no seat
        $this->actingAs($owner)->get(route('team.show'))->assertInertia(fn ($page) => $page
            ->has('members', 3)
            ->where('members', fn ($m) => collect($m)->firstWhere('id', $second->id)['has_seat'] === false));

        // Paid: three seats, so both teammates are back
        $team->update(['plan' => 'paid']);
        $this->assertSame('accountant', $second->fresh()->teamRole($team));
        $this->actingAs($second->fresh())->put(route('current-team.update'), ['team_id' => $team->id])->assertRedirect();
    }

    public function test_the_earliest_teammates_keep_their_seats(): void
    {
        $owner = $this->paidOwner();
        $team = $owner->currentTeam;
        $people = User::factory()->count(3)->create();
        foreach ($people as $i => $person) {
            $team->users()->attach($person, ['role' => 'viewer', 'created_at' => now()->subDays(10 - $i)]);
        }

        $team = $team->fresh();
        $this->assertTrue($team->hasSeatFor($owner));
        $this->assertTrue($team->hasSeatFor($people[0]));
        $this->assertTrue($team->hasSeatFor($people[1]));
        $this->assertFalse($team->hasSeatFor($people[2]));
    }

    public function test_the_demo_team_is_on_the_paid_plan(): void
    {
        $this->seed(DemoSeeder::class);

        $team = User::firstWhere('email', 'sam@involeaf.test')->currentTeam;
        $this->assertSame('paid', $team->plan);
        $this->assertNull($team->trial_ends_at);
        $this->assertSame('accountant', User::firstWhere('email', 'sam@involeaf.test')->teamRole());
    }

    public function test_emails_only_offer_paying_online_on_a_plan_with_online_payments(): void
    {
        $user = $this->freeOwner();
        $user->currentTeam->update(['stripe_secret' => 'sk_test_abc', 'stripe_webhook_secret' => 'whsec_abc']);
        $invoice = $this->invoice($user)->load('team');

        $this->assertStringNotContainsString('$500.00 online', (new DocumentMail($invoice, 'Hi', 'Hi'))->render());

        $invoice->team->update(['plan' => 'paid']);
        $this->assertStringContainsString('Pay $500.00 online', (new DocumentMail($invoice->fresh()->load('team'), 'Hi', 'Hi'))->render());
    }
}
