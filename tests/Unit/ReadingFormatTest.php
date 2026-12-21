<?php

namespace Tests\Unit;

use App\Services\SmartScan\ReadingFormat;
use PHPUnit\Framework\TestCase;

class ReadingFormatTest extends TestCase
{
    public function test_keeps_the_last_whole_digits_and_cuts_decimals(): void
    {
        $this->assertSame('1234.902', ReadingFormat::value('1234', '902'));
        $this->assertSame('234', ReadingFormat::value('1234', '902', ['whole_digits' => 3, 'decimals' => 0]));
        $this->assertSame('234.9', ReadingFormat::value('1234', '902', ['whole_digits' => 3, 'decimals' => 1]));
        $this->assertSame('1234.90', ReadingFormat::value('1234', '9027', ['whole_digits' => null, 'decimals' => 2]));
        // Leading zeros of the kept digits go, as on every reading; fewer digits than kept stay as they are.
        $this->assertSame('34', ReadingFormat::value('1034', '0', ['whole_digits' => 3, 'decimals' => 0]));
        $this->assertSame('0.500', ReadingFormat::value('0000', '5', ['whole_digits' => 2, 'decimals' => 3]));
        $this->assertSame('12', ReadingFormat::value('12', '', ['whole_digits' => 5, 'decimals' => 0]));
    }

    public function test_a_hidden_digit_only_matters_when_it_is_kept(): void
    {
        $this->assertNull(ReadingFormat::value('1?34', '902'));
        $this->assertSame('34', ReadingFormat::value('1?34', '9?2', ['whole_digits' => 2, 'decimals' => 0]));
        $this->assertNull(ReadingFormat::value('1234', '9?2', ['whole_digits' => 2, 'decimals' => 2]));
        $this->assertNull(ReadingFormat::value('', '902'));
    }

    public function test_normalize_keeps_values_in_range(): void
    {
        $this->assertSame(ReadingFormat::DEFAULT, ReadingFormat::normalize([]));
        $this->assertSame(['whole_digits' => 9, 'decimals' => 0], ReadingFormat::normalize(['whole_digits' => '20', 'decimals' => '-1']));
        $this->assertSame(['whole_digits' => null, 'decimals' => 3], ReadingFormat::normalize(['whole_digits' => '', 'decimals' => '']));
    }
}
