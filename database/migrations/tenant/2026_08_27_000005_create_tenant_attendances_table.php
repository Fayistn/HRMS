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
        Schema::connection('tenant')->create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('date')->index();
            $table->time('clock_in')->nullable()->default(null);
            $table->time('clock_out')->nullable()->default(null);
            $table->decimal('total_hours', 5, 2)->nullable()->default(null);
            $table->enum('status', ['present', 'absent', 'half_day', 'late', 'holiday', 'on_leave'])
                ->default('present')
                ->index()
                ->comment('Attendance statuses: present (worked full shift), absent (not logged), half_day (worked under 4h), late (logged after grace period), holiday (company off-day), on_leave (excused absence)');
            $table->string('clock_in_ip', 50)->nullable()->default(null);
            $table->string('clock_in_location')->nullable()->default(null)->comment('GPS coordinates: latitude, longitude');
            $table->text('notes')->nullable()->default(null);
            $table->softDeletes();
            $table->timestamps();

            // Ensure unique record per employee per day
            $table->unique(['employee_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendances');
    }
};
