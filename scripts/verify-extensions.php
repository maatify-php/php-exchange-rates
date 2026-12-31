<?php

declare(strict_types=1);

/**
 * Fails unless every PHP extension composer.json requires is really loaded.
 *
 * `composer check-platform-reqs` also accepts a polyfill, and development tools
 * bring one for mbstring, so on its own it can pass without the extension.
 */

$manifest = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
$require  = is_array($manifest) && is_array($manifest['require'] ?? null) ? $manifest['require'] : [];

$required = array_filter(array_keys($require), static fn(int|string $name): bool => str_starts_with((string) $name, 'ext-'));
if ($required === []) {
    fwrite(STDERR, "composer.json requires no PHP extension.\n");
    exit(1);
}

$missing = array_filter($required, static fn(int|string $name): bool => ! extension_loaded(substr((string) $name, 4)));

if ($missing !== []) {
    fwrite(STDERR, 'Required PHP extensions that are not loaded: ' . implode(', ', $missing) . PHP_EOL);
    exit(1);
}
