<?php

namespace App\Services\Gsm;

use Illuminate\Support\Facades\DB;

final class GsmReceiptNumber
{
    public function ensure(string $contributionId): string
    {
        return DB::transaction(function () use ($contributionId): string {
            $contribution = DB::table('gsm_contributions')->where('id', $contributionId)->lockForUpdate()->first();
            if (!$contribution || $contribution->status !== 'paid') {
                throw new \DomainException('PAID_GSM_CONTRIBUTION_REQUIRED');
            }
            if ($contribution->receipt_number) {
                return (string) $contribution->receipt_number;
            }

            $series = strtoupper(trim((string) config('vertexexam.gsm_receipt.series', 'GSM-2027')));
            if (!preg_match('/^GSM-[0-9]{4}$/', $series)) {
                throw new \LogicException('GSM receipt series must use the format GSM-YYYY.');
            }

            DB::table('gsm_receipt_counters')->insertOrIgnore([
                'series' => $series,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $counter = DB::table('gsm_receipt_counters')->where('series', $series)->lockForUpdate()->first();
            $sequence = (int) $counter->last_number + 1;
            $number = $series.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);

            DB::table('gsm_receipt_counters')->where('series', $series)->update([
                'last_number' => $sequence,
                'updated_at' => now(),
            ]);
            DB::table('gsm_contributions')->where('id', $contributionId)->update([
                'receipt_number' => $number,
                'updated_at' => now(),
            ]);

            return $number;
        }, 3);
    }

    /** Amount is GST-inclusive. Values are returned in paise. */
    public function inclusiveGstBreakdown(int $totalPaise): array
    {
        if ($totalPaise < 1) {
            throw new \InvalidArgumentException('Receipt total must be positive.');
        }
        $servicePaise = (int) round($totalPaise / 1.18, 0, PHP_ROUND_HALF_UP);
        $cgstPaise = (int) round($servicePaise * 0.09, 0, PHP_ROUND_HALF_UP);
        $sgstPaise = (int) round($servicePaise * 0.09, 0, PHP_ROUND_HALF_UP);

        return [
            'service_paise' => $servicePaise,
            'cgst_paise' => $cgstPaise,
            'sgst_paise' => $sgstPaise,
            'round_off_paise' => $totalPaise - $servicePaise - $cgstPaise - $sgstPaise,
            'total_paise' => $totalPaise,
        ];
    }
}
