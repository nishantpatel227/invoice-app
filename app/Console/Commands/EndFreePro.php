<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Notifications\TrialEnded;
use App\Services\StripeBilling;
use Illuminate\Console\Command;

/** Pro given for free, up to a date (admin area, #201): back to the free plan once the date has passed. */
class EndFreePro extends Command
{
    protected $signature = 'plans:end-free-pro';

    protected $description = 'Move teams whose free Pro has ended back to the free plan';

    public function handle(): int
    {
        $ended = 0;
        Team::where('free_pro_until', '<=', now())->each(function (Team $team) use (&$ended) {
            // Someone who started paying meanwhile keeps Pro
            $pays = in_array($team->subscription_status, StripeBilling::PAID_STATUSES, true);
            $team->forceFill(['free_pro_until' => null, ...($pays ? [] : ['plan' => 'free'])])->save();
            if ($team->currentPlan() === 'free' && $team->owner && ! $team->owner->isBlocked()) {
                $team->owner->notify(new TrialEnded($team, gift: true));
            }
            $ended++;
        });
        $this->info("{$ended} free Pro ended.");

        return self::SUCCESS;
    }
}
