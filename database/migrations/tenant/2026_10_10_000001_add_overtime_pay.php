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
        Schema::connection('tenant')->table('salary_revisions', function (Blueprint $table): void {
            $table->json('overtime_policy')->nullable();
        });
        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->json('overtime_context')->nullable();
            $table->unsignedInteger('confirmed_overtime_minutes')->nullable();
            $table->json('overtime_review_context')->nullable();
            $table->foreignId('overtime_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overtime_reviewed_at')->nullable();
            $table->string('overtime_review_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('overtime_reviewed_by');
            $table->dropColumn(['overtime_context', 'confirmed_overtime_minutes', 'overtime_review_context', 'overtime_reviewed_at', 'overtime_review_reason']);
        });
        Schema::connection('tenant')->table('salary_revisions', function (Blueprint $table): void {
            $table->dropColumn('overtime_policy');
        });
    }
};
