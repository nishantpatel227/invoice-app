<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each team's plan (free or paid) and when its trial ends. Teams that already exist get a fresh 30-day trial. */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('plan', 20)->default('free')->after('personal_team');
            $table->timestamp('trial_ends_at')->nullable()->after('plan');
        });

        DB::table('teams')->update(['trial_ends_at' => now()->addDays((int) config('plans.trial_days', 30))]);
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['plan', 'trial_ends_at']);
        });
    }
};
