<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The invoice's open Stripe Checkout session, so the pay link reuses it instead of opening a new one each
     * click (two open sessions could both be paid). Cleared once paid or expired.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('checkout_session_id')->nullable()->after('public_token');
            $table->text('checkout_url')->nullable()->after('checkout_session_id');
            $table->unsignedBigInteger('checkout_amount')->nullable()->after('checkout_url'); // cents
            $table->timestamp('checkout_expires_at')->nullable()->after('checkout_amount');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['checkout_session_id', 'checkout_url', 'checkout_amount', 'checkout_expires_at']);
        });
    }
};
