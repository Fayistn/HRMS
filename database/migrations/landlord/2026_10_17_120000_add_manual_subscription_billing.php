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
        foreach (['plan_prices' => ['price_monthly', 'price_yearly', 'per_user_monthly', 'per_user_yearly'], 'subscriptions' => ['price_monthly', 'price_yearly', 'per_user_monthly', 'per_user_yearly'], 'invoices' => ['amount']] as $name => $columns) {
            Schema::connection('landlord')->table($name, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    $table->decimal($column, 13, 3)->nullable()->change();
                }
            });
        }
        Schema::connection('landlord')->table('subscriptions', function (Blueprint $table): void {
            $table->string('billing_cycle', 10)->nullable()->comment('Values: monthly, yearly');
            $table->timestamp('billing_managed_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->nullable();
            $table->timestamp('access_extended_until')->nullable();
            $table->text('extension_reason')->nullable();
            $table->json('feature_snapshot')->nullable();
        });
        Schema::connection('landlord')->create('billing_country_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->unique()->constrained('countries');
            $table->boolean('live_enabled')->default(false);
            $table->boolean('prices_confirmed')->default(false);
            $table->json('tax_profile')->nullable();
            $table->json('bank_details')->nullable();
            $table->text('qr_path')->nullable();
            $table->text('qr_instructions')->nullable();
            $table->timestamp('pilot_verified_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('landlord')->table('invoices', function (Blueprint $table): void {
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions');
            $table->boolean('is_test')->default(false);
            $table->string('billing_state', 30)->nullable()->comment('Values: awaiting_payment, paid, void');
            $table->string('request_key', 64)->nullable()->unique();
            $table->json('billing_snapshot')->nullable();
            $table->timestamp('applied_at')->nullable();
        });
        Schema::connection('landlord')->create('subscription_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->foreignId('tenant_id')->constrained('tenants');
            $table->unsignedBigInteger('submitted_by_user_id')->nullable();
            $table->string('method', 20)->comment('Values: qr, bank');
            $table->string('reference', 200);
            $table->string('reference_hash', 64);
            $table->decimal('amount', 13, 3);
            $table->string('currency', 3);
            $table->date('payment_date');
            $table->text('receipt_path')->nullable();
            $table->string('status', 20)->default('pending')->comment('Values: pending, approved, rejected');
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('landlord_users');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
        });
        Schema::connection('landlord')->create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices');
            $table->foreignId('submission_id')->unique()->constrained('subscription_payment_submissions');
            $table->string('reference_hash', 64)->unique();
            $table->decimal('amount', 13, 3);
            $table->string('currency', 3);
            $table->foreignId('verified_by')->constrained('landlord_users');
            $table->dateTime('verified_at');
            $table->timestamps();
        });
        Schema::connection('landlord')->create('subscription_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions');
            $table->string('kind', 20)->comment('Values: reduce, plan, cancel');
            $table->string('status', 20)->default('pending')->comment('Values: pending, funded, applied, cancelled');
            $table->foreignId('fulfilled_invoice_id')->nullable()->constrained('invoices');
            $table->unsignedInteger('quantity')->nullable();
            $table->foreignId('plan_price_id')->nullable()->constrained('plan_prices');
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->dateTime('effective_at');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['subscription_id', 'status']);
        });
        Schema::connection('landlord')->create('subscription_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions');
            $table->foreignId('invoice_id')->unique()->constrained('invoices');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('quantity');
            $table->json('agreement');
            $table->timestamps();
            $table->index(['subscription_id', 'starts_at', 'ends_at']);
        });
        Schema::connection('landlord')->create('billing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants');
            $table->string('event_key', 191)->unique();
            $table->string('kind', 60);
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        throw new LogicException('Billing financial history cannot be rolled back automatically. Use an approved database backup and restoration procedure.');
    }
};
