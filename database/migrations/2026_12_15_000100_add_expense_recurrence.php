<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('frequency', 12)->nullable();
            $table->date('next_run_on')->nullable()->index();
            $table->unsignedBigInteger('source_expense_id')->nullable();
            $table->date('occurrence_on')->nullable();
            $table->unique(['source_expense_id', 'occurrence_on']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropUnique(['source_expense_id', 'occurrence_on']);
            $table->dropIndex(['next_run_on']);
            $table->dropColumn(['frequency', 'next_run_on', 'source_expense_id', 'occurrence_on']);
        });
    }
};
