<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/** Invoices belong to a team: members of the open team see them, owners and accountants change them. */
class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool
    {
        return $invoice->team_id !== null && $invoice->team_id === $user->current_team_id && $user->teamRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->canEditTeamData();
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->view($user, $invoice) && $user->canEditTeamData();
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $this->update($user, $invoice);
    }
}
