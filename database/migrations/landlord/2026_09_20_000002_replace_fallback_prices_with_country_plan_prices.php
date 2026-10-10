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
        $schema = Schema::connection('landlord');

        if (! $schema->hasColumn('plan_prices', 'country_id')) {
            $schema->table('plan_prices', function (Blueprint $table): void {
                $table->foreignId('country_id')
                    ->nullable()
                    ->after('plan_id')
                    ->constrained('countries')
                    ->restrictOnDelete();
            });
        }

        if ($schema->hasColumn('plan_prices', 'market_code')) {
            $countries = DB::connection('landlord')->table('countries')->pluck('id', 'code');
            foreach ($countries as $countryCode => $countryId) {
                DB::connection('landlord')->table('plan_prices')
                    ->where('market_code', $countryCode)
                    ->update(['country_id' => $countryId]);
            }
        }

        $legacyPriceIds = DB::connection('landlord')->table('plan_prices')
            ->whereNull('country_id')
            ->pluck('id');

        if ($legacyPriceIds->isNotEmpty()) {
            DB::connection('landlord')->table('subscriptions')
                ->whereIn('plan_price_id', $legacyPriceIds)
                ->update(['plan_price_id' => null]);

            DB::connection('landlord')->table('plan_prices')
                ->whereIn('id', $legacyPriceIds)
                ->delete();
        }

        if (! $schema->hasIndex('plan_prices', 'plan_prices_plan_id_lookup_index')) {
            $schema->table('plan_prices', function (Blueprint $table): void {
                // MySQL may use the old composite unique index for the plan FK.
                $table->index('plan_id', 'plan_prices_plan_id_lookup_index');
            });
        }

        $schema->table('plan_prices', function (Blueprint $table) use ($schema): void {
            if ($schema->hasIndex('plan_prices', 'plan_prices_plan_id_market_code_unique')) {
                $table->dropUnique('plan_prices_plan_id_market_code_unique');
            }

            if ($schema->hasIndex('plan_prices', 'plan_prices_market_code_is_active_index')) {
                $table->dropIndex('plan_prices_market_code_is_active_index');
            }

            if ($schema->hasIndex('plan_prices', 'plan_prices_is_default_index')) {
                $table->dropIndex('plan_prices_is_default_index');
            }
        });

        $legacyColumns = array_values(array_filter(
            ['market_code', 'market_name', 'is_default'],
            fn (string $column): bool => $schema->hasColumn('plan_prices', $column),
        ));

        if ($legacyColumns !== []) {
            $schema->table('plan_prices', function (Blueprint $table) use ($legacyColumns): void {
                $table->dropColumn($legacyColumns);
            });
        }

        if (! $schema->hasIndex('plan_prices', 'plan_prices_plan_id_country_id_unique')) {
            $schema->table('plan_prices', function (Blueprint $table): void {
                $table->unique(['plan_id', 'country_id']);
            });
        }

        $schema->table('plan_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('country_id')->nullable(false)->change();
        });

        $legacyPlanColumns = array_values(array_filter(
            ['price_monthly', 'price_yearly', 'currency'],
            fn (string $column): bool => $schema->hasColumn('plans', $column),
        ));

        if ($legacyPlanColumns !== []) {
            $schema->table('plans', function (Blueprint $table) use ($legacyPlanColumns): void {
                $table->dropColumn($legacyPlanColumns);
            });
        }
    }

    public function down(): void
    {
        Schema::connection('landlord')->table('plans', function (Blueprint $table): void {
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            $table->string('currency', 3)->default('USD');
        });

        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->dropUnique(['plan_id', 'country_id']);
            $table->string('market_code', 10)->nullable();
            $table->string('market_name', 100)->nullable();
            $table->boolean('is_default')->default(false)->index();
        });

        $countries = DB::connection('landlord')->table('countries')->get(['id', 'code', 'name']);
        foreach ($countries as $country) {
            DB::connection('landlord')->table('plan_prices')
                ->where('country_id', $country->id)
                ->update([
                    'market_code' => $country->code,
                    'market_name' => $country->name,
                ]);
        }

        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->unique(['plan_id', 'market_code']);
            $table->index(['market_code', 'is_active']);
            $table->dropConstrainedForeignId('country_id');
        });
    }
};
