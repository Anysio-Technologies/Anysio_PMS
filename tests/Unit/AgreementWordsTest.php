<?php

namespace Tests\Unit;

use App\Support\AgreementWords;
use PHPUnit\Framework\TestCase;

class AgreementWordsTest extends TestCase
{
    public function test_money_in_words(): void
    {
        $this->assertSame('Ringgit Malaysia Eight Hundred Only', AgreementWords::ringgit(80000));
        $this->assertSame('Ringgit Malaysia Two Thousand Eight Hundred Only', AgreementWords::ringgit(280000));
        $this->assertSame('Ringgit Malaysia Twelve Thousand Three Hundred Forty-Five And Sen Fifty Only', AgreementWords::ringgit(1234550));
        $this->assertSame('Ringgit Malaysia Zero Only', AgreementWords::ringgit(0));
    }

    public function test_reads_only_plain_printed_amounts(): void
    {
        $this->assertSame(280000, AgreementWords::centsFromAmount('2,800.00'));
        $this->assertSame(80000, AgreementWords::centsFromAmount('800'));
        $this->assertSame(5, AgreementWords::centsFromAmount('0.05'));
        $this->assertNull(AgreementWords::centsFromAmount('Not recorded'));
        $this->assertNull(AgreementWords::centsFromAmount('800.00 (yearly)'));
        $this->assertNull(AgreementWords::centsFromAmount(''));
    }

    public function test_tenancy_term_in_words(): void
    {
        $this->assertSame('One (1) Year', AgreementWords::term('2026-11-01', '2027-10-31'));
        $this->assertSame('One (1) Year', AgreementWords::term('01/11/2026', '31/10/2027'));
        $this->assertSame('Two (2) Years', AgreementWords::term('2026-01-01', '2027-12-31'));
        $this->assertSame('One (1) Year And Six (6) Months', AgreementWords::term('2026-01-01', '2027-06-30'));
        $this->assertSame('Six (6) Months', AgreementWords::term('2026-01-31', '2026-07-30'));
        $this->assertSame('Fourteen (14) Days', AgreementWords::term('2026-11-01', '2026-11-14'));
        $this->assertNull(AgreementWords::term('2026-11-01', '2026-10-01'));
        $this->assertNull(AgreementWords::term(null, '2026-10-01'));
    }

    public function test_long_date(): void
    {
        $this->assertSame('31st October 2027', AgreementWords::longDate('2027-10-31'));
        $this->assertSame('01st November 2026', AgreementWords::longDate('01/11/2026'));
        $this->assertNull(AgreementWords::longDate('not a date'));
    }
}
