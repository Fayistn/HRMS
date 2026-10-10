<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'landlord';

    public function up(): void
    {
        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->decimal('per_user_monthly', 10, 2)->nullable();
            $table->decimal('per_user_yearly', 10, 2)->nullable();
        });

        Schema::connection('landlord')->table('subscriptions', function (Blueprint $table): void {
            $table->unsignedInteger('allocated_users')->nullable();
            $table->decimal('per_user_monthly', 10, 2)->nullable();
            $table->decimal('per_user_yearly', 10, 2)->nullable();
        });

        // Replace only the original seed text; preserve any custom descriptions.
        foreach ([
            'starter' => ['Ideal for small businesses and startups up to 15 employees.', 'Essential employee, attendance, and leave management for small teams.'],
            'professional' => ['Perfect for growing companies with up to 50 employees requiring payroll.', 'Employee management and payroll tools for growing teams.'],
            'enterprise' => ['Full-featured enterprise suite with unlimited employees and custom permissions.', 'Advanced people management with custom permissions and multiple branches.'],
        ] as $slug => [$old, $new]) {
            DB::connection('landlord')->table('plans')->where('slug', $slug)->where('description', $old)->update(['description' => $new]);
        }
    }

    public function down(): void
    {
        Schema::connection('landlord')->table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['allocated_users', 'per_user_monthly', 'per_user_yearly']);
        });
        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->dropColumn(['per_user_monthly', 'per_user_yearly']);
        });
    }
};
