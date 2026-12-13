<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses (#36): what the business spent, kept for the books or billed on to a client.
 * expenses.invoice_item_id is the one line that bills it right now (unique, so it can't be billed twice);
 * invoice_items.expense_id remembers where a line came from, even after the expense is released.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('vendor');
            $table->string('category', 40);
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 12, 2); // before tax
            $table->decimal('tax_amount', 12, 2)->default(0); // tax paid on it
            $table->char('currency', 3);
            $table->boolean('billable')->default(false);
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->foreignId('invoice_item_id')->nullable()->unique()->constrained('invoice_items')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['team_id', 'date']);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('expense_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
        });
        Schema::dropIfExists('expenses');
    }
};
