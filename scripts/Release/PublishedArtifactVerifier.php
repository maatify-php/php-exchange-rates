<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

use Composer\Semver\VersionParser;

/**
 * Published Artifact Verification (CI Workflow Standard §2.6): installs the exact version in a new Composer
 * project with its own home and cache, and compares what was installed with the evidence of the release
 * verification and with the tag of the source repository.
 *
 * It judges no meaning and qualifies nothing again. The package declares no source-only delivery, so a version
 * without a dist archive does not pass.
 */
final class PublishedArtifactVerifier
{
    private const string PASS = 'PASS';

    /** @var list<string> */
    private array $failures = [];

    /** @var array<string, mixed> */
    private array $result = [];

    /**
     * @param string       $output       a new or empty directory for the result
     * @param list<string> $composer     the command that runs Composer
     * @param string|null  $channel      the only Composer repository to install from, or null for Packagist
     * @param string|null  $source       the address the tag is read from, or null for the source repository of the
     *                                   evidence
     * @param string       $distribution the archive of the evidence the channel serves: git-archive, as for the
     *                                   archive of a Git host, or composer-archive
     */
    public function __construct(
        private readonly string $output,
        private readonly array $composer,
        private readonly ?string $channel,
        private readonly ?string $source,
        private readonly string $distribution,
    ) {}

