<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes the companies of each customer in the order they followed them, the keyset that pages
     * `/me/followed-companies` (ADR 0005); the unique pair leads with the company and cannot serve it.
     */
    public function up(): void
    {
        Schema::table('company_customers', static function (Blueprint $table): void {
            $table->index(['customer_id', 'followed_at', 'company_id'], 'company_customers_followed_order_index');
        });
    }

    /**
     * Drops the index, after giving the customer's foreign key an index of its own: MySQL serves the
     * key from this one and refuses to drop it otherwise.
     */
    public function down(): void
    {
        Schema::table('company_customers', static function (Blueprint $table): void {
            $table->index('customer_id');
            $table->dropIndex('company_customers_followed_order_index');
        });
    }
};
