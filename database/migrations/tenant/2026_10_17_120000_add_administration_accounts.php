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
        Schema::connection('tenant')->table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        foreach (['manage_billing', 'manage_administration_accounts'] as $name) {
            DB::connection('tenant')->table('permissions')->insertOrIgnore(['name' => $name, 'group' => 'settings', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve approval attribution and account permissions. Use an approved database backup to reverse this migration.');
    }
};
