<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alternative_billing_intents')) {
            Schema::create('alternative_billing_intents', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
                $table->string('package_name', 190);
                $table->string('product_id', 190);
                $table->string('base_plan_id', 190)->nullable();
                $table->string('offer_id', 190)->nullable();
                $table->string('purchase_type', 40)->default('subscription');
                $table->text('external_transaction_token');
                $table->string('external_transaction_token_hash', 64);
                $table->unique('external_transaction_token_hash', 'alt_bill_intents_token_hash_unique');
                $table->string('external_transaction_id', 63);
                $table->unique('external_transaction_id', 'alt_bill_intents_ext_tx_id_unique');
                $table->string('program', 60)->default('USER_CHOICE_BILLING');
                $table->string('country_code', 8)->default('IN');
                $table->string('currency', 8)->default('INR');
                $table->decimal('expected_amount', 10, 2);
                $table->decimal('expected_pre_tax_amount', 10, 2);
                $table->decimal('expected_tax_amount', 10, 2);
                $table->decimal('tax_rate', 8, 5)->nullable();
                $table->string('subscription_type', 30)->nullable();
                $table->string('status', 40)->default('initiated')->index();
                $table->timestamp('token_expires_at')->nullable();
                $table->timestamp('order_expires_at')->nullable();
                $table->timestamp('authorized_at')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->timestamp('refund_reported_at')->nullable();
                $table->timestamp('last_report_attempt_at')->nullable();
                $table->timestamp('next_retry_at')->nullable();
                $table->string('last_error_code', 120)->nullable();
                $table->text('last_error_message')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status', 'next_retry_at'], 'alt_bill_intents_user_status_retry_idx');
                $table->index(['payment_order_id', 'status'], 'alt_bill_intents_order_status_idx');
            });
        } else {
            Schema::table('alternative_billing_intents', function (Blueprint $table): void {
                if (! $this->indexExists('alternative_billing_intents', 'alt_bill_intents_token_hash_unique')) {
                    $table->unique('external_transaction_token_hash', 'alt_bill_intents_token_hash_unique');
                }

                if (! $this->indexExists('alternative_billing_intents', 'alt_bill_intents_ext_tx_id_unique')) {
                    $table->unique('external_transaction_id', 'alt_bill_intents_ext_tx_id_unique');
                }
            });
        }

        Schema::table('payment_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('payment_orders', 'public_id')) {
                $table->string('public_id', 40)->nullable()->after('id');
            }

            if (! Schema::hasColumn('payment_orders', 'alternative_billing_intent_id')) {
                $table->foreignId('alternative_billing_intent_id')->nullable()->after('ai_coin_pack_id');
            }
        });

        DB::table('payment_orders')
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('payment_orders')
                        ->where('id', $row->id)
                        ->whereNull('public_id')
                        ->update([
                            'public_id' => 'PAY-'.strtoupper(Str::random(10)),
                        ]);
                }
            });

        Schema::table('payment_orders', function (Blueprint $table): void {
            if (! $this->indexExists('payment_orders', 'payment_orders_public_id_unique')) {
                $table->unique('public_id', 'payment_orders_public_id_unique');
            }

            if (! $this->foreignKeyExists('payment_orders', 'payment_orders_alt_bill_intent_fk')) {
                $table->foreign('alternative_billing_intent_id', 'payment_orders_alt_bill_intent_fk')
                    ->references('id')
                    ->on('alternative_billing_intents')
                    ->nullOnDelete();
            }
        });

        if (! Schema::hasTable('cashfree_payment_attempts')) {
            Schema::create('cashfree_payment_attempts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('payment_order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('alternative_billing_intent_id')->nullable();
                $table->foreign('alternative_billing_intent_id', 'cf_attempts_alt_bill_intent_fk')
                    ->references('id')
                    ->on('alternative_billing_intents')
                    ->nullOnDelete();
                $table->string('order_id', 255)->index();
                $table->string('cf_payment_id', 190)->unique();
                $table->string('payment_status', 40)->index();
                $table->decimal('payment_amount', 10, 2)->nullable();
                $table->string('payment_currency', 8)->default('INR');
                $table->string('payment_message', 255)->nullable();
                $table->boolean('is_captured')->default(false);
                $table->string('payload_hash', 64)->nullable();
                $table->json('payload')->nullable();
                $table->timestamp('payment_time')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();

                $table->index(['payment_order_id', 'payment_status'], 'cashfree_attempts_order_status_idx');
                $table->index(['alternative_billing_intent_id', 'payment_status'], 'cashfree_attempts_intent_status_idx');
            });
        } else {
            Schema::table('cashfree_payment_attempts', function (Blueprint $table): void {
                if (! $this->foreignKeyExists('cashfree_payment_attempts', 'cf_attempts_alt_bill_intent_fk')) {
                    $table->foreign('alternative_billing_intent_id', 'cf_attempts_alt_bill_intent_fk')
                        ->references('id')
                        ->on('alternative_billing_intents')
                        ->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('external_transaction_reports')) {
            Schema::create('external_transaction_reports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('alternative_billing_intent_id')->nullable();
                $table->foreign('alternative_billing_intent_id', 'ext_tx_reports_alt_bill_intent_fk')
                    ->references('id')
                    ->on('alternative_billing_intents')
                    ->nullOnDelete();
                $table->foreignId('payment_order_id')->nullable();
                $table->foreign('payment_order_id', 'ext_tx_reports_payment_order_fk')
                    ->references('id')
                    ->on('payment_orders')
                    ->nullOnDelete();
                $table->foreignId('cashfree_payment_attempt_id')->nullable();
                $table->foreign('cashfree_payment_attempt_id', 'ext_tx_reports_cashfree_attempt_fk')
                    ->references('id')
                    ->on('cashfree_payment_attempts')
                    ->nullOnDelete();
                $table->string('type', 30)->index();
                $table->string('status', 30)->default('pending')->index();
                $table->string('idempotency_key', 120)->unique();
                $table->string('external_transaction_id', 63)->index();
                $table->string('cashfree_refund_id', 190)->nullable()->index();
                $table->string('cashfree_refund_reference', 190)->nullable();
                $table->decimal('refund_amount', 10, 2)->nullable();
                $table->string('refund_currency', 8)->nullable();
                $table->timestamp('refund_time')->nullable();
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->unsignedInteger('attempt_count')->default(0);
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_code', 120)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('last_attempt_at')->nullable();
                $table->timestamp('next_retry_at')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'next_retry_at'], 'ext_tx_reports_status_retry_idx');
                $table->index(['alternative_billing_intent_id', 'type'], 'ext_tx_reports_intent_type_idx');
            });
        } else {
            Schema::table('external_transaction_reports', function (Blueprint $table): void {
                if (! $this->foreignKeyExists('external_transaction_reports', 'ext_tx_reports_alt_bill_intent_fk')) {
                    $table->foreign('alternative_billing_intent_id', 'ext_tx_reports_alt_bill_intent_fk')
                        ->references('id')
                        ->on('alternative_billing_intents')
                        ->nullOnDelete();
                }

                if (! $this->foreignKeyExists('external_transaction_reports', 'ext_tx_reports_payment_order_fk')) {
                    $table->foreign('payment_order_id', 'ext_tx_reports_payment_order_fk')
                        ->references('id')
                        ->on('payment_orders')
                        ->nullOnDelete();
                }

                if (! $this->foreignKeyExists('external_transaction_reports', 'ext_tx_reports_cashfree_attempt_fk')) {
                    $table->foreign('cashfree_payment_attempt_id', 'ext_tx_reports_cashfree_attempt_fk')
                        ->references('id')
                        ->on('cashfree_payment_attempts')
                        ->nullOnDelete();
                }

                if (! $this->indexExists('external_transaction_reports', 'external_transaction_reports_idempotency_key_unique')) {
                    $table->unique('idempotency_key', 'external_transaction_reports_idempotency_key_unique');
                }

                if (! $this->indexExists('external_transaction_reports', 'external_transaction_reports_type_index')) {
                    $table->index('type', 'external_transaction_reports_type_index');
                }

                if (! $this->indexExists('external_transaction_reports', 'external_transaction_reports_status_index')) {
                    $table->index('status', 'external_transaction_reports_status_index');
                }

                if (! $this->indexExists('external_transaction_reports', 'external_transaction_reports_external_transaction_id_index')) {
                    $table->index('external_transaction_id', 'external_transaction_reports_external_transaction_id_index');
                }

                if (! $this->indexExists('external_transaction_reports', 'external_transaction_reports_cashfree_refund_id_index')) {
                    $table->index('cashfree_refund_id', 'external_transaction_reports_cashfree_refund_id_index');
                }

                if (! $this->indexExists('external_transaction_reports', 'ext_tx_reports_status_retry_idx')) {
                    $table->index(['status', 'next_retry_at'], 'ext_tx_reports_status_retry_idx');
                }

                if (! $this->indexExists('external_transaction_reports', 'ext_tx_reports_intent_type_idx')) {
                    $table->index(['alternative_billing_intent_id', 'type'], 'ext_tx_reports_intent_type_idx');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_transaction_reports');
        Schema::dropIfExists('cashfree_payment_attempts');

        if (Schema::hasTable('payment_orders')) {
            Schema::table('payment_orders', function (Blueprint $table): void {
                if ($this->foreignKeyExists('payment_orders', 'payment_orders_alt_bill_intent_fk')) {
                    $table->dropForeign('payment_orders_alt_bill_intent_fk');
                }

                if (Schema::hasColumn('payment_orders', 'alternative_billing_intent_id')) {
                    $table->dropColumn('alternative_billing_intent_id');
                }

                if ($this->indexExists('payment_orders', 'payment_orders_public_id_unique')) {
                    $table->dropUnique('payment_orders_public_id_unique');
                }

                if (Schema::hasColumn('payment_orders', 'public_id')) {
                    $table->dropColumn('public_id');
                }
            });
        }

        Schema::dropIfExists('alternative_billing_intents');
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();
        $safeTable = $this->quoteIdentifier($table);

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('{$safeTable}')");

            foreach ($indexes as $index) {
                if (($index->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        if ($driver === 'pgsql') {
            return DB::table('pg_indexes')
                ->where('schemaname', DB::raw('current_schema()'))
                ->where('tablename', $table)
                ->where('indexname', $indexName)
                ->exists();
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }

    private function foreignKeyExists(string $table, string $constraintName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return false;
        }

        return DB::table('information_schema.table_constraints')
            ->where(
                'table_schema',
                $driver === 'pgsql' ? DB::raw('current_schema()') : DB::getDatabaseName()
            )
            ->where('table_name', $table)
            ->where('constraint_name', $constraintName)
            ->where('constraint_type', 'FOREIGN KEY')
            ->exists();
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new InvalidArgumentException(sprintf('Unsafe identifier [%s] passed to migration metadata lookup.', $identifier));
        }

        return $identifier;
    }
};
