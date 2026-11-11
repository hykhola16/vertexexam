<?php

namespace Tests\Unit;

use App\Services\Gsm\GsmReceiptNumber;
use PHPUnit\Framework\TestCase;

final class GsmReceiptNumberTest extends TestCase
{
    public function test_inclusive_gst_breakdown_matches_a_1500_rupee_total(): void
    {
        $amounts=(new GsmReceiptNumber())->inclusiveGstBreakdown(150000);

        $this->assertSame(127119,$amounts['service_paise']);
        $this->assertSame(11441,$amounts['cgst_paise']);
        $this->assertSame(11441,$amounts['sgst_paise']);
        $this->assertSame(-1,$amounts['round_off_paise']);
        $this->assertSame(150000,array_sum([
            $amounts['service_paise'],$amounts['cgst_paise'],$amounts['sgst_paise'],$amounts['round_off_paise'],
        ]));
    }

    public function test_breakdown_always_reconciles_to_the_chosen_total(): void
    {
        $service=new GsmReceiptNumber();
        foreach([160000,200000,250000,999900] as $total){
            $amounts=$service->inclusiveGstBreakdown($total);
            $this->assertSame($total,$amounts['service_paise']+$amounts['cgst_paise']+$amounts['sgst_paise']+$amounts['round_off_paise']);
        }
    }
}
