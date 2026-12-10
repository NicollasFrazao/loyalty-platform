<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates `company_staff`, one assignment of a staff member to a company with their role there,
     * moves each staff member's company and role into it, and drops the two columns from `users`.
     */
    public function up(): void
    {
        Schema::create('company_staff', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            // The companies of one person, at sign-in and on the list of their companies.
            $table->index(['user_id', 'company_id']);
        });

        DB::table('company_staff')->insertUsing(
            ['company_id', 'user_id', 'role', 'created_at', 'updated_at'],
            DB::table('users')->select(['company_id', 'id', 'role', 'created_at', 'updated_at'])->orderBy('id'),
        );

        Schema::table('users', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn('role');
        });
    }

    /**
     * Puts each staff member's first assignment back into `users` and drops `company_staff`.
     *
     * The columns come back nullable: a person with no assignment left has no company to take, and
     * the other assignments of a person are lost.
     */
    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->nullable()->after('password');
        });

        $first = static fn (string $column): Builder => DB::table('company_staff')
            ->select($column)
            ->whereColumn('company_staff.user_id', 'users.id')
            ->orderBy('company_staff.id')
            ->limit(1);

        DB::table('users')->update(['company_id' => $first('company_id'), 'role' => $first('role')]);

        Schema::dropIfExists('company_staff');
    }
};
