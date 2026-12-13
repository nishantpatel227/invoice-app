<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What the quantity column is called on the invoice: qty, hours or days
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('quantity_label', 10)->default('qty')->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('quantity_label');
        });
    }
};