    /**
     * Writes pav.json to the output directory, with composer.json, composer.lock, installed.json and the log of
     * Composer once it ran.
     *
     * @param string|null $evidenceSha256 the SHA-256 of the evidence, as the acceptance of the Lead records it
     * @param string|null $acceptance     where that acceptance is recorded
     *
     * @return array<string, mixed> the result: "result" is PASS or NOT PASS
     *
     * @throws VerificationRefused when the output directory, the distribution or Composer cannot be used
     */
    public function verify(string $evidenceFile, ?string $evidenceSha256, ?string $acceptance): array
    {
        if (! in_array($this->distribution, ['git-archive', 'composer-archive'], true)) {
            throw new VerificationRefused('The distribution is git-archive or composer-archive.');
        }
        Shell::requireEmpty($this->output);
        Shell::makeDirectory($this->output);

        $this->failures = [];
        $this->result   = [
            'result'             => null,
            'cause'              => null,
            'publicationState'   => null,
            'package'            => PackageContract::NAME,
            'version'            => null,
            'sha'                => null,
            'acceptance'         => $acceptance,
            'evidence'           => ['file' => $evidenceFile, 'sha256' => $evidenceSha256],
            'channel'            => $this->channel ?? 'Packagist',
            'distribution'       => $this->distribution,
            'composer'           => null,
            'preferredInstall'   => null,
            'sourceFallback'     => null,
            'installationSource' => null,
            'dist'               => null,
            'source'             => null,
            'installPath'        => null,
            'tag'                => null,
            'files'              => [],

            'ignoredPlatformRequirements' => null,
        ];

        $cause    = 'undetermined';
        $evidence = $this->readEvidence($evidenceFile, $evidenceSha256, $acceptance);
        if ($evidence !== null) {
            [$target, $sha, $source, $files] = $evidence;
            $this->result['version']         = $target;
            $this->result['sha']             = $sha;

            $tag       = $this->tag($this->source ?? $source, $target, $sha);
            $installed = $this->install($target, $sha, $source, $files);
            // A tag on other content is a fault of what was published. With the tag on the qualified commit and
            // the package installed, what differs is what the channel serves.
            $cause = match (true) {
                $tag !== null && $tag !== $sha => 'content',
                $tag === $sha && $installed    => 'channel',
                default                        => 'undetermined',
            };
        }

        $this->result['result']   = $this->failures === [] ? self::PASS : 'NOT ' . self::PASS;
        $this->result['cause']    = $this->failures === [] ? null : $cause;
        $this->result['failures'] = $this->failures;
        file_put_contents(
            $this->output . '/pav.json',
            json_encode($this->result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        return $this->result;
    }

    /** @return string the report of the last verify() */
    public function report(): string
    {
        $version = is_string($this->result['version'] ?? null) ? $this->result['version'] : '(unknown version)';
        $lines   = ['Published Artifact Verification of ' . PackageContract::NAME . ' ' . $version];
        foreach (['composer', 'channel', 'tag', 'installationSource', 'dist', 'source', 'installPath'] as $field) {
            $value = $this->result[$field] ?? null;
            if ($value !== null) {
                $lines[] = sprintf('  %s: %s', $field, is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES));
            }
        }
        foreach ($this->failures as $failure) {
            $lines[] = '  failed: ' . $failure;
        }

        $outcome = 'Published Artifact Verification: ' . ($this->failures === [] ? self::PASS : 'NOT ' . self::PASS);
        if ($this->failures !== []) {
            $state = $this->result['publicationState'] === null ? '' : ', publication state: RE-VERIFY';
            $outcome .= sprintf(' (cause: %s%s)', is_string($this->result['cause']) ? $this->result['cause'] : '', $state);
        }
        array_push($lines, $outcome, 'Evidence: ' . $this->output . '/pav.json');

        return implode("\n", $lines) . "\n";
    }

    /**
     * The release evidence, only when it is the accepted one and complete.
     *
     * @return array{string, string, string, array<string, string>}|null the target, the commit, the source
     *                                                                   repository of the package and the
     *                                                                   expected files
     *
     * @phpstan-impure it records why the evidence cannot be used
     */
    private function readEvidence(string $file, ?string $sha256, ?string $acceptance): ?array
    {
        if ($acceptance === null || $acceptance === '') {
            $this->failures[] = 'No acceptance of the Lead is named (--acceptance)';
        }
        if (! is_file($file)) {
            $this->failures[] = "The evidence {$file} cannot be read";

            return null;
        }
        if ($sha256 === null || ! hash_equals((string) hash_file('sha256', $file), strtolower($sha256))) {
            $this->failures[] = 'The evidence does not have the recorded SHA-256 (--evidence-sha256)';

            return null;
        }

        $evidence = json_decode((string) file_get_contents($file), true);
        $evidence = is_array($evidence) ? $evidence : [];
        $archives = is_array($evidence['archives'] ?? null) ? $evidence['archives'] : [];
        $archive  = is_array($archives[$this->distribution] ?? null) ? $archives[$this->distribution] : [];
        $files    = is_array($archive['files'] ?? null) ? array_filter($archive['files'], 'is_string') : [];
        $target   = is_string($evidence['target'] ?? null) ? $evidence['target'] : '';
        $sha      = is_string($evidence['sha'] ?? null) ? $evidence['sha'] : '';
        $source   = is_string($evidence['sourceRepository'] ?? null) ? $evidence['sourceRepository'] : '';

        if (($evidence['package'] ?? null) !== PackageContract::NAME) {
            $this->failures[] = 'The evidence is of another package';
        }
        if (($evidence['mechanical'] ?? null) !== self::PASS) {
            $this->failures[] = 'The mechanical checks of the evidence are not PASS';
        }
        if (preg_match(PackageContract::VERSION, $target) !== 1 || preg_match(PackageContract::SHA, $sha) !== 1 || $source === '' || $files === []) {
            $this->failures[] = 'The evidence is incomplete';
        }
        if ($this->failures !== []) {
            return null;
        }

        $expected = [];
        foreach ($files as $path => $hash) {
            $expected[(string) $path] = $hash;
        }

        return [$target, $sha, $source, $expected];
    }

    /**
     * @return string|null the commit the tag of the target points to, or null when it could not be read
     *
     * @phpstan-impure it records what is wrong with the tag
     */
    private function tag(string $source, string $target, string $sha): ?string
    {
        $tag               = 'refs/tags/v' . $target;
        [$status, $output] = Shell::run(['git', 'ls-remote', $source, $tag, $tag . '^{}'], $this->output, Shell::environment());
        if ($status !== 0) {
            $this->failures[] = "The tags of {$source} cannot be read";

            return null;
        }

        $refs = [];
        foreach (array_filter(explode("\n", $output)) as $line) {
            [$commit, $ref] = explode("\t", $line, 2);
            $refs[$ref]     = $commit;
        }
        $commit = $refs[$tag . '^{}'] ?? $refs[$tag] ?? null;

        $this->result['tag'] = ['repository' => $source, 'from' => $this->source === null ? 'evidence' : '--source', 'ref' => $tag, 'commit' => $commit];
        if ($commit === null) {
            $this->failures[] = "{$source} has no tag v{$target}";
        } elseif ($commit !== $sha) {
            $this->failures[] = "The tag v{$target} points to {$commit}, not to the qualified {$sha}";
        }

        return $commit;
    }

    /**
     * Installs the version in a new project and inspects what Composer installed.
     *
     * @param array<string, string> $expected the files of the qualified archive and their SHA-256
     *
     * @return bool whether Composer installed the package
     *
     * @phpstan-impure it records what is wrong with the installation
     */
    private function install(string $target, string $sha, string $source, array $expected): bool
    {
        $work = Shell::temporaryDirectory();
        try {
            $project = $work . '/project';
            Shell::makeDirectory($project);
            $manifest = [
                'name'        => 'maatify/published-artifact-check',
                'description' => 'Installs one published version to verify it.',
                'license'     => 'proprietary',
                'require'     => [PackageContract::NAME => $target],
                'config'      => ['preferred-install' => 'dist', 'source-fallback' => false, 'allow-plugins' => false],
            ];
            if ($this->channel !== null) {
                $manifest['repositories'] = [['type' => 'composer', 'url' => $this->channel], ['packagist.org' => false]];
            }
            file_put_contents($project . '/composer.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

            $environment              = Shell::environment(['COMPOSER_HOME' => $work . '/home', 'COMPOSER_CACHE_DIR' => $work . '/cache']);
            $composer                 = fn(string ...$arguments): array => Shell::run([...$this->composer, ...array_values($arguments)], $project, $environment);
            // Without a Composer nothing is learnt about the publication, so there is no verdict.
            [$status, $output] = $composer('--version', '--no-ansi');
            if ($status !== 0 || preg_match('/^Composer (?:version )?\d.*$/m', $output, $version) !== 1) {
                throw new VerificationRefused(implode(' ', $this->composer) . ' is not a Composer that runs.');
            }
            $this->result['composer'] = trim($version[0]);

            // What is distributed is checked, and nothing of it runs, so the extensions of this machine do not
            // decide whether the version installs.
            $this->result['ignoredPlatformRequirements'] = 'ext-*';

            [$status, $output, $errors] = $composer('update', '--prefer-dist', '--ignore-platform-req=ext-*', '--no-progress', '--no-plugins', '--no-scripts', '--no-audit', '--no-ansi');
            file_put_contents($this->output . '/composer.log', $errors . $output);
            // The configuration that was in force for the installation, as Composer reads it in the project.
            $configuration = $composer('config', '--list', '--no-ansi')[1];
            foreach (['preferredInstall' => 'preferred-install', 'sourceFallback' => 'source-fallback'] as $field => $setting) {
                $this->result[$field] = preg_match('/^\[' . $setting . '\] (.+)$/m', $configuration, $value) === 1 ? trim($value[1]) : null;
            }
            foreach (['composer.json', 'composer.lock', 'vendor/composer/installed.json'] as $file) {
                if (is_file("{$project}/{$file}")) {
                    copy("{$project}/{$file}", $this->output . '/' . basename($file));
                }
            }

            if ($status !== 0) {
                $this->failures[]                 = 'Composer did not install ' . PackageContract::NAME . " {$target}; composer.log says why";
                $this->result['publicationState'] = 'RE-VERIFY';

                return false;
            }

            $this->inspect($project, $target, $sha, $source, $expected);

            return true;
        } finally {
            Shell::remove($work);
        }
    }

    /** @param array<string, string> $expected */
    private function inspect(string $project, string $target, string $sha, string $source, array $expected): void
    {
        $installed = self::package($project . '/vendor/composer/installed.json');
        $locked    = self::package($project . '/composer.lock');
        $dist      = is_array($locked['dist'] ?? null) ? $locked['dist'] : [];
        $from      = is_array($locked['source'] ?? null) ? $locked['source'] : [];
        $mode      = $installed['installation-source'] ?? null;

        $this->result['installationSource'] = $mode;
        $this->result['dist']               = $dist === [] ? null : $dist;
        $this->result['source']             = $from === [] ? null : $from;

        $parser  = new VersionParser();
        $version = is_string($installed['version_normalized'] ?? null) ? $installed['version_normalized'] : '';
        if ($version !== $parser->normalize($target)) {
            $this->failures[] = "Composer installed the version {$version}, not {$target}";
        }
        if (! isset($dist['url'])) {
            $this->failures[] = 'The channel serves no dist of this version, and the package declares no source-only delivery';
        } elseif ($mode !== 'dist') {
            $this->failures[] = 'The package was installed from source although the channel serves a dist';
        }
        foreach (['dist' => $dist, 'source' => $from] as $name => $reference) {
            if (isset($reference['reference']) && $reference['reference'] !== $sha) {
                $this->failures[] = "The {$name} reference is not the qualified commit {$sha}";
            }
        }
        if (is_string($from['url'] ?? null) && self::repository($from['url']) !== self::repository($source)) {
            $this->failures[] = "The channel names another source repository: {$from['url']}";
        }

        $path      = is_string($installed['install-path'] ?? null) ? $installed['install-path'] : '';
        $directory = realpath("{$project}/vendor/composer/{$path}");
        if ($path === '' || $directory === false) {
            $this->failures[] = 'Composer records no installed path';

            return;
        }
        $this->result['installPath'] = $directory;
        if ($mode === 'dist') {
            $this->compare($directory, $expected);
        }
    }

    /**
     * The installed files have to be those of the qualified archive, which RP-FILES and RP-DIST checked: nothing
     * missing, nothing added and nothing changed. The required files are looked for as well.
     *
     * @param array<string, string> $expected
     */
    private function compare(string $directory, array $expected): void
    {
        $files = [];
        foreach (Shell::files($directory) as $path) {
            $files[$path] = is_link("{$directory}/{$path}") ? 'link' : (string) hash_file('sha256', "{$directory}/{$path}");
        }
        $this->result['files'] = $files;

        $missing = array_unique([...array_keys(array_diff_key($expected, $files)), ...array_diff(PackageContract::REQUIRED_FILES, array_keys($files))]);
        foreach ($missing as $path) {
            $this->failures[] = "The installed package lacks {$path}";
        }
        foreach ($files as $path => $hash) {
            $path = (string) $path; // PHP makes an int of an array key such as "2027"
            if (! isset($expected[$path])) {
                $this->failures[] = "The installed package holds {$path}, which the qualified archive does not";
            } elseif ($expected[$path] !== $hash) {
                $this->failures[] = "The installed package differs: {$path}";
            }
        }
    }

    /** @return array<mixed> the entry of the package in installed.json or composer.lock, or an empty array */
    private static function package(string $file): array
    {
        $content = json_decode(is_file($file) ? (string) file_get_contents($file) : '', true);
        foreach (is_array($content) && is_array($content['packages'] ?? null) ? $content['packages'] : [] as $package) {
            if (is_array($package) && ($package['name'] ?? null) === PackageContract::NAME) {
                return $package;
            }
        }

        return [];
    }

    /** One way to write a repository address, so that "…/name" and "…/name.git" are the same. */
    private static function repository(string $url): string
    {
        return strtolower((string) preg_replace('~(?:\.git)?/*\z~', '', $url));
    }
}
