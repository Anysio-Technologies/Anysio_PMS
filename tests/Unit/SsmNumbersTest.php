<?php

namespace Tests\Unit;

use App\Services\SmartScan\SsmCertificateReader;
use App\Services\SmartScan\SsmNumbers;
use PHPUnit\Framework\TestCase;

/** Splitting SSM registration numbers read from a certificate into the form's new and old number. */
class SsmNumbersTest extends TestCase
{
    public function test_new_and_old_numbers_are_split(): void
    {
        $this->assertSame(['new' => '202001012345', 'old' => '1234567-A'], SsmNumbers::split('202001012345 (1234567-A)'));
        $this->assertSame(['new' => '202203123456', 'old' => 'JM0912345-X'], SsmNumbers::split('202203123456 (JM0912345-X)'));
        $this->assertSame(['new' => '202001012345', 'old' => null], SsmNumbers::split('2020 01 012345'));
        $this->assertSame(['new' => null, 'old' => '1234567-A'], SsmNumbers::split('1234567 - a'));
        $this->assertSame(['new' => null, 'old' => 'LLP0012345-LGN'], SsmNumbers::split('LLP0012345-LGN'));
        $this->assertSame(['new' => null, 'old' => null], SsmNumbers::split(''));
    }

    public function test_unreadable_values_are_not_filled(): void
    {
        $form = SsmCertificateReader::toForm(['company_name' => "ANYSIO  TECHNOLOGIES\nSDN. BHD.", 'registration_number' => '2020010[?]2345 (1234567-A)',
            'address' => 'NO. 1, JALAN [?], 50450 KUALA LUMPUR', 'is_ssm_document' => true, 'confidence' => 'low']);

        $this->assertSame(['company_name' => 'ANYSIO TECHNOLOGIES SDN. BHD.', 'ssm_old_number' => '1234567-A'], $form['fill']);
        $this->assertSame('low', $form['confidence']);
        $this->assertTrue($form['is_ssm_document']);
    }
}
