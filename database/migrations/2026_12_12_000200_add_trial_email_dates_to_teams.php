<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the "trial ends soon" and "trial ended" emails went to the owner, so each goes once. */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('trial_reminder_sent_at')->nullable()->after('trial_ends_at');
            $table->timestamp('trial_ended_sent_at')->nullable()->after('trial_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['trial_reminder_sent_at', 'trial_ended_sent_at']);
        });
    }
};
