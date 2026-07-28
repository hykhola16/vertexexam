<?php

namespace App\Services\Payments;

use RuntimeException;

class AlternativeBillingTaxService
{
    public function breakdown(float $amount, ?float $taxRate = null, string $currency = 'INR'): array
    {
        $totalAmount = round(max(0, $amount), 2);
        $resolvedTaxRate = $this->resolveTaxRate($taxRate);

        if ($resolvedTaxRate === null) {
            throw new RuntimeException('Alternative billing tax rate is not configured.');
        }

        $pricesIncludeTax = (bool) config('alternative_billing.tax.prices_include_tax', true);

        if ($pricesIncludeTax) {
            $preTaxAmount = round($totalAmount / (1 + $resolvedTaxRate), 2);
            $taxAmount = round($totalAmount - $preTaxAmount, 2);
        } else {
            $preTaxAmount = $totalAmount;
            $taxAmount = round($preTaxAmount * $resolvedTaxRate, 2);
            $totalAmount = round($preTaxAmount + $taxAmount, 2);
        }

        return [
            'currency' => strtoupper(trim($currency)) ?: 'INR',
            'amount' => $totalAmount,
            'pre_tax_amount' => $preTaxAmount,
            'tax_amount' => $taxAmount,
            'tax_rate' => $resolvedTaxRate,
            'prices_include_tax' => $pricesIncludeTax,
        ];
    }

    public function toPriceMicros(float $amount): string
    {
        return (string) max(0, (int) round(round($amount, 2) * 1_000_000));
    }

    protected function resolveTaxRate(?float $taxRate): ?float
    {
        $raw = $taxRate ?? config('alternative_billing.tax.default_rate');

        if ($raw === null || $raw === '') {
            return null;
        }

        $resolved = (float) $raw;

        if ($resolved > 1) {
            $resolved = $resolved / 100;
        }

        return $resolved > 0 ? round($resolved, 5) : null;
    }
}
