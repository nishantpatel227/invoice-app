<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TeamsTest extends TestCase
{
    use RefreshDatabase;

    /** An owner with a client and an invoice, plus a teammate with the given role on that team. */
    private function teamWith(string $role): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = $owner->currentTeam;
        $team->users()->attach($member, ['role' => $role]);
        $member->switchTeam($team);

        $client = Client::factory()->create(['user_id' => $owner->id, 'team_id' => $team->id]);
        $invoice = Invoice::factory()->create(['user_id' => $owner->id, 'team_id' => $team->id, 'client_id' => $client->id, 'status' => 'draft']);

        return [$owner, $member->fresh(), $team, $client, $invoice];
    }

    public function test_new_users_get_a_personal_team_they_own(): void
    {
        $user = User::factory()->create();

        $this->assertNotNull($user->currentTeam);
        $this->assertTrue($user->currentTeam->personal_team);
        $this->assertSame('owner', $user->teamRole());
        $this->assertTrue($user->canEditTeamData());
    }

    public function test_viewers_can_see_but_not_change_anything(): void
    {
        [, $viewer, , $client, $invoice] = $this->teamWith('viewer');

        $this->actingAs($viewer)->get(route('invoices.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('invoices.total', 1)->where('auth.can.edit', false));
        $this->actingAs($viewer)->get(route('invoices.show', $invoice))->assertOk();
        $this->actingAs($viewer)->get(route('clients.show', $client))->assertOk();
        $this->actingAs($viewer)->get(route('invoices.download', $invoice))->assertOk();

        $this->actingAs($viewer)->get(route('invoices.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->actingAs($viewer)->put(route('invoices.updateStatus', $invoice), ['status' => 'paid'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('invoices.destroy', $invoice))->assertForbidden();
        $this->actingAs($viewer)->post(route('invoices.bulk'), ['action' => 'delete', 'ids' => [$invoice->id]])->assertForbidden();
        $this->actingAs($viewer)->post(route('clients.store'), ['name' => 'Nope', 'type' => 'individual'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('clients.destroy', $client))->assertForbidden();

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'draft']);
    }

    public function test_accountants_work_on_the_teams_invoices_but_cant_manage_people(): void
    {
        [$owner, $accountant, $team, $client, $invoice] = $this->teamWith('accountant');

        $this->actingAs($accountant)->put(route('invoices.updateStatus', $invoice), ['status' => 'sent'])->assertRedirect();
        $this->assertSame('sent', $invoice->fresh()->status);

        $this->actingAs($accountant)->get(route('invoices.create'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('nextInvoiceNumber', 'INV-'.str_pad((string) ((int) substr($invoice->invoice_number, 4) + 1), 5, '0', STR_PAD_LEFT)));

        $this->actingAs($accountant)->post(route('team-invitations.store'), ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
        $this->actingAs($accountant)->put(route('team-members.update', $owner), ['role' => 'viewer'])->assertForbidden();
        $this->actingAs($accountant)->put(route('team.update'), ['name' => 'Mine now'])->assertForbidden();
        $this->assertNotSame('Mine now', $team->fresh()->name);
    }

    public function test_invoices_created_by_a_teammate_belong_to_the_team(): void
    {
        [$owner, $accountant, $team, $client] = $this->teamWith('accountant');

        $this->actingAs($accountant)->post(route('invoices.store'), [
            'client_id' => $client->id,
            'invoice_number' => 'INV-90001',
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => 'draft',
            'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 100, 'amount' => 100]],
            'subtotal' => 100, 'tax_percent' => 0, 'discount' => 0, 'shipping' => 0, 'total' => 100,
        ])->assertRedirect();

        $invoice = Invoice::where('invoice_number', 'INV-90001')->firstOrFail();
        $this->assertSame($team->id, $invoice->team_id);
        $this->assertSame($accountant->id, $invoice->user_id);
        $this->actingAs($owner)->get(route('invoices.show', $invoice))->assertOk();
    }

    public function test_other_teams_data_stays_private_and_switching_changes_what_you_see(): void
    {
        [$owner, $member, $team, , $invoice] = $this->teamWith('accountant');

        // Back on their own team, the shared invoice is out of reach until they switch
        $member->switchTeam($member->personalTeam());
        $this->actingAs($member)->get(route('invoices.show', $invoice))->assertForbidden();
        $this->actingAs($member)->get(route('invoices.index'))->assertInertia(fn ($page) => $page->where('invoices.total', 0));

        $this->actingAs($member)->put(route('current-team.update'), ['team_id' => $team->id])->assertRedirect(route('dashboard'));
        $this->actingAs($member->fresh())->get(route('invoices.show', $invoice))->assertOk();

        // Can't switch into a team you're not on
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->put(route('current-team.update'), ['team_id' => $team->id])->assertForbidden();
    }

    public function test_owner_invites_and_the_invitee_accepts_with_the_emailed_link(): void
    {
        Notification::fake();
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'Sam@Example.com', 'role' => 'accountant'])
            ->assertSessionHasNoErrors();
        $invitation = $owner->currentTeam->invitations()->firstOrFail();
        $this->assertSame('sam@example.com', $invitation->email);

        $url = null;
        Notification::assertSentOnDemand(TeamInvitationNotification::class, function ($n) use (&$url) {
            $url = $n->url;

            return true;
        });

        // Someone else can't use it
        $other = User::factory()->create(['email' => 'other@example.com']);
        $this->actingAs($other)->get($url)->assertRedirect(route('dashboard'));
        $this->assertFalse($other->fresh()->belongsToTeam($owner->currentTeam));

        // An unsigned link doesn't work
        $sam = User::factory()->create(['email' => 'sam@example.com']);
        $this->actingAs($sam)->get(route('team-invitations.accept', $invitation))->assertForbidden();

        $this->actingAs($sam)->get($url)->assertRedirect(route('dashboard'));
        $sam->refresh();
        $this->assertSame($owner->current_team_id, $sam->current_team_id);
        $this->assertSame('accountant', $sam->teamRole());
        $this->assertDatabaseMissing('team_invitations', ['id' => $invitation->id]);
    }

    public function test_invitations_reject_members_and_duplicates(): void
    {
        Notification::fake();
        [$owner, $member] = $this->teamWith('viewer');

        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => $member->email, 'role' => 'viewer'])
            ->assertSessionHasErrors('email');
        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'new@example.com', 'role' => 'owner'])
            ->assertSessionHasErrors('role');

        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'new@example.com', 'role' => 'viewer']);
        $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'new@example.com', 'role' => 'viewer'])
            ->assertSessionHasErrors('email');
    }

    public function test_owner_changes_roles_and_removes_people_who_then_land_on_their_own_team(): void
    {
        [$owner, $member, $team] = $this->teamWith('viewer');

        $this->actingAs($owner)->put(route('team-members.update', $member), ['role' => 'accountant'])->assertRedirect();
        $this->assertSame('accountant', $member->fresh()->teamRole());

        // The owner's own role can't be changed and they can't be removed
        $this->actingAs($owner)->put(route('team-members.update', $owner), ['role' => 'viewer'])->assertNotFound();

        $this->actingAs($owner)->delete(route('team-members.destroy', $member))->assertRedirect();
        $member->refresh();
        $this->assertFalse($member->belongsToTeam($team));
        $this->assertSame($member->personalTeam()->id, $member->current_team_id);
    }

    public function test_members_can_leave_but_owners_cant(): void
    {
        [$owner, $member, $team] = $this->teamWith('accountant');

        $this->actingAs($owner)->delete(route('team-members.destroy', $owner))->assertForbidden();

        $this->actingAs($member)->delete(route('team-members.destroy', $member))->assertRedirect(route('dashboard'));
        $this->assertFalse($member->fresh()->belongsToTeam($team));
    }

    public function test_owner_creates_and_deletes_a_shared_team_but_not_their_personal_one(): void
    {
        $owner = User::factory()->create();
        $personal = $owner->currentTeam;

        $this->actingAs($owner)->delete(route('team.destroy'), ['name' => $personal->name])->assertForbidden();

        $this->actingAs($owner)->post(route('teams.store'), ['name' => 'Studio North'])->assertRedirect(route('team.show'));
        $owner->refresh();
        $studio = $owner->currentTeam;
        $this->assertSame('Studio North', $studio->name);
        Invoice::factory()->create(['user_id' => $owner->id, 'team_id' => $studio->id]);

        $this->actingAs($owner)->delete(route('team.destroy'), ['name' => 'wrong'])->assertSessionHasErrors('name');
        $this->actingAs($owner)->delete(route('team.destroy'), ['name' => 'Studio North'])->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('teams', ['id' => $studio->id]);
        $this->assertDatabaseMissing('invoices', ['team_id' => $studio->id]);
        $this->assertSame($personal->id, $owner->fresh()->current_team_id);
    }

    public function test_team_page_shows_people_and_hides_invitations_from_non_owners(): void
    {
        [$owner, $viewer, $team] = $this->teamWith('viewer');
        $team->invitations()->create(['email' => 'pending@example.com', 'role' => 'viewer']);

        $this->actingAs($owner)->get(route('team.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Team/Show')->has('members', 2)->has('invitations', 1)->where('canManage', true));
        $this->actingAs($viewer)->get(route('team.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('members', 2)->has('invitations', 0)->where('canManage', false));
    }

    public function test_deleting_an_account_keeps_invoices_it_made_on_someone_elses_team(): void
    {
        [$owner, $accountant, $team] = $this->teamWith('accountant');
        $made = Invoice::factory()->create(['user_id' => $accountant->id, 'team_id' => $team->id]);

        $this->actingAs($accountant)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertDatabaseMissing('users', ['id' => $accountant->id]);
        $this->assertDatabaseHas('invoices', ['id' => $made->id, 'team_id' => $team->id, 'user_id' => null]);
    }

    public function test_roles_are_described_for_the_interface(): void
    {
        $this->assertSame(['owner', 'accountant', 'viewer'], array_keys(Team::ROLES));
        $this->assertSame(['accountant', 'viewer'], Team::ASSIGNABLE_ROLES);
    }
}
