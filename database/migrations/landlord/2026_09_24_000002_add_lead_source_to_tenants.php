<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'landlord';

    public function up(): void
    {
        Schema::connection('landlord')->table('tenants', function (Blueprint $table): void {
            $table->string('lead_source', 40)->nullable()->after('contact_phone')->index();
            $table->string('lead_source_details')->nullable()->after('lead_source');
        });
    }

    public function down(): void
    {
        Schema::connection('landlord')->table('tenants', function (Blueprint $table): void {
            $table->dropIndex(['lead_source']);
            $table->dropColumn(['lead_source', 'lead_source_details']);
        });
    }
};
