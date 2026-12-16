<?php

namespace Tests\Unit;

use App\Services\SmartScan\ReceiptValues;
use PHPUnit\Framework\TestCase;

class ReceiptValuesTest extends TestCase
{
    public function test_a_time_before_or_after_the_date_is_ignored(): void
    {
        $this->assertSame('2026-11-27', ReceiptValues::isoDate('8:20PM Friday, 27 Nov 2026'));
        $this->assertSame('2026-12-12', ReceiptValues::isoDate('12/12/2026 07:47:23 PM'));
        $this->assertSame('2026-12-04', ReceiptValues::isoDate('10:33 am 04/12/2026'));
    }

    public function test_a_duitnow_status_code_u000_counts_as_successful_and_other_codes_are_unsure(): void
    {
        $this->assertTrue(ReceiptValues::successful('DuitNow Status Code U000'));
        $this->assertTrue(ReceiptValues::successful('Money Sent'));
        $this->assertTrue(ReceiptValues::successful('Wang Dihantar'));
        $this->assertTrue(ReceiptValues::successful('已扣款'));
        $this->assertTrue(ReceiptValues::successful('Debited'));
        $this->assertTrue(ReceiptValues::successful('Telah Didebit'));
        $this->assertTrue(ReceiptValues::successful('已付'));
        $this->assertTrue(ReceiptValues::successful('已付款'));
        $this->assertFalse(ReceiptValues::successful('Activity Denied'));
        $this->assertFalse(ReceiptValues::successful('Not debited'));
        $this->assertFalse(ReceiptValues::successful('Not sent'));
        $this->assertFalse(ReceiptValues::successful('Payment pending'));
        $this->assertNull(ReceiptValues::successful('DuitNow Status Code U149'));
        $this->assertNull(ReceiptValues::successful(''));
    }

    public function test_amounts_as_printed_become_sen(): void
    {
        $this->assertSame(125000, ReceiptValues::sen('RM 1,250.00'));
        $this->assertSame(70, ReceiptValues::sen('-RM0.70'));
        $this->assertSame(10000, ReceiptValues::sen('+RM100.00'));
        $this->assertSame(29900, ReceiptValues::sen('MYR 299'));
        $this->assertSame(1050, ReceiptValues::sen('10.5'));
        $this->assertNull(ReceiptValues::sen('RM 1[?]0.00'));
        $this->assertNull(ReceiptValues::sen('RM 10.00 RM 20.00'));
        $this->assertNull(ReceiptValues::sen(''));
    }

    public function test_dates_are_read_day_first(): void
    {
        $this->assertSame('2026-12-14', ReceiptValues::isoDate('14/12/2026 18:51:35'));
        $this->assertSame('2026-03-12', ReceiptValues::isoDate('12 Mac 2026'));
        $this->assertSame('2025-12-15', ReceiptValues::isoDate('15 Dec 2025, 10:32 AM'));
        $this->assertSame('2026-12-14', ReceiptValues::isoDate('2026-12-14 17:45'));
        $this->assertSame('2024-05-06', ReceiptValues::isoDate('2024年5月6日'));
        $this->assertSame('2025-06-16', ReceiptValues::isoDate('06/16/2025'));
        $this->assertNull(ReceiptValues::isoDate('31/02/2026'));
        $this->assertNull(ReceiptValues::isoDate(''));
    }

    public function test_status_words_in_three_languages(): void
    {
        foreach (['Successful', 'Pemindahan Berjaya', '成功', 'Completed'] as $word) {
            $this->assertTrue(ReceiptValues::successful($word), $word);
        }
        foreach (['Unsuccessful', 'Pending', 'Dalam Proses', 'Tidak Berjaya', '转账失败', 'Rejected'] as $word) {
            $this->assertFalse(ReceiptValues::successful($word), $word);
        }
        $this->assertNull(ReceiptValues::successful(''));
        $this->assertNull(ReceiptValues::successful('Received'));
    }

    public function test_references_compare_without_spaces_or_case(): void
    {
        $this->assertSame('20261212PBBEMYKL010ORM19443926', ReceiptValues::plainReference('20261212PBBEMYKL010ORM1 9443926'));
        $this->assertSame('BE05828FD483', ReceiptValues::plainReference('be05828f-d483'));
        $this->assertNull(ReceiptValues::plainReference('2026[?]12'));
        $this->assertNull(ReceiptValues::plainReference(''));
    }
}
