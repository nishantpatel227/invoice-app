<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

/** Clients belong to a team: members of the open team see them, owners and accountants change them. */
class ClientPolicy
{
    public function view(User $user, Client $client): bool
    {
        return $client->team_id !== null && $client->team_id === $user->current_team_id && $user->teamRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->canEditTeamData();
    }

    public function update(User $user, Client $client): bool
    {
        return $this->view($user, $client) && $user->canEditTeamData();
    }

    public function delete(User $user, Client $client): bool
    {
        return $this->update($user, $client);
    }
}
