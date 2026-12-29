<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Notifications\TrialEnded;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The pricing page, upgrade prompts, the trial banner data and trial emails (issue #40). */
class PricingAndTrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pricing_page_is_public_and_indexed(): void
    {
        $this->get(route('pricing'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Pricing')
                ->where('prices.monthly', 5.99)->where('prices.yearly', 59)
                ->where('currency', 'CAD')->where('trialDays', 30)->where('seats', 3)
                ->where('checkoutEnabled', false)->where('canManage', false)
                ->has('paidFeatures', 15)
                ->where('paidFeatures.0', ['key' => 'clients', 'label' => 'Unlimited clients', 'description' => 'Save everyone you bill and pick them on any invoice. Free saves 3.']));

        $html = $this->get(route('pricing'))->getContent();
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        $this->assertStringContainsString('<title inertia>Invoicing software pricing · ', $html);
        $this->get('/sitemap.xml')->assertSee('<loc>'.url('/pricing').'</loc>', false);
    }

    public function test_signed_in_owners_see_their_plan_on_the_pricing_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('pricing'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('canManage', true)->where('auth.plan.onTrial', true));
    }

    public function test_signed_in_pages_share_what_the_paid_plan_adds(): void
    {
        $this->get(route('pricing'))->assertInertia(fn ($page) => $page->where('paidPlan', null));

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('paidPlan.prices.monthly', 5.99)
                ->where('paidPlan.seats', 3)
                ->where('paidPlan.features.reports.label', 'Reports'));
    }

    public function test_a_paid_feature_on_the_free_plan_opens_the_upgrade_prompt(): void
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($user)->from(route('dashboard'))->get(route('reports.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('inertia.flash_data.upgrade', ['feature' => 'reports', 'message' => 'Reports are part of Pro.']);

        $this->actingAs($user)->put(route('business.stripe'), ['stripe_secret' => 'sk_test_abc'])
            ->assertSessionHas('inertia.flash_data.upgrade.feature', 'online_payments');
    }

    public function test_refreshing_a_paid_page_after_the_trial_ended_goes_to_the_dashboard(): void
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);

        // The browser says it came from the same page, or (typed address) from nowhere: "back" would loop forever
        $this->actingAs($user)->from(route('estimates.create', ['client' => 1]))->get(route('estimates.create'))
            ->assertRedirect(route('dashboard'))->assertSessionHas('inertia.flash_data.upgrade.feature', 'estimates');
        $this->flushHeaders()->get(route('estimates.create'))->assertRedirect(route('dashboard'));
        $this->get(route('estimates.create'))->assertRedirect(route('dashboard'));
    }

    public function test_the_trial_ended_date_is_shared_only_on_the_free_plan(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.plan.trialEndedAt', null));

        $team->update(['trial_ends_at' => now()->subDays(2)]);
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.trialEndedAt', $team->fresh()->trial_ends_at->toIso8601String()));

        $team->update(['plan' => 'paid']);
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.plan.trialEndedAt', null));
    }

    public function test_owners_are_emailed_three_days_before_the_trial_ends_once(): void
    {
        Notification::fake();
        $soon = User::factory()->create();
        $soon->currentTeam->update(['trial_ends_at' => now()->addDays(3)->subHour()]);
        $later = User::factory()->create(); // 30 days left
        $subscribed = User::factory()->create();
        $subscribed->currentTeam->update(['plan' => 'paid', 'trial_ends_at' => now()->addDay()]);

        $this->artisan('plans:send-trial-emails')->assertSuccessful();
        $this->artisan('plans:send-trial-emails')->assertSuccessful();

        Notification::assertSentToTimes($soon, TrialEndingSoon::class, 1);
        Notification::assertNotSentTo($later, TrialEndingSoon::class);
        Notification::assertNotSentTo($subscribed, TrialEndingSoon::class);
        $this->assertNotNull($soon->currentTeam->fresh()->trial_reminder_sent_at);
    }

    public function test_owners_are_emailed_once_when_the_trial_has_ended(): void
    {
        Notification::fake();
        $ended = User::factory()->create();
        $ended->currentTeam->update(['trial_ends_at' => now()->subHour()]);
        $longAgo = User::factory()->create();
        $longAgo->currentTeam->update(['trial_ends_at' => now()->subDays(30)]);
        $sideTeam = $ended->ownedTeams()->create(['name' => 'Side', 'personal_team' => false]);

        $this->artisan('plans:send-trial-emails');
        $this->artisan('plans:send-trial-emails');

        Notification::assertSentToTimes($ended, TrialEnded::class, 1);
        Notification::assertNotSentTo($longAgo, TrialEnded::class);
        $this->assertNull($sideTeam->fresh()->trial_ended_sent_at);
    }

    public function test_the_trial_emails_say_when_and_what_changes(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;
        // The daily 10:00 run, three calendar days before a trial that ends late on Jan 11
        $this->travelTo(now()->setDate(2027, 1, 8)->setTime(10, 0));
        $team->update(['trial_ends_at' => now()->setDate(2027, 1, 11)->setTime(17, 38)]);

        $soon = (new TrialEndingSoon($team))->toMail($user);
        $this->assertSame('Your InvoLeaf trial ends in 3 days', $soon->subject);
        $this->assertSame('Your trial ends on Jan 11, 2027', $soon->greeting);

        // Later the same day it's still 3 calendar days (rounding up the hours would have said 4)
        $this->travelTo(now()->setTime(23, 0));
        $this->assertSame('Your InvoLeaf trial ends in 3 days', (new TrialEndingSoon($team))->toMail($user)->subject);
        $this->travelTo(now()->setDate(2027, 1, 11)->setTime(9, 0));
        $this->assertSame('Your InvoLeaf trial ends today', (new TrialEndingSoon($team))->toMail($user)->subject);
        $this->travelBack();
        $this->assertSame(route('pricing'), $soon->actionUrl);
        $this->assertStringContainsString('$5.99 a month or $59 a year (CAD)', implode(' ', $soon->introLines));
        $this->assertStringContainsString('**Nothing is deleted.**', implode(' ', $soon->introLines));

        $ended = (new TrialEnded($team))->toMail($user);
        $this->assertSame('Your InvoLeaf trial has ended', $ended->subject);

        $failed = (new PaymentFailed($team, 'https://example.com/update', now()->addDays(7)))->toMail($user);
        $this->assertSame('We couldn’t take your InvoLeaf payment', $failed->subject);
        $this->assertSame('https://example.com/update', $failed->actionUrl);
    }

    public function test_the_trial_emails_run_every_day(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'plans:send-trial-emails'));

        $this->assertCount(1, $events);
        $this->assertSame('0 10 * * *', $events->first()->expression);
    }
}
