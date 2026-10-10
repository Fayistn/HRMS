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
        Schema::connection('tenant')->create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 50)->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable()->default(null);
            $table->string('email')->unique();
            $table->string('personal_email')->nullable()->default(null);
            $table->string('phone', 50)->nullable()->default(null);
            $table->enum('gender', ['male', 'female', 'other'])
                ->nullable()
                ->default(null)
                ->comment('Gender types: male, female, other');
            $table->date('date_of_birth')->nullable()->default(null);
            $table->string('national_id_number')->nullable()->default(null)->comment('Encrypted Passport, SSN, or national identification');
            $table->date('joining_date');
            $table->date('probation_end_date')->nullable()->default(null);
            $table->enum('employment_type', ['full_time', 'part_time', 'contract', 'intern'])
                ->default('full_time')
                ->comment('Employment types: full_time (regular), part_time (half-time), contract (external), intern (learning/probation)');
            $table->enum('employment_status', ['active', 'on_leave', 'resigned', 'terminated'])
                ->default('active')
                ->index()
                ->comment('Status types: active (currently working), on_leave (temporary leave), resigned (quit), terminated (dismissed)');
            $table->foreignId('branch_id')->nullable()->default(null)->constrained('branches')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->default(null)->constrained('departments')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->default(null)->constrained('designations')->nullOnDelete();
            $table->foreignId('reporting_manager_id')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->string('avatar_path')->nullable()->default(null);
            $table->string('bank_name', 100)->nullable()->default(null);
            $table->string('bank_account_number')->nullable()->default(null)->comment('Encrypted bank account string');
            $table->string('bank_swift_iban', 100)->nullable()->default(null);
            $table->decimal('basic_salary', 12, 2)->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();
        });

        // Add foreign key constraint for departments.head_employee_id to refer back to employees.id
        Schema::connection('tenant')->table('departments', function (Blueprint $table) {
            $table->foreign('head_employee_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('departments', function (Blueprint $table) {
            $table->dropForeign(['head_employee_id']);
        });

        Schema::connection('tenant')->dropIfExists('employees');
    }
};
