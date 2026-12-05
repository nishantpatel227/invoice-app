<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: who did what (activity per team), sign-in history, signed-in devices,
 * a trash for invoices and clients, and remembered filters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->index(['team_id', 'created_at']);
        });

        // Every sign-in attempt, good or bad, for the account's sign-in history
        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('event', 30); // signed_in, failed, locked_out, two_factor_failed
            $table->string('method', 20)->nullable(); // password, passkey, google, microsoft
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_id', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        // Browsers someone is signed in on. A device cookie ties requests to a row,
        // so one device can be signed out even if it chose "keep me signed in".
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64);
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('signed_out_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('invoices', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('preferences'));
        Schema::dropIfExists('user_devices');
        Schema::dropIfExists('login_events');
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropIndex(['team_id', 'created_at']);
            $table->dropColumn('team_id');
        });
    }
};
