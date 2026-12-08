<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the tables of each company's check-in rules and levels, the check-ins, and each
     * customer's standing at each company (L3b, #42).
     *
     * A level is never stored: it is computed from the standing.
     */
    public function up(): void
    {
        Schema::create('check_in_rules', static function (Blueprint $table): void {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('cooldown_minutes');
            $table->string('confirmation', 20);
            // No geofence while these are null: the company accepts check-ins from anywhere.
            $table->decimal('geofence_latitude', 9, 6)->nullable();
            $table->decimal('geofence_longitude', 9, 6)->nullable();
            $table->unsignedSmallInteger('geofence_radius_meters')->nullable();
        });

        Schema::create('level_bases', static function (Blueprint $table): void {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('basis', 20);
        });

        Schema::create('levels', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // Confirmed check-ins or cents spent, as the company's basis says.
            $table->unsignedBigInteger('threshold');
            $table->unsignedSmallInteger('cashback_basis_points');
            $table->unique(['company_id', 'threshold']);
        });

        Schema::create('check_ins', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            // Null when the app sent no location.
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->timestamp('checked_in_at');
            $table->index(['customer_id', 'company_id', 'status']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('standings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('check_ins');
            // Written by the wallet (L4); zero until then.
            $table->unsignedBigInteger('spent_cents');
            $table->unique(['customer_id', 'company_id']);
        });
    }

    /**
     * Drops the tables.
     */
    public function down(): void
    {
        Schema::dropIfExists('standings');
        Schema::dropIfExists('check_ins');
        Schema::dropIfExists('levels');
        Schema::dropIfExists('level_bases');
        Schema::dropIfExists('check_in_rules');
    }
};
