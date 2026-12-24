<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deposits (#85), late fees (#86), a reminder before the due date (#87) and files on invoices (#89). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('deposit', 10, 2)->default(0)->after('amount_paid');
            $table->string('deposit_type', 10)->default('percent')->after('deposit');
            $table->decimal('late_fee', 10, 2)->default(0)->after('deposit_type'); // included in total
            $table->timestamp('late_fee_at')->nullable()->after('late_fee'); // kept when the fee is removed, so it isn't charged again
            $table->timestamp('due_soon_sent_at')->nullable()->after('late_fee_at');
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminder_before_days')->nullable()->after('reminder_days');
            $table->decimal('late_fee', 10, 2)->nullable()->after('reminder_before_days');
            $table->string('late_fee_type', 10)->default('percent')->after('late_fee');
            $table->unsignedSmallInteger('late_fee_days')->default(7)->after('late_fee_type');
            $table->boolean('late_fee_auto')->default(false)->after('late_fee_days');
            $table->date('late_fee_since')->nullable()->after('late_fee_auto'); // invoices already that late by then are left alone
        });

        Schema::create('invoice_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('path');
            $table->unsignedInteger('size'); // bytes
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_attachments');
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn(['reminder_before_days', 'late_fee', 'late_fee_type', 'late_fee_days', 'late_fee_auto', 'late_fee_since']));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['deposit', 'deposit_type', 'late_fee', 'late_fee_at', 'due_soon_sent_at']));
    }
};
