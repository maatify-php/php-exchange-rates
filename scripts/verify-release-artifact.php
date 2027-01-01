<?php

declare(strict_types=1);

/**
 * Release Artifact Verification of one commit for one exact version. The commit has to be checked out without
 * local changes. See the README, "Release verification".
 *
 *   composer verify:release-artifact -- <version> <sha> --output=<directory>
 *
 * Exit 0 when the mechanical checks pass (the review of the Lead is still pending), 1 when one fails, 2 when the
 * verification could not run. --repository=<directory> verifies another checkout of the package.
 */

use Maatify\ExchangeRates\Scripts\Release\Options;
use Maatify\ExchangeRates\Scripts\Release\ReleaseArtifactVerifier;
use Maatify\ExchangeRates\Scripts\Release\Shell;
use Maatify\ExchangeRates\Scripts\Release\VerificationRefused;

require __DIR__ . '/../vendor/autoload.php';

try {
    [$plain, $options] = Options::parse(Options::arguments(), ['output', 'repository']);
    if (count($plain) !== 2 || ! isset($options['output'])) {
        throw new VerificationRefused('usage: verify-release-artifact.php <version> <sha> --output=<directory>');
    }
    [$target, $sha] = $plain;
    $verifier       = new ReleaseArtifactVerifier(
        Options::path($options['repository'] ?? dirname(__DIR__)),
        Options::path($options['output']),
        Shell::composer(),
    );
    $evidence = $verifier->verify($target, $sha);
    echo $verifier->report();
    exit($evidence['mechanical'] === 'PASS' ? 0 : 1);
} catch (\RuntimeException|\JsonException $error) {
    fwrite(STDERR, 'Cannot verify: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}
