<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Lines keep the order they were saved in; monthly schedules remember their day (the 31st stays the 31st after February)
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->nullable();
        });
        Schema::table('recurring_profiles', function (Blueprint $table) {
            $table->unsignedTinyInteger('anchor_day')->nullable();
        });

        DB::table('recurring_profiles')->whereNotNull('next_run_on')->orderBy('id')->each(
            fn ($p) => DB::table('recurring_profiles')->where('id', $p->id)->update(['anchor_day' => CarbonImmutable::parse($p->next_run_on)->day]),
        );
    }

    public function down(): void
    {
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn('position'));
        Schema::table('recurring_profiles', fn (Blueprint $table) => $table->dropColumn('anchor_day'));
    }
};
