<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

/** Expenses belong to a team: everyone with a seat sees them, owners and accountants add, change and bill them. */
class ExpensePolicy
{
    public function view(User $user, Expense $expense): bool
    {
        return $expense->team_id === $user->current_team_id && $user->teamRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->canEditTeamData();
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->view($user, $expense) && $user->canEditTeamData();
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }
}
