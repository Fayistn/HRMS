<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'landlord';

    public function up(): void
    {
        Schema::connection('landlord')->create('plan_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('market_code', 10)->comment('Values: GLOBAL or ISO 3166-1 alpha-2 country code such as AE/IN');
            $table->string('market_name', 100)->comment('Country name, or Global Default for the fallback price');
            $table->string('currency', 3);
            $table->decimal('price_monthly', 10, 2);
            $table->decimal('price_yearly', 10, 2);
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['plan_id', 'market_code']);
            $table->index(['market_code', 'is_active']);
        });

        Schema::connection('landlord')->table('subscriptions', function (Blueprint $table): void {
            $table->foreignId('plan_price_id')->nullable()->after('plan_id')->constrained('plan_prices')->nullOnDelete();
            $table->string('billing_currency', 3)->nullable()->after('plan_price_id');
            $table->decimal('price_monthly', 10, 2)->nullable()->after('billing_currency');
            $table->decimal('price_yearly', 10, 2)->nullable()->after('price_monthly');
        });

        $plans = DB::connection('landlord')->table('plans')->orderBy('id')->get();

        foreach ($plans as $plan) {
            $priceId = DB::connection('landlord')->table('plan_prices')->insertGetId([
                'plan_id' => $plan->id,
                'market_code' => 'GLOBAL',
                'market_name' => 'Global Default',
                'currency' => strtoupper((string) $plan->currency),
                'price_monthly' => $plan->price_monthly,
                'price_yearly' => $plan->price_yearly,
                'is_default' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::connection('landlord')->table('subscriptions')
                ->where('plan_id', $plan->id)
                ->update([
                    'plan_price_id' => $priceId,
                    'billing_currency' => strtoupper((string) $plan->currency),
                    'price_monthly' => $plan->price_monthly,
                    'price_yearly' => $plan->price_yearly,
                ]);
        }
    }

    public function down(): void
    {
        Schema::connection('landlord')->table('subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('plan_price_id');
            $table->dropColumn(['billing_currency', 'price_monthly', 'price_yearly']);
        });

        Schema::connection('landlord')->dropIfExists('plan_prices');
    }
};
