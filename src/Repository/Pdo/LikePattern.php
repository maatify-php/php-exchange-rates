<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

/**
 * A search term as a LIKE pattern that finds it anywhere, with every character of it standing for itself.
 * The condition that binds the pattern must say ESCAPE '!'.
 *
 * @internal
 */
final class LikePattern
{
    private function __construct() {}

    public static function contains(string $term): string
    {
        return '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
