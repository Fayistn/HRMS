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
        Schema::connection('tenant')->create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->integer('days_per_year');
            $table->boolean('is_paid')->default(true);
            $table->boolean('requires_proof')->default(false)->comment('Flag: true if medical/official certificate document is mandatory');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->cascadeOnDelete();
            $table->integer('year');
            $table->integer('allocated_days');
            $table->integer('used_days')->default(0);
            $table->integer('pending_days')->default(0);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::connection('tenant')->create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->integer('total_days');
            $table->text('reason')->nullable()->default(null);
            $table->string('document_path')->nullable()->default(null)->comment('File path for medical certificate or supporting document');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])
                ->default('pending')
                ->index()
                ->comment('Leave status: pending (waiting action), approved (leave granted), rejected (leave declined), cancelled (employee revoked request)');
            $table->foreignId('approved_by')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->timestamp('actioned_at')->nullable()->default(null);
            $table->text('admin_remarks')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('leave_requests');
        Schema::connection('tenant')->dropIfExists('leave_balances');
        Schema::connection('tenant')->dropIfExists('leave_types');
    }
};
