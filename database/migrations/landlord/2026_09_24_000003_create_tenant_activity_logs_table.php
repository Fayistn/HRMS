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
        Schema::connection('landlord')->create('tenant_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('actor_landlord_user_id')->nullable()->constrained('landlord_users')->nullOnDelete();
            $table->string('event_type', 80)->index();
            $table->string('event_key', 191)->nullable()->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
            $table->index(['tenant_id', 'occurred_at']);
        });

        $now = now();

        DB::connection('landlord')->table('tenants')->orderBy('id')->chunkById(100, function ($tenants) use ($now): void {
            foreach ($tenants as $tenant) {
                DB::connection('landlord')->table('tenant_activity_logs')->insertOrIgnore([
                    'tenant_id' => $tenant->id,
                    'actor_landlord_user_id' => null,
                    'event_type' => 'company_created',
                    'event_key' => "company_created:{$tenant->id}",
                    'title' => 'Company created',
                    'description' => 'Historical company creation date reconstructed when lifecycle logging was enabled.',
                    'metadata' => json_encode(['backfilled' => true], JSON_THROW_ON_ERROR),
                    'occurred_at' => $tenant->created_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        DB::connection('landlord')->table('subscriptions')
            ->whereNotNull('starts_at')
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use ($now): void {
                foreach ($subscriptions as $subscription) {
                    $isTrial = $subscription->status === 'trialing';

                    if (! $isTrial && ! in_array($subscription->status, ['active', 'past_due'], true)) {
                        continue;
                    }

                    $eventType = $isTrial ? 'trial_started' : 'subscription_period_started';
                    $title = $isTrial ? 'Trial started' : 'Subscription period started';
                    $timestampKey = preg_replace('/[^0-9]/', '', (string) $subscription->starts_at);

                    DB::connection('landlord')->table('tenant_activity_logs')->insertOrIgnore([
                        'tenant_id' => $subscription->tenant_id,
                        'actor_landlord_user_id' => null,
                        'event_type' => $eventType,
                        'event_key' => "{$eventType}:{$subscription->id}:{$timestampKey}",
                        'title' => $title,
                        'description' => 'Historical access start date reconstructed when lifecycle logging was enabled.',
                        'metadata' => json_encode([
                            'backfilled' => true,
                            'subscription_id' => $subscription->id,
                        ], JSON_THROW_ON_ERROR),
                        'occurred_at' => $subscription->starts_at,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::connection('landlord')->dropIfExists('tenant_activity_logs');
    }
};
