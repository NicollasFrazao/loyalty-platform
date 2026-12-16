<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the wallets, one per customer and company, and their append-only ledger (L4a, #79).
     *
     * A balance is never stored: it is the sum of the wallet's entries (ADR 0008).
     */
    public function up(): void
    {
        Schema::create('wallets', static function (Blueprint $table): void {
            // The row a purchase locks (SELECT ... FOR UPDATE) before it reads or appends to the
            // ledger, so the wallet's movements run one at a time. It holds no balance.
            $table->id();
            // A ledger is never deleted, not even with its company or its customer (who is
            // anonymised, never deleted).
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unique(['customer_id', 'company_id']);
        });

        Schema::create('wallet_entries', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            // The wallet's company again, for the unique key of the purchase references.
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            // Signed: positive when the entry adds to the balance, negative when it takes from it,
            // so the balance is SUM(amount_cents).
            $table->bigInteger('amount_cents');
            // The purchase the entry records; null for an entry no purchase caused (a debit, an
            // expiry, in later phases). Case matters in a reference, hence the binary collation.
            $table->string('purchase_reference', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->unsignedBigInteger('purchase_cents')->nullable();
            $table->timestamp('recorded_at');
            // A purchase reference is credited once per company; MySQL lets several NULLs in.
            $table->unique(['company_id', 'purchase_reference']);
            $table->index(['wallet_id', 'id']);
        });
    }

    /**
     * Drops the tables.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_entries');
        Schema::dropIfExists('wallets');
    }
};
