<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily totals for the free tool (for example PDFs downloaded). Only a date, a
     * name and a number: no visitors, addresses or invoice contents.
     */
    public function up(): void
    {
        Schema::create('daily_counts', function (Blueprint $table) {
            $table->date('day');
            $table->string('metric', 50);
            $table->unsignedInteger('count')->default(0);
            $table->primary(['day', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_counts');
    }
};
