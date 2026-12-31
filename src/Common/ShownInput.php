<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Common;

/**
 * Input as an error message repeats it: valid UTF-8 and at most 64 characters,
 * so the message can always be sent as JSON and never carries a huge value.
 *
 * @internal
 */
final class ShownInput
{
    private const int LENGTH = 64;

    private function __construct() {}

    public static function of(string $input): string
    {
        // Four bytes are the longest UTF-8 character. The rest of a huge value is not read.
        $text = mb_scrub(substr($input, 0, self::LENGTH * 4 + 4), 'UTF-8');

        return mb_strlen($text, 'UTF-8') > self::LENGTH
            ? mb_substr($text, 0, self::LENGTH, 'UTF-8') . '…'
            : $text;
    }
}
