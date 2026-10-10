<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The database connection name.
     */
    protected $connection = 'tenant';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('housing_allowance', 12, 2)->default(0.00);
            $table->decimal('transport_allowance', 12, 2)->default(0.00);
            $table->decimal('medical_allowance', 12, 2)->default(0.00);
            $table->decimal('other_allowances', 12, 2)->default(0.00);
            $table->decimal('tax_deduction', 12, 2)->default(0.00);
            $table->decimal('provident_fund_pension', 12, 2)->default(0.00)->comment('Social security, pension, or GOSI');
            $table->decimal('other_deductions', 12, 2)->default(0.00);
            $table->decimal('net_salary', 12, 2);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->integer('month');
            $table->integer('year');
            $table->integer('total_employees');
            $table->decimal('total_gross', 14, 2);
            $table->decimal('total_deductions', 14, 2);
            $table->decimal('total_net', 14, 2);
            $table->enum('status', ['draft', 'approved', 'paid'])
                ->default('draft')
                ->index()
                ->comment('Payroll processing state: draft (reviewing calculations), approved (locked & confirmed), paid (slips dispatched to bank)');
            $table->foreignId('processed_by')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->timestamp('processed_at')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['month', 'year']);
        });

        Schema::connection('tenant')->create('salary_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('total_allowances', 12, 2);
            $table->decimal('total_deductions', 12, 2);
            $table->decimal('net_salary', 12, 2);
            $table->json('earnings_breakdown')->nullable()->default(null)->comment('JSON containing HRA, Transport, Medical details');
            $table->json('deductions_breakdown')->nullable()->default(null)->comment('JSON containing Tax, Pension details');
            $table->enum('payment_status', ['unpaid', 'paid'])
                ->default('unpaid')
                ->index()
                ->comment('Payout status: unpaid (payout pending), paid (credited to bank account)');
            $table->date('payment_date')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['payroll_id', 'employee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('salary_slips');
        Schema::connection('tenant')->dropIfExists('payrolls');
        Schema::connection('tenant')->dropIfExists('salary_structures');
    }
};
