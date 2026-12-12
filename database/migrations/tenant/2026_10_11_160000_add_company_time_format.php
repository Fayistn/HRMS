<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('company_settings', function (Blueprint $table): void {
            $table->string('time_format', 2)->nullable()->default('12')->comment('Values: 12 (AM/PM), 24; display and input preference only');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('company_settings', fn (Blueprint $table) => $table->dropColumn('time_format'));
    }
};
