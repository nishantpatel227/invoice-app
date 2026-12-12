<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The team's Stripe customer and paid plan subscription, kept in step by the billing webhook. */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('stripe_customer_id')->nullable()->unique()->after('trial_ended_sent_at');
            $table->string('stripe_subscription_id')->nullable()->unique()->after('stripe_customer_id');
            // Stripe's status: trialing, active, past_due, canceled, unpaid, incomplete, …
            $table->string('subscription_status', 30)->nullable()->after('stripe_subscription_id');
            $table->string('subscription_interval', 10)->nullable()->after('subscription_status');
            $table->timestamp('subscription_renews_at')->nullable()->after('subscription_interval');
            $table->boolean('subscription_cancels')->default(false)->after('subscription_renews_at');
            $table->timestamp('payment_failed_at')->nullable()->after('subscription_cancels');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropUnique(['stripe_subscription_id']);
            $table->dropColumn([
                'stripe_customer_id', 'stripe_subscription_id', 'subscription_status', 'subscription_interval',
                'subscription_renews_at', 'subscription_cancels', 'payment_failed_at',
            ]);
        });
    }
};
