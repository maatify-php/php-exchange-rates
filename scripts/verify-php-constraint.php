<?php

declare(strict_types=1);

/**
 * Checks which PHP versions composer.json accepts, with Composer's own rules.
 * No other PHP version is installed or run.
 */

use Composer\Semver\Semver;

require __DIR__ . '/../vendor/autoload.php';

$manifest   = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
$require    = is_array($manifest) ? ($manifest['require'] ?? null) : null;
$constraint = is_array($require) ? ($require['php'] ?? null) : null;

if (! is_string($constraint)) {
    fwrite(STDERR, "composer.json requires no PHP version.\n");
    exit(1);
}

$failed = false;
foreach (['8.3.99' => false, '8.4.0' => true, '8.5.0' => true, '8.6.0' => true, '8.99.0' => true, '9.0.0' => false] as $version => $expected) {
    $accepted = Semver::satisfies((string) $version, $constraint);
    printf("PHP %-7s %s\n", $version, $accepted ? 'accepted' : 'refused');
    $failed = $failed || $accepted !== $expected;
}

if ($failed) {
    fwrite(STDERR, "\"{$constraint}\" does not match the supported range: 8.4 and later, below 9.\n");
    exit(1);
}
