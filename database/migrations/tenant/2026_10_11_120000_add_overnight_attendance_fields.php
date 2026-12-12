<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('work_schedules', function (Blueprint $table): void {
            $table->boolean('ends_next_day')->nullable()->comment('True: scheduled end is on the following date; null/false: same day');
        });
        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->date('clock_out_date')->nullable();
            $table->string('attendance_timezone', 100)->nullable();
            $table->dateTime('clock_in_at_utc')->nullable();
            $table->dateTime('clock_out_at_utc')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('attendances', fn (Blueprint $table) => $table->dropColumn(['clock_out_date', 'attendance_timezone', 'clock_in_at_utc', 'clock_out_at_utc']));
        Schema::connection('tenant')->table('work_schedules', fn (Blueprint $table) => $table->dropColumn('ends_next_day'));
    }
};
