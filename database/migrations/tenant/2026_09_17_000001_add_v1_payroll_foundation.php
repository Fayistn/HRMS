<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->json('payroll_policy')->nullable();
            $table->json('holidays')->nullable();
            $table->string('leave_counting', 20)->default('calendar')->comment('Values: calendar, working');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::connection('tenant')->table('company_settings')->insert([
            'id' => 1,
            'payroll_policy' => json_encode(['unpaid_basis' => 'basic', 'unpaid_divisor' => 'calendar', 'working_days' => [1, 2, 3, 4, 5]], JSON_THROW_ON_ERROR),
            'holidays' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::connection('tenant')->table('employees', function (Blueprint $table): void {
            $table->date('leaving_date')->nullable()->index();
            $table->boolean('payroll_enabled')->default(true)->comment('Include this employee in payroll; disable for administrative-only profiles');
        });
        Schema::connection('tenant')->create('salary_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('effective_from')->index();
            $table->json('components');
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['employee_id', 'effective_from']);
        });
        Schema::connection('tenant')->table('payrolls', function (Blueprint $table): void {
            $table->json('policy_snapshot')->nullable();
            $table->json('review_issues')->nullable();
            $table->string('input_fingerprint', 64)->nullable();
            $table->foreignId('prepared_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
        });
        Schema::connection('tenant')->table('salary_slips', function (Blueprint $table): void {
            $table->json('employee_snapshot')->nullable();
            $table->json('calculation_snapshot')->nullable();
        });
        Schema::connection('tenant')->table('leave_requests', function (Blueprint $table): void {
            $table->json('chargeable_dates')->nullable();
        });
        Schema::connection('tenant')->table('leave_balances', function (Blueprint $table): void {
            $table->unsignedInteger('opening_used_days')->default(0);
        });
        Schema::connection('tenant')->create('payroll_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('kind', 20)->comment('Values: earning, deduction');
            $table->decimal('amount', 12, 2);
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('payroll_adjustments');
        Schema::connection('tenant')->table('leave_balances', fn (Blueprint $t) => $t->dropColumn('opening_used_days'));
        Schema::connection('tenant')->table('leave_requests', fn (Blueprint $t) => $t->dropColumn('chargeable_dates'));
        Schema::connection('tenant')->table('salary_slips', fn (Blueprint $t) => $t->dropColumn(['employee_snapshot', 'calculation_snapshot']));
        Schema::connection('tenant')->table('payrolls', function (Blueprint $t): void {
            foreach (['prepared_by_user_id', 'approved_by_user_id', 'paid_by_user_id'] as $column) {
                $t->dropConstrainedForeignId($column);
            }
            $t->dropColumn(['policy_snapshot', 'review_issues', 'input_fingerprint', 'approved_at', 'paid_at']);
        });
        Schema::connection('tenant')->dropIfExists('salary_revisions');
        Schema::connection('tenant')->table('employees', fn (Blueprint $t) => $t->dropColumn(['leaving_date', 'payroll_enabled']));
        Schema::connection('tenant')->dropIfExists('company_settings');
    }
};
