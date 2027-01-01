<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * The mechanical part of Release Artifact Verification (CI Workflow Standard §2.5): it builds the git archive
 * and the Composer archive of one commit, checks both against the tree of that commit and the release documents
 * against the target, and writes the evidence.
 *
 * The meaning of the documents is judged by the Lead. This class records that review as pending: a run without
 * mechanical failures does not make the commit release-qualified.
 */
final class ReleaseArtifactVerifier
{
    /** The obligations of Library Presentation Standard §20.2 and their proof modes (CI Workflow Standard §2.5.1). */
    private const array PROOFS = [
        'RP-MANIFEST'      => 'A',
        'RP-FILES'         => 'A',
        'RP-DIST'          => 'A',
        'RP-ID-TARGET'     => 'A+B',
        'RP-INSTALL'       => 'A+B',
        'RP-NO-FALSE-PUB'  => 'B',
        'RP-TIME-SCOPE'    => 'B',
        'RP-CL-STRUCT'     => 'A',
        'RP-CL-SEMANTIC'   => 'B',
        'RP-SEC-LIFECYCLE' => 'A+B',
    ];

    private const array ARCHIVES = ['git-archive', 'composer-archive'];

    /** The documents that have to link to the deprecation registry (Library Presentation Standard §8.4). */
    private const array DOCUMENTATION = ['README.md', 'EXCHANGE_RATES_PACKAGE_REFERENCE.md'];

    /** @var array<string, list<string>> what failed, by obligation */
    private array $failures = [];

    /** @var array<string, list<string>> what the Lead may want to know for the review, by obligation */
    private array $facts = [];

    private string $target = '';

    private string $sha = '';

    /**
     * @param string       $repository the root of the Git repository of the package
     * @param string       $output     a new or empty directory for the archives and the evidence
     * @param list<string> $composer   the command that runs Composer
     */
    public function __construct(
        private readonly string $repository,
        private readonly string $output,
        private readonly array $composer,
    ) {}

