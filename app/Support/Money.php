<?php

namespace App\Support;

/** Shows amounts kept in sen. A negative amount is a credit and is shown in brackets: -1100 => "(11.00)". */
final class Money
{
    public static function amount(int|float|null $cents): string
    {
        $text = number_format(abs((float) $cents) / 100, 2);

        return $cents < 0 && $text !== '0.00' ? '('.$text.')' : $text;
    }

    public static function rm(int|float|null $cents): string
    {
        return 'RM '.self::amount($cents);
    }
}
