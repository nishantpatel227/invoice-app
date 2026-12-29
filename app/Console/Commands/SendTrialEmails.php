<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Notifications\TrialEnded;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Command;

/** Emails each trial team's owner 3 days before the trial ends and once it has ended. Each email goes once. */
class SendTrialEmails extends Command
{
    protected $signature = 'plans:send-trial-emails';

    protected $description = 'Email owners whose trial ends soon or has just ended';

    public function handle(): int
    {
        $soon = 0;
        $ended = 0;

        // Nothing goes to a blocked owner
        $teams = fn () => Team::where('plan', '!=', 'paid')->whereDoesntHave('owner', fn ($q) => $q->whereNotNull('blocked_at'));

        $teams()->whereNull('trial_reminder_sent_at')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(3)])
            ->with('owner')->each(function (Team $team) use (&$soon) {
                $team->owner?->notify(new TrialEndingSoon($team));
                $team->forceFill(['trial_reminder_sent_at' => now()])->save();
                $soon++;
            });

        // Only recent endings, so a team whose trial ended long ago isn't emailed out of the blue
        $teams()->whereNull('trial_ended_sent_at')
            ->whereBetween('trial_ends_at', [now()->subDays(7), now()])
            ->with('owner')->each(function (Team $team) use (&$ended) {
                $team->owner?->notify(new TrialEnded($team));
                $team->forceFill(['trial_ended_sent_at' => now()])->save();
                $ended++;
            });

        $this->info("{$soon} trial ending soon, {$ended} trial ended.");

        return self::SUCCESS;
    }
}
