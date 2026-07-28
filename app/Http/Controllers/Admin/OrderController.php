<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Services\Payments\AlternativeBillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->string('q')),
            'source' => trim((string) $request->string('source')),
            'status' => trim((string) $request->string('status')),
            'order_type' => trim((string) $request->string('order_type')),
            'date_from' => trim((string) $request->string('date_from')),
            'date_to' => trim((string) $request->string('date_to')),
        ];

        $ordersQuery = $this->applyFilters($this->ordersBaseQuery(), $filters);

        $summary = (clone $ordersQuery)
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw("SUM(CASE WHEN normalized_status = 'completed' THEN 1 ELSE 0 END) as completed_orders")
            ->selectRaw("SUM(CASE WHEN normalized_status = 'pending' THEN 1 ELSE 0 END) as pending_orders")
            ->selectRaw("SUM(CASE WHEN normalized_status = 'failed' THEN 1 ELSE 0 END) as failed_orders")
            ->selectRaw('COALESCE(SUM(amount), 0) as gross_amount')
            ->first();

        $orders = $ordersQuery
            ->orderByDesc('event_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'summary' => [
                'total_orders' => (int) ($summary->total_orders ?? 0),
                'completed_orders' => (int) ($summary->completed_orders ?? 0),
                'pending_orders' => (int) ($summary->pending_orders ?? 0),
                'failed_orders' => (int) ($summary->failed_orders ?? 0),
                'gross_amount' => (float) ($summary->gross_amount ?? 0),
            ],
        ]);
    }

    public function retryAlternativeBillingReport(
        PaymentOrder $paymentOrder,
        AlternativeBillingService $alternativeBillingService,
    ): RedirectResponse {
        try {
            $queued = $alternativeBillingService->dispatchReportsForOrder($paymentOrder);

            return back()->with([
                'status' => $queued === 1
                    ? 'Google Play external transaction report requeued for this order.'
                    : sprintf('%d Google Play external transaction reports requeued for this order.', $queued),
                'status_type' => 'success',
            ]);
        } catch (ValidationException $exception) {
            return back()->with([
                'status' => collect($exception->errors())->flatten()->first() ?: 'Alternative billing report could not be requeued.',
                'status_type' => 'warning',
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with([
                'status' => 'Alternative billing report requeue failed. Check logs and queue workers, then retry.',
                'status_type' => 'error',
            ]);
        }
    }

    protected function ordersBaseQuery(): Builder
    {
        $websiteOrders = $this->websiteOrdersQuery();
        $androidOrders = $this->androidOrdersQuery();

        return DB::query()->fromSub($websiteOrders->unionAll($androidOrders), 'orders');
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $query
            ->when($filters['q'] !== '', function (Builder $builder) use ($filters) {
                $term = $filters['q'];

                $builder->where(function (Builder $inner) use ($term) {
                    $inner
                        ->where('user_name', 'like', "%{$term}%")
                        ->orWhere('user_email', 'like', "%{$term}%")
                        ->orWhere('product_title', 'like', "%{$term}%")
                        ->orWhere('order_reference', 'like', "%{$term}%")
                        ->orWhere('gateway_reference', 'like', "%{$term}%")
                        ->orWhere('product_id', 'like', "%{$term}%")
                        ->orWhere('purchase_token', 'like', "%{$term}%");

                    if (ctype_digit($term)) {
                        $inner->orWhere('user_id', (int) $term);
                    }
                });
            })
            ->when($filters['source'] !== '', fn (Builder $builder) => $builder->where('source', $filters['source']))
            ->when($filters['status'] !== '', fn (Builder $builder) => $builder->where('normalized_status', $filters['status']))
            ->when($filters['order_type'] !== '', fn (Builder $builder) => $builder->where('order_type', $filters['order_type']))
            ->when($filters['date_from'] !== '', fn (Builder $builder) => $builder->whereDate('event_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $builder) => $builder->whereDate('event_at', '<=', $filters['date_to']));

        return $query;
    }

    protected function websiteOrdersQuery(): Builder
    {
        $hasPaymentTransactions = Schema::hasTable('payment_transactions');
        $hasAlternativeBillingIntents = Schema::hasTable('alternative_billing_intents');
        $hasExternalReports = Schema::hasTable('external_transaction_reports');
        $statusExpression = "
            CASE
                WHEN LOWER(COALESCE(transactions.status, orders.status)) IN ('paid', 'success', 'succeeded', 'completed') THEN 'completed'
                WHEN LOWER(COALESCE(transactions.status, orders.status)) IN ('refunded', 'partially_refunded') THEN 'refunded'
                WHEN LOWER(COALESCE(transactions.status, orders.status)) IN ('failed', 'failure', 'payment_failed', 'cancelled', 'canceled', 'expired') THEN 'failed'
                ELSE 'pending'
            END
        ";
        $googleReportStatusExpression = $hasExternalReports
            ? 'create_reports.status'
            : ($hasAlternativeBillingIntents ? 'alternative_intents.status' : 'NULL');
        $externalTransactionIdExpression = $hasAlternativeBillingIntents
            ? 'alternative_intents.external_transaction_id'
            : 'NULL';
        $googleReportedAtExpression = $hasExternalReports
            ? 'create_reports.reported_at'
            : 'NULL';

        $query = DB::table('payment_orders as orders')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->leftJoin('pricing_plans', 'pricing_plans.id', '=', 'orders.pricing_plan_id')
            ->leftJoin('ai_coin_packs', 'ai_coin_packs.id', '=', 'orders.ai_coin_pack_id')
            ->selectRaw('orders.id as id')
            ->selectRaw('orders.id as payment_order_id')
            ->selectRaw("CASE WHEN orders.checkout_context = 'android_user_choice' THEN 'android' ELSE 'website' END as source")
            ->selectRaw("CASE WHEN orders.checkout_context = 'android_user_choice' THEN 'Cashfree / Android User Choice' ELSE 'Cashfree / Web' END as source_label")
            ->selectRaw("CASE WHEN orders.purchase_type = 'subscription' THEN 'subscription' ELSE 'coins' END as order_type")
            ->selectRaw("'cashfree' as gateway")
            ->selectRaw('orders.user_id as user_id')
            ->selectRaw('users.name as user_name')
            ->selectRaw('users.email as user_email')
            ->selectRaw('COALESCE(pricing_plans.name, ai_coin_packs.name, orders.order_id) as product_title')
            ->selectRaw('COALESCE(pricing_plans.slug, ai_coin_packs.slug, orders.purchase_type) as product_id')
            ->selectRaw('orders.order_id as order_reference')
            ->selectRaw('COALESCE(transactions.payment_id, orders.payment_reference, orders.cf_order_id) as gateway_reference')
            ->selectRaw('NULL as purchase_token')
            ->selectRaw('COALESCE(transactions.status, orders.status) as raw_status')
            ->selectRaw("{$statusExpression} as normalized_status")
            ->selectRaw('COALESCE(orders.paid_amount, transactions.amount, orders.amount, 0) as amount')
            ->selectRaw("COALESCE(transactions.currency, orders.currency, 'INR') as currency")
            ->selectRaw('COALESCE(transactions.paid_at, orders.paid_at, orders.updated_at, orders.created_at) as event_at')
            ->selectRaw('orders.created_at as created_at')
            ->selectRaw('orders.updated_at as updated_at')
            ->selectRaw('NULL as acknowledged_at')
            ->selectRaw('NULL as consumed_at')
            ->selectRaw('NULL as expires_at')
            ->selectRaw('NULL as coins_added')
            ->selectRaw("
                CASE
                    WHEN orders.checkout_context = 'android_user_choice' THEN 'Google report: ' || COALESCE({$googleReportStatusExpression}, 'pending')
                    ELSE orders.payment_message
                END as status_note
            ")
            ->selectRaw("{$externalTransactionIdExpression} as external_transaction_id")
            ->selectRaw("{$googleReportStatusExpression} as google_report_status")
            ->selectRaw("{$googleReportedAtExpression} as google_reported_at")
            ->selectRaw($hasAlternativeBillingIntents ? 'alternative_intents.public_id as alternative_billing_public_id' : 'NULL as alternative_billing_public_id')
            ->selectRaw($hasAlternativeBillingIntents ? 'alternative_intents.authorized_at as google_report_authorized_at' : 'NULL as google_report_authorized_at')
            ->selectRaw($hasExternalReports ? 'create_reports.last_attempt_at as google_report_last_attempt_at' : 'NULL as google_report_last_attempt_at')
            ->selectRaw($hasExternalReports ? 'create_reports.next_retry_at as google_report_next_retry_at' : 'NULL as google_report_next_retry_at')
            ->selectRaw($hasExternalReports ? 'refund_reports.status as refund_report_status' : 'NULL as refund_report_status')
            ->selectRaw($hasExternalReports ? 'refund_reports.reported_at as refund_reported_at' : 'NULL as refund_reported_at')
            ->selectRaw($hasExternalReports ? 'refund_reports.last_attempt_at as refund_report_last_attempt_at' : 'NULL as refund_report_last_attempt_at')
            ->selectRaw($hasExternalReports ? 'refund_reports.next_retry_at as refund_report_next_retry_at' : 'NULL as refund_report_next_retry_at');

        if ($hasPaymentTransactions) {
            $query->leftJoin('payment_transactions as transactions', 'transactions.payment_order_id', '=', 'orders.id');
        } else {
            $query->selectRaw('NULL as transaction_join_guard');
        }

        if ($hasAlternativeBillingIntents) {
            $query->leftJoin('alternative_billing_intents as alternative_intents', 'alternative_intents.id', '=', 'orders.alternative_billing_intent_id');
        }

        if ($hasExternalReports) {
            $createReports = DB::table('external_transaction_reports')
                ->selectRaw('MAX(id) as id, payment_order_id')
                ->where('type', 'create')
                ->groupBy('payment_order_id');

            $refundReports = DB::table('external_transaction_reports')
                ->selectRaw('MAX(id) as id, payment_order_id')
                ->whereIn('type', ['full_refund', 'partial_refund'])
                ->groupBy('payment_order_id');

            $query
                ->leftJoinSub($createReports, 'latest_create_reports', function ($join) {
                    $join->on('latest_create_reports.payment_order_id', '=', 'orders.id');
                })
                ->leftJoin('external_transaction_reports as create_reports', 'create_reports.id', '=', 'latest_create_reports.id')
                ->leftJoinSub($refundReports, 'latest_refund_reports', function ($join) {
                    $join->on('latest_refund_reports.payment_order_id', '=', 'orders.id');
                })
                ->leftJoin('external_transaction_reports as refund_reports', 'refund_reports.id', '=', 'latest_refund_reports.id');
        }

        return $query;
    }

    protected function androidOrdersQuery(): Builder
    {
        if (! Schema::hasTable('purchase_transactions')) {
            return $this->emptyOrdersQuery('android');
        }

        $hasAiCoinTransactions = Schema::hasTable('ai_coin_transactions');
        $hasPlayPurchases = Schema::hasTable('play_purchases');

        $statusExpression = "
            CASE
                WHEN LOWER(purchases.status) IN ('active', 'granted', 'verified', 'in_grace_period', 'cancelled_pending_expiry') THEN 'completed'
                WHEN LOWER(purchases.status) IN ('pending', 'created') THEN 'pending'
                ELSE 'failed'
            END
        ";

        $productTitleExpression = "
            CASE
                WHEN purchases.product_id IN ('premium_monthly_129', 'premium_monthly') THEN COALESCE(pricing_plans.name, 'VertexExam Premium Monthly')
                WHEN purchases.product_id IN ('ai_coins_30_29', 'ai_coin_30') THEN COALESCE(ai_coin_packs.name, '30 AI Coins')
                WHEN purchases.product_id IN ('ai_coins_100_79', 'ai_coin_100') THEN COALESCE(ai_coin_packs.name, '100 AI Coins')
                ELSE COALESCE(pricing_plans.name, purchases.product_id)
            END
        ";

        $amountExpression = $hasPlayPurchases
            ? 'COALESCE(play_purchases.amount, ai_coin_packs.price, pricing_plans.discount_price, pricing_plans.price, 0)'
            : 'COALESCE(ai_coin_packs.price, pricing_plans.discount_price, pricing_plans.price, 0)';

        $eventAtExpression = $hasAiCoinTransactions
            ? 'COALESCE(purchases.purchased_at, ai_coin_transactions.granted_at, purchases.last_verified_at, purchases.updated_at, purchases.created_at)'
            : 'COALESCE(purchases.purchased_at, purchases.last_verified_at, purchases.updated_at, purchases.created_at)';

        $acknowledgedAtExpression = $hasPlayPurchases ? 'play_purchases.acknowledged_at' : 'NULL';
        $consumedAtExpression = $hasPlayPurchases ? 'play_purchases.consumed_at' : 'NULL';
        $coinsAddedExpression = $hasPlayPurchases ? 'play_purchases.coins_added' : 'NULL';
        $consumedStateExpression = $hasPlayPurchases ? 'play_purchases.consumed_at IS NOT NULL' : 'purchases.consumed_state = 1';

        $query = DB::table('purchase_transactions as purchases')
            ->leftJoin('users', 'users.id', '=', 'purchases.user_id')
            ->leftJoin('pricing_plans', 'pricing_plans.id', '=', 'purchases.pricing_plan_id')
            ->selectRaw('purchases.id as id')
            ->selectRaw('NULL as payment_order_id')
            ->selectRaw("'android' as source")
            ->selectRaw("'Google Play / Android' as source_label")
            ->selectRaw("CASE WHEN purchases.purchase_type = 'subscription' THEN 'subscription' ELSE 'coins' END as order_type")
            ->selectRaw("'google_play' as gateway")
            ->selectRaw('purchases.user_id as user_id')
            ->selectRaw('users.name as user_name')
            ->selectRaw('users.email as user_email')
            ->selectRaw("{$productTitleExpression} as product_title")
            ->selectRaw('purchases.product_id as product_id')
            ->selectRaw('purchases.order_id as order_reference')
            ->selectRaw('purchases.purchase_token as gateway_reference')
            ->selectRaw('purchases.purchase_token as purchase_token')
            ->selectRaw('purchases.status as raw_status')
            ->selectRaw("{$statusExpression} as normalized_status")
            ->selectRaw("{$amountExpression} as amount")
            ->selectRaw("'INR' as currency")
            ->selectRaw("{$eventAtExpression} as event_at")
            ->selectRaw('purchases.created_at as created_at')
            ->selectRaw('purchases.updated_at as updated_at')
            ->selectRaw("{$acknowledgedAtExpression} as acknowledged_at")
            ->selectRaw("{$consumedAtExpression} as consumed_at")
            ->selectRaw('purchases.expiry_at as expires_at')
            ->selectRaw("{$coinsAddedExpression} as coins_added")
            ->selectRaw("
                CASE
                    WHEN purchases.purchase_type = 'subscription' THEN
                        CASE WHEN purchases.auto_renewing = 1 THEN 'Auto renew on' ELSE 'Auto renew off' END
                    ELSE
                        CASE
                            WHEN {$consumedStateExpression} THEN 'Coins granted and consumed'
                            WHEN purchases.status = 'pending' THEN 'Waiting for Play confirmation'
                            ELSE 'Awaiting client finalize'
                        END
                END as status_note
            ")
            ->selectRaw('NULL as external_transaction_id')
            ->selectRaw('NULL as google_report_status')
            ->selectRaw('NULL as google_reported_at')
            ->selectRaw('NULL as alternative_billing_public_id')
            ->selectRaw('NULL as google_report_authorized_at')
            ->selectRaw('NULL as google_report_last_attempt_at')
            ->selectRaw('NULL as google_report_next_retry_at')
            ->selectRaw('NULL as refund_report_status')
            ->selectRaw('NULL as refund_reported_at')
            ->selectRaw('NULL as refund_report_last_attempt_at')
            ->selectRaw('NULL as refund_report_next_retry_at');

        if ($hasAiCoinTransactions) {
            $query->leftJoin('ai_coin_transactions', 'ai_coin_transactions.purchase_transaction_id', '=', 'purchases.id');
            $query->leftJoin('ai_coin_packs', 'ai_coin_packs.id', '=', 'ai_coin_transactions.ai_coin_pack_id');
        } else {
            $query->leftJoin('ai_coin_packs', function ($join) {
                $join->whereRaw('1 = 0');
            });
        }

        if ($hasPlayPurchases) {
            $query->leftJoin('play_purchases', 'play_purchases.purchase_token', '=', 'purchases.purchase_token');
        }

        return $query;
    }

    protected function emptyOrdersQuery(string $source): Builder
    {
        return DB::table('users')
            ->whereRaw('1 = 0')
            ->selectRaw('0 as id')
            ->selectRaw('NULL as payment_order_id')
            ->selectRaw("'{$source}' as source")
            ->selectRaw("'' as source_label")
            ->selectRaw("'' as order_type")
            ->selectRaw("'' as gateway")
            ->selectRaw('0 as user_id')
            ->selectRaw("'' as user_name")
            ->selectRaw("'' as user_email")
            ->selectRaw("'' as product_title")
            ->selectRaw("'' as product_id")
            ->selectRaw("'' as order_reference")
            ->selectRaw("'' as gateway_reference")
            ->selectRaw("'' as purchase_token")
            ->selectRaw("'' as raw_status")
            ->selectRaw("'' as normalized_status")
            ->selectRaw('0 as amount')
            ->selectRaw("'INR' as currency")
            ->selectRaw('NULL as event_at')
            ->selectRaw('NULL as created_at')
            ->selectRaw('NULL as updated_at')
            ->selectRaw('NULL as acknowledged_at')
            ->selectRaw('NULL as consumed_at')
            ->selectRaw('NULL as expires_at')
            ->selectRaw('NULL as coins_added')
            ->selectRaw("'' as status_note")
            ->selectRaw('NULL as external_transaction_id')
            ->selectRaw('NULL as google_report_status')
            ->selectRaw('NULL as google_reported_at')
            ->selectRaw('NULL as alternative_billing_public_id')
            ->selectRaw('NULL as google_report_authorized_at')
            ->selectRaw('NULL as google_report_last_attempt_at')
            ->selectRaw('NULL as google_report_next_retry_at')
            ->selectRaw('NULL as refund_report_status')
            ->selectRaw('NULL as refund_reported_at')
            ->selectRaw('NULL as refund_report_last_attempt_at')
            ->selectRaw('NULL as refund_report_next_retry_at');
    }
}
