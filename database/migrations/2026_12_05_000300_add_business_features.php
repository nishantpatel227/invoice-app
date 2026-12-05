<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: business settings, per-line taxes, payments, estimates, products,
 * recurring invoices, reminders and the client portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Business settings live on the team (a team is a business)
        Schema::table('teams', function (Blueprint $table) {
            $table->string('logo_path')->nullable();
            $table->string('business_email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('province', 10)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country')->nullable()->default('Canada');
            $table->string('tax_number', 50)->nullable();
            $table->string('default_currency', 3)->default('CAD');
            $table->unsignedSmallInteger('default_terms_days')->default(14);
            $table->string('default_tax_code', 20)->nullable();
            $table->text('default_notes')->nullable();
            $table->text('default_terms')->nullable();
            $table->string('invoice_prefix', 20)->default('INV-');
            $table->string('estimate_prefix', 20)->default('EST-');
            $table->unsignedTinyInteger('number_padding')->default(5);
            $table->boolean('reminders_enabled')->default(false);
            $table->json('reminder_days')->nullable();
            $table->string('email_subject')->nullable();
            $table->text('email_message')->nullable();
            $table->text('stripe_secret')->nullable();          // encrypted
            $table->text('stripe_webhook_secret')->nullable();  // encrypted
        });

        // Estimates share the invoices table: same lines, editor and PDF
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('type', 10)->default('invoice')->after('team_id');
            $table->string('status', 20)->default('draft')->change();
            $table->decimal('tax_total', 10, 2)->default(0)->after('tax_percent');
            $table->json('tax_breakdown')->nullable()->after('tax_total');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('public_token', 64)->nullable()->unique();
            $table->foreignId('converted_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('estimate_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->unsignedBigInteger('recurring_profile_id')->nullable()->index();
            $table->index(['team_id', 'type', 'status']);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->text('description')->change();
            $table->string('tax_code', 20)->nullable()->after('amount');
            $table->unsignedBigInteger('product_id')->nullable()->after('invoice_id');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('portal_token', 64)->nullable()->unique();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->date('paid_at');
            $table->string('method', 20)->default('other'); // etransfer, cheque, cash, card, bank, stripe, other
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->string('stripe_session_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['team_id', 'paid_at']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->string('unit', 20)->nullable(); // hour, day, item, month…
            $table->string('tax_code', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['team_id', 'name']);
        });

        Schema::create('recurring_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->json('template'); // lines, notes, terms, discount, shipping, currency, terms days
            $table->string('frequency', 10); // week, month, quarter, year
            $table->date('next_run_on');
            $table->date('ends_on')->nullable();
            $table->boolean('auto_send')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('invoices_created')->default(0);
            $table->foreignId('last_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'next_run_on']);
        });

        // Which overdue reminders went out, so each step is sent once
        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days_overdue');
            $table->timestamp('sent_at');
            $table->unique(['invoice_id', 'days_overdue']);
        });

        $this->backfill();
    }

    /** Existing invoices: tax lines, totals, a payment for each paid invoice, sent dates. */
    private function backfill(): void
    {
        $codeFor = [0 => 'none', 5 => 'gst', 13 => 'hst13', 15 => 'hst15', 14 => 'hst14', '14.975' => 'gst_qst', 12 => 'gst_pst_bc'];

        DB::table('invoices')->orderBy('id')->each(function ($invoice) use ($codeFor) {
            $rate = (float) $invoice->tax_percent;
            $key = rtrim(rtrim(number_format($rate, 3, '.', ''), '0'), '.');
            $code = $codeFor[$key] ?? null;
            $subtotal = (float) DB::table('invoice_items')->where('invoice_id', $invoice->id)->sum('amount');
            $taxable = $subtotal - round($subtotal * (float) $invoice->discount / 100, 2);
            $tax = round($taxable * $rate / 100, 2);
            $breakdown = $rate > 0 ? [['label' => $code ? config("taxes.codes.$code.label") : "Tax {$key}%", 'name' => 'Tax', 'rate' => $rate, 'amount' => $tax]] : [];

            if ($code !== null) {
                // A known rate becomes a per-line tax; custom rates stay as the invoice-wide rate
                DB::table('invoice_items')->where('invoice_id', $invoice->id)->update(['tax_code' => $code]);
                if ($code !== 'none') {
                    $breakdown = collect(config("taxes.codes.$code.parts"))->map(fn ($p) => [
                        'label' => $p[0].' '.rtrim(rtrim(number_format($p[1], 3, '.', ''), '0'), '.').'%', 'name' => $p[0], 'rate' => $p[1],
                        'amount' => round($taxable * $p[1] / 100, 2),
                    ])->all();
                    $tax = round(array_sum(array_column($breakdown, 'amount')), 2);
                }
            }

            DB::table('invoices')->where('id', $invoice->id)->update([
                'tax_percent' => $code !== null ? 0 : $rate,
                'tax_total' => $tax,
                'tax_breakdown' => json_encode($breakdown),
                'sent_at' => $invoice->status !== 'draft' ? $invoice->updated_at : null,
                'paid_at' => $invoice->status === 'paid' ? $invoice->updated_at : null,
                'amount_paid' => $invoice->status === 'paid' ? $invoice->total : 0,
            ]);

            if ($invoice->status === 'paid' && $invoice->team_id) {
                DB::table('payments')->insert([
                    'team_id' => $invoice->team_id, 'invoice_id' => $invoice->id, 'user_id' => $invoice->user_id,
                    'amount' => $invoice->total, 'paid_at' => substr((string) $invoice->updated_at, 0, 10) ?: now()->toDateString(),
                    'method' => 'other', 'notes' => 'Recorded when payments started being tracked.',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_reminders');
        Schema::dropIfExists('recurring_profiles');
        Schema::dropIfExists('products');
        Schema::dropIfExists('payments');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('portal_token'));
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn(['tax_code', 'product_id']));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['converted_invoice_id']);
            $table->dropForeign(['estimate_id']);
            $table->dropIndex(['team_id', 'type', 'status']);
            $table->dropUnique(['public_token']);
            $table->dropColumn(['type', 'tax_total', 'tax_breakdown', 'sent_at', 'viewed_at', 'paid_at', 'valid_until', 'public_token', 'converted_invoice_id', 'estimate_id', 'recurring_profile_id']);
        });
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn([
            'logo_path', 'business_email', 'phone', 'website', 'address_line1', 'address_line2', 'city', 'province', 'postal_code', 'country',
            'tax_number', 'default_currency', 'default_terms_days', 'default_tax_code', 'default_notes', 'default_terms', 'invoice_prefix',
            'estimate_prefix', 'number_padding', 'reminders_enabled', 'reminder_days', 'email_subject', 'email_message', 'stripe_secret', 'stripe_webhook_secret',
        ]));
    }
};
