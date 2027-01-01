<?php

declare(strict_types=1);

/**
 * Published Artifact Verification of the version the release evidence names. See the README,
 * "Release verification".
 *
 *   composer verify:published-artifact -- --evidence=<evidence.json> --evidence-sha256=<sha256>
 *       --acceptance=<where the Lead recorded it> --output=<directory>
 *
 * Exit 0 for PASS, 1 for NOT PASS, 2 when the verification could not run. --channel=<url> installs from one
 * Composer repository instead of Packagist, --source=<url> reads the tag from another address of the repository,
 * --distribution=composer-archive compares with that archive instead of the git one, and --composer=<phar>
 * runs another Composer.
 */

use Maatify\ExchangeRates\Scripts\Release\Options;
use Maatify\ExchangeRates\Scripts\Release\PublishedArtifactVerifier;
use Maatify\ExchangeRates\Scripts\Release\Shell;
use Maatify\ExchangeRates\Scripts\Release\VerificationRefused;

require __DIR__ . '/../vendor/autoload.php';

try {
    [$plain, $options] = Options::parse(
        Options::arguments(),
        ['evidence', 'evidence-sha256', 'acceptance', 'output', 'channel', 'source', 'distribution', 'composer'],
    );
    if ($plain !== [] || ! isset($options['evidence'], $options['output'])) {
        throw new VerificationRefused('usage: verify-published-artifact.php --evidence=<file> --evidence-sha256=<sha256> --acceptance=<reference> --output=<directory>');
    }
    // A local clone is a path like the others. An address stays as it is written.
    $source   = $options['source'] ?? null;
    $verifier = new PublishedArtifactVerifier(
        Options::path($options['output']),
        Shell::composer(isset($options['composer']) ? Options::path($options['composer']) : null),
        $options['channel'] ?? null,
        // is_dir() also answers for a file:// address, which is not a path to prefix.
        $source !== null && ! str_contains($source, '://') && is_dir($source) ? Options::path($source) : $source,
        $options['distribution'] ?? 'git-archive',
    );
    $result = $verifier->verify(
        Options::path($options['evidence']),
        $options['evidence-sha256'] ?? null,
        $options['acceptance'] ?? null,
    );
    echo $verifier->report();
    exit($result['result'] === 'PASS' ? 0 : 1);
} catch (\RuntimeException|\JsonException $error) {
    fwrite(STDERR, 'Cannot verify: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}