    /**
     * Verifies the commit $sha, which has to be checked out without local changes, for the version $target.
     * Writes git-archive.tar, composer-archive.tar and evidence.json to the output directory.
     *
     * @return array<string, mixed> the evidence
     *
     * @throws VerificationRefused when the target, the commit or the output directory cannot be used
     * @throws \RuntimeException   when a program the verification needs fails
     */
    public function verify(string $target, string $sha): array
    {
        $this->requireVerifiable($target, $sha);
        $this->failures = $this->facts = [];
        [$this->target, $this->sha] = [$target, $sha];
        Shell::makeDirectory($this->output);

        $work = Shell::temporaryDirectory();
        try {
            $environment = Shell::environment([
                'COMPOSER_HOME'         => $work . '/home',
                'COMPOSER_CACHE_DIR'    => $work . '/cache',
                'COMPOSER_ROOT_VERSION' => $target,
            ]);
            $checkout = $work . '/checkout';
            Shell::output(['git', 'clone', '--quiet', '--no-checkout', $this->repository, $checkout], $work, $environment);
            Shell::output(['git', 'checkout', '--quiet', '--detach', $sha], $checkout, $environment);
            $tree = $this->tree($sha, $checkout, $environment);

            Shell::output(['git', 'archive', '--format=tar', "--output={$this->output}/git-archive.tar", $sha], $checkout, $environment);
            Shell::output(
                [...$this->composer, 'archive', '--format=tar', "--dir={$this->output}", '--file=composer-archive', '--no-plugins', '--no-scripts'],
                $checkout,
                $environment,
            );

            $archives = [];
            foreach (self::ARCHIVES as $name) {
                Shell::makeDirectory("{$work}/{$name}");
                Shell::output(['tar', '-xf', "{$this->output}/{$name}.tar", '-C', "{$work}/{$name}"], $work, $environment);
                $archives[$name] = [
                    'file'   => "{$name}.tar",
                    'sha256' => hash_file('sha256', "{$this->output}/{$name}.tar"),
                    'files'  => $this->checkArchive($name, "{$work}/{$name}", $tree),
                ];
            }

            $manifest = $this->checkManifest($checkout, $environment);
            $documents = [...PackageContract::RELEASE_DOCUMENTS, ...(isset($tree[PackageContract::DEPRECATIONS]) ? [PackageContract::DEPRECATIONS] : [])];
            $this->checkDocuments($checkout, $target, $documents);

            $evidence = [
                'package'          => PackageContract::NAME,
                'target'           => $target,
                'sha'              => $sha,
                'tag'              => 'v' . $target,
                'sourceRepository' => $manifest,
                'tools'            => [
                    'php'      => PHP_VERSION,
                    'composer' => trim((string) strtok(Shell::output([...$this->composer, '--version', '--no-ansi'], $work, $environment), "\n")),
                    'git'      => trim(Shell::output(['git', '--version'], $work, $environment)),
                ],
                'archives'         => $archives,
                'releaseDocuments' => $documents,
                'obligations'      => $this->obligations(),
                'mechanical'       => $this->failures === [] ? 'PASS' : 'FAIL',
                'semantic'         => 'PENDING',
            ];
        } finally {
            Shell::remove($work);
        }

        file_put_contents(
            $this->output . '/evidence.json',
            json_encode($evidence, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        return $evidence;
    }

    /** @return string the report of the last verify(), which names every obligation and its result */
    public function report(): string
    {
        $lines = ['Release Artifact Verification of ' . PackageContract::NAME, "target {$this->target}, commit {$this->sha}", ''];
        foreach ($this->obligations() as $name => $obligation) {
            $result = match (true) {
                $obligation['mechanical'] === null => 'review of the Lead pending',
                $obligation['semantic'] === null   => $obligation['mechanical'],
                default                            => $obligation['mechanical'] . ', review of the Lead pending',
            };
            $lines[] = sprintf('%-17s %-4s %s', $name, $obligation['proof'], $result);
            foreach ($obligation['failures'] as $failure) {
                $lines[] = '    failed: ' . $failure;
            }
            foreach ($obligation['facts'] as $fact) {
                $lines[] = '    noted:  ' . $fact;
            }
        }

        $lines[] = '';
        $lines[] = 'Mechanical checks: ' . ($this->failures === [] ? 'PASS' : 'FAIL');
        $lines[] = $this->failures === []
            ? 'Release Artifact Verification: NOT COMPLETE. The Lead reviews the B obligations and records the acceptance.'
            : 'Release Artifact Verification: FAILED';
        $lines[] = 'Evidence: ' . $this->output . '/evidence.json';
        $lines[] = 'Evidence SHA-256: ' . hash_file('sha256', $this->output . '/evidence.json');

        return implode("\n", $lines) . "\n";
    }

    private function requireVerifiable(string $target, string $sha): void
    {
        if (preg_match(PackageContract::VERSION, $target) !== 1) {
            throw new VerificationRefused("\"{$target}\" is not an exact version such as 1.0.0-rc.1.");
        }
        if (preg_match(PackageContract::SHA, $sha) !== 1) {
            throw new VerificationRefused('The commit has to be named by its full 40 character SHA.');
        }
        Shell::requireEmpty($this->output);

        // GIT_DIR and its like, which a Git hook sets, would have another repository answer.
        $environment     = Shell::environment();
        [$status, $root] = Shell::run(['git', 'rev-parse', '--show-toplevel'], $this->repository, $environment);
        if ($status !== 0 || realpath(trim($root)) !== realpath($this->repository)) {
            throw new VerificationRefused("{$this->repository} is not the root of a Git repository.");
        }
        $head = trim(Shell::output(['git', 'rev-parse', '--verify', 'HEAD^{commit}'], $this->repository, $environment));
        if ($head !== $sha) {
            throw new VerificationRefused("HEAD is {$head}. Check out {$sha}, so that it is verified by its own verifier.");
        }
        if (trim(Shell::output(['git', 'status', '--porcelain', '--untracked-files=no'], $this->repository, $environment)) !== '') {
            throw new VerificationRefused('The repository has local changes.');
        }
    }

    /**
     * @param array<string, string> $environment
     *
     * @return array<string, string> the blob of every file the commit tracks, by path
     */
    private function tree(string $sha, string $checkout, array $environment): array
    {
        $tree = [];
        foreach (explode("\0", rtrim(Shell::output(['git', 'ls-tree', '-r', '-z', '--full-tree', $sha], $checkout, $environment), "\0")) as $entry) {
            [$object, $path] = explode("\t", $entry, 2);
            $tree[$path]     = explode(' ', $object)[2];
        }

        return $tree;
    }

    /**
     * RP-FILES and RP-DIST for one extracted archive.
     *
     * @param array<string, string> $tree
     *
     * @return array<string, string> the SHA-256 of every file the archive holds, by path
     */
    private function checkArchive(string $name, string $directory, array $tree): array
    {
        $hashes = [];
        foreach (Shell::files($directory) as $path) {
            if (is_link("{$directory}/{$path}")) {
                $this->fail('RP-DIST', "{$name} holds the link {$path}");
                continue;
            }
            $content       = (string) file_get_contents("{$directory}/{$path}");
            $hashes[$path] = hash('sha256', $content);

            if (PackageContract::isProhibited($path)) {
                $this->fail('RP-DIST', "{$name} holds {$path}");
            }
            if (! isset($tree[$path])) {
                $this->fail('RP-DIST', "{$name} holds {$path}, which the commit does not track");
            } elseif (sha1('blob ' . strlen($content) . "\0" . $content) !== $tree[$path]) {
                $this->fail('RP-DIST', "{$name} changes {$path}: it is not the file of the commit");
            }
            if (preg_match('/^(?:-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY(?: BLOCK)?-----|PuTTY-User-Key-File-\d)/m', $content) === 1) {
                $this->fail('RP-DIST', "{$name} holds a private key in {$path}");
            }
        }

        // PHP makes an int of an array key such as "2027", so the paths are turned back into strings.
        $held = array_map(strval(...), array_keys($hashes));
        foreach (PackageContract::missing($held, array_map(strval(...), array_keys($tree))) as $path) {
            $this->fail('RP-FILES', "{$name} lacks {$path}");
        }
        $this->checkLinks($name, $directory, $held, isset($tree[PackageContract::DEPRECATIONS]));

        return $hashes;
    }

    /**
     * Every local link of a document the archive holds has to lead to a file or a directory of the archive. A
     * deprecation registry has to be linked to from the documentation.
     *
     * @param list<string> $files
     */
    private function checkLinks(string $name, string $directory, array $files, bool $registry): void
    {
        $linked = false;
        foreach ($files as $document) {
            if (preg_match('/\.(?:md|txt)\z/', $document) !== 1) {
                continue;
            }
            $markdown = new MarkdownDocument((string) file_get_contents("{$directory}/{$document}"));
            foreach ($markdown->brokenLinks($document, $files) as $link) {
                $this->fail('RP-FILES', "{$name}: {$document} links to {$link}, which it does not hold");
            }
            if (in_array($document, self::DOCUMENTATION, true)) {
                foreach ($markdown->localLinks() as $link) {
                    $linked = $linked || MarkdownDocument::resolve('.', $link) === PackageContract::DEPRECATIONS;
                }
            }
        }
        if ($registry && ! $linked) {
            $this->fail('RP-FILES', "{$name}: neither " . implode(' nor ', self::DOCUMENTATION) . ' links to ' . PackageContract::DEPRECATIONS);
        }
    }

    /**
     * RP-MANIFEST.
     *
     * @param array<string, string> $environment
     *
     * @return string the source repository the manifest names, or an empty string
     */
    private function checkManifest(string $checkout, array $environment): string
    {
        $manifest = json_decode((string) file_get_contents($checkout . '/composer.json'), true);
        if (! is_array($manifest)) {
            $this->fail('RP-MANIFEST', 'composer.json is not a JSON object');

            return '';
        }

        $name = is_string($manifest['name'] ?? null) ? $manifest['name'] : '';
        if ($name !== PackageContract::NAME) {
            $this->fail('RP-MANIFEST', "composer.json names \"{$name}\", not " . PackageContract::NAME);
        }
        if (($manifest['type'] ?? null) !== 'library') {
            $this->fail('RP-MANIFEST', 'composer.json does not declare the type "library"');
        }
        if (array_key_exists('version', $manifest)) {
            $this->fail('RP-MANIFEST', 'composer.json declares a version; the tag is the only source of it');
        }
        foreach (is_array($manifest['require'] ?? null) ? $manifest['require'] : [] as $dependency => $constraint) {
            if (is_string($constraint) && preg_match('/(?:\bdev-|-dev\b|@)/i', $constraint) === 1) {
                $this->fail('RP-MANIFEST', "composer.json requires {$dependency} as \"{$constraint}\", which is not a released version");
            }
        }

        [$status, $output, $errors] = Shell::run([...$this->composer, 'validate', '--strict', '--no-ansi'], $checkout, $environment);
        if ($status !== 0) {
            $this->fail('RP-MANIFEST', 'composer validate --strict fails: ' . trim($errors . $output));
        }

        $support = is_array($manifest['support'] ?? null) ? $manifest['support'] : [];

        $source  = is_string($support['source'] ?? null) ? $support['source'] : '';
        if ($source === '') {
            $this->fail('RP-MANIFEST', 'composer.json names no support.source, the repository whose tag is checked after publication');
        }

        return $source;
    }

    /**
     * The mechanical facts of RP-ID-TARGET, RP-INSTALL, RP-CL-STRUCT and RP-SEC-LIFECYCLE. The documents are
     * read from the checkout: RP-DIST proves that the archives hold the same bytes.
     *
     * @param list<string> $documents the documents of the release
     */
    private function checkDocuments(string $checkout, string $target, array $documents): void
    {
        $read = static fn(string $path): MarkdownDocument => new MarkdownDocument(
            is_file("{$checkout}/{$path}") ? (string) file_get_contents("{$checkout}/{$path}") : '',
        );

        // A version in an example says nothing about the artifact, so its name is looked for outside code blocks.
        if (! self::names($read('README.md')->text(), $target)) {
            $this->fail('RP-ID-TARGET', "README.md does not name {$target} outside code blocks");
        }
        foreach ($documents as $document) {
            preg_match_all('/\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\.?\d+)?/i', $read($document)->visible(), $versions);
            $others = array_diff(array_unique($versions[0]), [$target]);
            if ($others !== []) {
                $this->note('RP-ID-TARGET', "{$document} also names " . implode(', ', $others));
            }
        }

        $this->checkInstallCommands($read('README.md')->visible(), $target);
        $this->checkChangelog($read('CHANGELOG.md'), $target);

        // Library Presentation Standard §14.5: a patch or minor release in a supported line needs no change of the
        // policy, so the line covers a stable version. A pre-release has to be labelled itself.
        $security = $read('SECURITY.md')->text();
        $labels   = str_contains($target, '-') ? [$target] : [$target, strstr($target, '.', true) . '.x'];
        if (array_filter($labels, static fn(string $label): bool => self::names($security, $label)) === []) {
            $this->fail('RP-SEC-LIFECYCLE', 'SECURITY.md does not name ' . implode(' or its line ', $labels) . ', so it labels no lifecycle of this artifact');
        }
        foreach (explode("\n", $security) as $line) {
            if (preg_match('/support|\d+\.(?:\d+|x)\b/i', $line) === 1) {
                $this->note('RP-SEC-LIFECYCLE', 'SECURITY.md: ' . trim($line));
            }
        }
    }

    /** RP-INSTALL: one command of the README has to require exactly the target. */
    private function checkInstallCommands(string $readme, string $target): void
    {
        $exact = false;
        preg_match_all('/composer\s+(?:require|req)\b[^`\n]*/', (string) preg_replace('/\\\\\n\s*/', ' ', $readme), $commands);
        foreach ($commands[0] as $command) {
            $package = '~(?<![\w/-])' . PackageContract::NAME . '(?![\w/-])(?:["\']?(?:\s*[:=]\s*|\s+)["\']?([^\s"\';&|]+))?~';
            if (preg_match($package, $command, $match) !== 1) {
                continue;
            }
            $constraint = rtrim($match[1] ?? '', '.,)');
            $exact      = $exact || $constraint === $target || $constraint === 'v' . $target;
            $this->note('RP-INSTALL', 'README.md: ' . trim($command));
        }

        if (! $exact) {
            $this->fail('RP-INSTALL', 'README.md shows no composer require of ' . PackageContract::NAME . ':' . $target);
        }
    }

    /** RP-CL-STRUCT: one undated section of the target, the first one below [Unreleased]. */
    private function checkChangelog(MarkdownDocument $changelog, string $target): void
    {
        $sections = $changelog->sections();
        foreach ($sections as $section) {
            $this->note('RP-CL-SEMANTIC', 'CHANGELOG.md has the section ' . $section);
        }
        preg_match_all('/^ {0,3}\[[^\]]+\]:.*$/m', $changelog->visible(), $links);
        foreach ($links[0] as $link) {
            $this->note('RP-CL-SEMANTIC', 'CHANGELOG.md links ' . trim($link));
        }

        $found = array_keys(array_filter(
            $sections,
            static fn(string $section): bool => preg_match('/\A {0,3}##[ \t]+\[v?' . preg_quote($target, '/') . '\]/', $section) === 1,
        ));
        if ($found === []) {
            $this->fail('RP-CL-STRUCT', "CHANGELOG.md has no section [{$target}]");

            return;
        }
        if (count($found) > 1) {
            $this->fail('RP-CL-STRUCT', 'CHANGELOG.md has ' . count($found) . " sections for [{$target}]");

            return;
        }
        if ($sections[$found[0]] !== "## [{$target}]") {
            $this->fail('RP-CL-STRUCT', "The section has to read exactly \"## [{$target}]\", without a date or a note, and reads \"{$sections[$found[0]]}\"");
        }
        $above = array_slice($sections, 0, $found[0]);
        if ($above !== [] && $above !== ['## [Unreleased]']) {
            $this->fail('RP-CL-STRUCT', "[{$target}] has to be the first release section, with only [Unreleased] above it");
        }
    }

    /** Whether $text names $version itself, and not only a longer version that holds its characters. */
    private static function names(string $text, string $version): bool
    {
        return preg_match('/(?<![\w.+-])v?' . preg_quote($version, '/') . '(?![\w+-])(?!\.\w)/', $text) === 1;
    }

    private function fail(string $obligation, string $failure): void
    {
        $this->failures[$obligation][] = $failure;
    }

    private function note(string $obligation, string $fact): void
    {
        $this->facts[$obligation][] = $fact;
    }

    /** @return array<string, array{proof: string, mechanical: ?string, semantic: ?string, failures: list<string>, facts: list<string>}> */
    private function obligations(): array
    {
        $obligations = [];
        foreach (self::PROOFS as $name => $proof) {
            $obligations[$name] = [
                'proof'      => $proof,
                'mechanical' => $proof === 'B' ? null : (isset($this->failures[$name]) ? 'FAIL' : 'PASS'),
                'semantic'   => $proof === 'A' ? null : 'PENDING',
                'failures'   => $this->failures[$name] ?? [],
                'facts'      => $this->facts[$name] ?? [],
            ];
        }

        return $obligations;
    }
}
