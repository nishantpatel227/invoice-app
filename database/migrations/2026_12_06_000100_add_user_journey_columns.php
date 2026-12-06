<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v0.9 user journey:
 * - Bill to someone without a saved client: to_name (already there), to_email, to_address.
 * - A custom tax rate for businesses outside Canada: lines with tax code "custom" use the invoice's
 *   tax_name and tax_percent (now with 3 decimals, e.g. 8.875%). Teams keep a default for new invoices.
 * - First sign-in setup: teams that existed before are treated as set up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('to_email')->nullable()->after('to_name');
            $table->text('to_address')->nullable()->after('to_email');
            $table->string('tax_name', 40)->nullable()->after('tax_percent');
            $table->decimal('tax_percent', 6, 3)->default(0)->change();
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->string('custom_tax_name', 40)->nullable()->after('default_tax_code');
            $table->decimal('custom_tax_rate', 6, 3)->nullable()->after('custom_tax_name');
            $table->timestamp('setup_completed_at')->nullable();
        });

        DB::table('teams')->update(['setup_completed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['custom_tax_name', 'custom_tax_rate', 'setup_completed_at']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['to_email', 'to_address', 'tax_name']);
            $table->decimal('tax_percent', 5, 2)->default(0)->change();
        });
    }
};
