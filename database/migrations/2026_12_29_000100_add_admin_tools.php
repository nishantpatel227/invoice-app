<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The admin area's tools (#201): blocking, Pro for free with an end date, and a record of every change. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable();
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('free_pro_until')->nullable();
        });
        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            // No foreign keys: the record outlives the accounts it's about
            $table->unsignedBigInteger('admin_id')->index();
            $table->string('admin_name');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('user_email')->nullable();
            $table->string('summary');
            $table->string('detail', 1000)->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('free_pro_until'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('blocked_at'));
    }
};
