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
        Schema::connection('tenant')->create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('asset_code', 50)->unique();
            $table->enum('category', [
                'laptop',
                'desktop',
                'mobile',
                'tablet',
                'vehicle',
                'furniture',
                'equipment',
                'access_card',
                'other',
            ])->default('laptop')->index();
            $table->string('brand', 100)->nullable()->default(null);
            $table->string('model', 100)->nullable()->default(null);
            $table->string('serial_number', 100)->nullable()->default(null)->index();
            $table->date('purchase_date')->nullable()->default(null);
            $table->decimal('purchase_cost', 12, 2)->nullable()->default(null);
            $table->date('warranty_expiry')->nullable()->default(null);
            $table->enum('status', [
                'available',
                'assigned',
                'under_maintenance',
                'retired',
            ])->default('available')->index();
            $table->foreignId('employee_id')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->date('assigned_date')->nullable()->default(null);
            $table->text('notes')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('tenant')->create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('assigned_date');
            $table->date('returned_date')->nullable()->default(null);
            $table->string('condition_on_assignment', 100)->default('Good');
            $table->string('condition_on_return', 100)->nullable()->default(null);
            $table->foreignId('assigned_by')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->default(null)->constrained('employees')->nullOnDelete();
            $table->text('notes')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('asset_assignments');
        Schema::connection('tenant')->dropIfExists('assets');
    }
};
