<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->string('plan_type', 80)->nullable()->after('product_id');
            $table->string('purchase_token_hash', 64)->nullable()->after('purchase_token');
            $table->string('linked_purchase_token_hash', 64)->nullable()->after('purchase_token_hash');
            $table->string('subscription_state', 120)->nullable()->after('purchase_state');
            $table->string('acknowledgement_status', 120)->nullable()->after('acknowledgement_state');
            $table->boolean('is_test_purchase')->default(false)->after('auto_renewing');
        });

        Schema::table('play_purchases', function (Blueprint $table) {
            $table->string('purchase_token_hash', 64)->nullable()->after('purchase_token');
        });

        DB::table('purchase_transactions')
            ->select(['id', 'product_id', 'purchase_token', 'acknowledgement_state', 'purchase_state', 'meta'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $meta = $this->decodeJsonColumn($row->meta);
                    $linkedToken = trim((string) ($meta['linked_purchase_token'] ?? ''));

                    DB::table('purchase_transactions')
                        ->where('id', $row->id)
                        ->update([
                            'plan_type' => $this->inferPlanType((string) $row->product_id, $meta),
                            'purchase_token_hash' => hash('sha256', (string) $row->purchase_token),
                            'linked_purchase_token_hash' => $linkedToken !== '' ? hash('sha256', $linkedToken) : ($meta['linked_purchase_token_hash'] ?? null),
                            'subscription_state' => $meta['subscription_state'] ?? null,
                            'acknowledgement_status' => $meta['acknowledgement_state'] ?? ((bool) $row->acknowledgement_state ? 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED' : 'ACKNOWLEDGEMENT_STATE_PENDING'),
                            'is_test_purchase' => (bool) ($meta['is_test_purchase'] ?? false),
                        ]);
                }
            });

        DB::table('play_purchases')
            ->select(['id', 'purchase_token'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('play_purchases')
                        ->where('id', $row->id)
                        ->update([
                            'purchase_token_hash' => hash('sha256', (string) $row->purchase_token),
                        ]);
                }
            });

        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->unique('purchase_token_hash', 'purchase_transactions_purchase_token_hash_unique');
            $table->index(['plan_type', 'subscription_state'], 'purchase_transactions_plan_type_subscription_state_index');
        });

        Schema::table('play_purchases', function (Blueprint $table) {
            $table->unique('purchase_token_hash', 'play_purchases_purchase_token_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('play_purchases', function (Blueprint $table) {
            $table->dropUnique('play_purchases_purchase_token_hash_unique');
            $table->dropColumn('purchase_token_hash');
        });

        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->dropUnique('purchase_transactions_purchase_token_hash_unique');
            $table->dropIndex('purchase_transactions_plan_type_subscription_state_index');
            $table->dropColumn([
                'plan_type',
                'purchase_token_hash',
                'linked_purchase_token_hash',
                'subscription_state',
                'acknowledgement_status',
                'is_test_purchase',
            ]);
        });
    }

    protected function decodeJsonColumn(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function inferPlanType(string $productId, array $meta): ?string
    {
        $mapped = trim((string) ($meta['internal_plan'] ?? ''));
        if ($mapped !== '') {
            return $mapped;
        }

        return match ($productId) {
            'premium_half_yearly', 'premium_half_yearly_899' => 'half_yearly',
            'premium_yearly', 'premium_yearly_1499' => 'yearly',
            'premium_monthly_129', 'premium_monthly' => 'monthly',
            default => null,
        };
    }
};
