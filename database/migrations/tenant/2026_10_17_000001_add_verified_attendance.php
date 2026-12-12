<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('company_settings', function (Blueprint $table): void {
            $table->json('attendance_policy')->nullable();
        });
        Schema::connection('tenant')->table('branches', function (Blueprint $table): void {
            $table->json('attendance_verification')->nullable();
        });
        Schema::connection('tenant')->table('attendance_punches', function (Blueprint $table): void {
            $table->json('verification')->nullable();
        });
        Schema::connection('tenant')->create('attendance_arrangements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('mode')->comment('Values: office, remote, field');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->json('branch_ids')->nullable();
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'starts_on', 'ends_on']);
        });
        // Challenges are short-lived protocol records, not operational attendance records.
        Schema::connection('tenant')->create('attendance_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('user_id')->constrained('users');
            $table->string('token_hash', 64)->unique();
            $table->string('action')->comment('Values: clock_in, clock_out');
            $table->string('policy_hash', 64);
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
        });
        Schema::connection('tenant')->create('attendance_verification_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('user_id')->constrained('users');
            $table->string('action')->comment('Values: clock_in, clock_out');
            $table->string('failure_code');
            $table->string('message', 500);
            $table->json('evidence')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'created_at']);
        });
        Schema::connection('tenant')->create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('attendance_id')->nullable()->constrained('attendances');
            $table->foreignId('verification_attempt_id')->nullable()->constrained('attendance_verification_attempts');
            $table->date('date');
            $table->json('requested_interval');
            $table->json('attendance_snapshot')->nullable();
            $table->string('reason', 500);
            $table->string('status')->default('pending')->comment('Values: pending, approved, rejected, cancelled');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'date', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['attendance_corrections', 'attendance_verification_attempts', 'attendance_challenges', 'attendance_arrangements'] as $table) {
            Schema::connection('tenant')->dropIfExists($table);
        }
        Schema::connection('tenant')->table('attendance_punches', fn (Blueprint $table) => $table->dropColumn('verification'));
        Schema::connection('tenant')->table('branches', fn (Blueprint $table) => $table->dropColumn('attendance_verification'));
        Schema::connection('tenant')->table('company_settings', fn (Blueprint $table) => $table->dropColumn('attendance_policy'));
    }
};
