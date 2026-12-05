<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teams: invoices and clients belong to a team, people join it with a role
 * (owner, accountant or viewer). Every existing user gets a personal team
 * holding the invoices and clients they already have.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the owner
            $table->string('name');
            $table->boolean('personal_team')->default(false);
            $table->timestamps();
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
        });

        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20);
            $table->timestamps();
            $table->unique(['team_id', 'email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_team_id')->nullable()->after('email')->constrained('teams')->nullOnDelete();
        });

        // Invoices and clients move from "the user's" to "the team's". user_id stays as who created it,
        // and no longer deletes the invoice when that person deletes their account.
        // The foreign key goes first: MySQL uses the unique index to back it
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'invoice_number']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreignId('team_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('team_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::table('users')->orderBy('id')->each(function ($user) {
            $now = now();
            $teamId = DB::table('teams')->insertGetId([
                'user_id' => $user->id, 'name' => $user->name, 'personal_team' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('team_user')->insert([
                'team_id' => $teamId, 'user_id' => $user->id, 'role' => 'owner',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('users')->where('id', $user->id)->update(['current_team_id' => $teamId]);
            DB::table('invoices')->where('user_id', $user->id)->update(['team_id' => $teamId]);
            DB::table('clients')->where('user_id', $user->id)->update(['team_id' => $teamId]);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['team_id', 'invoice_number']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropForeign(['user_id']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['team_id', 'invoice_number']);
            $table->dropColumn('team_id');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['user_id', 'invoice_number']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_team_id');
        });
        Schema::dropIfExists('team_invitations');
        Schema::dropIfExists('team_user');
        Schema::dropIfExists('teams');
    }
};
