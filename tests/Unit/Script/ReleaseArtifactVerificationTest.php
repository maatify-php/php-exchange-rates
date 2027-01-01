<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Script;

use Maatify\ExchangeRates\Tests\Support\ReleaseFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs scripts/verify-release-artifact.php on a fixture repository: a tree that is ready for its target, and the
 * faults the mechanical checks have to find.
 */
final class ReleaseArtifactVerificationTest extends TestCase
{
    private const array OBLIGATIONS = [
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

    private ReleaseFixture $fixture;

    protected function tearDown(): void
    {
        $this->fixture->remove();
    }

    /** @return array<string, array{string}> */
    public static function targets(): array
    {
        return ['a release candidate' => ['1.0.0-rc.1'], 'a stable version' => ['1.2.3']];
    }

    #[DataProvider('targets')]
    public function testAQualifiedTreePassesAndLeavesTheEvidence(string $target): void
    {
        $this->fixture = new ReleaseFixture($target);
        $sha           = $this->fixture->commit();

        [$exit, $output] = $this->verify($sha);

        self::assertSame(0, $exit, $output);
        $evidence = $this->evidence();
        self::assertSame(ReleaseFixture::PACKAGE, $evidence['package']);
        self::assertSame($target, $evidence['target']);
        self::assertSame($sha, $evidence['sha']);
        self::assertSame('v' . $target, $evidence['tag']);
        self::assertSame(ReleaseFixture::SOURCE, $evidence['sourceRepository']);
        self::assertSame('PASS', $evidence['mechanical']);
        self::assertSame('PENDING', $evidence['semantic']);

        $obligations = $this->section($evidence, 'obligations');
        self::assertSame(array_keys(self::OBLIGATIONS), array_keys($obligations));
        foreach (self::OBLIGATIONS as $name => $proof) {
            $obligation = $this->section($obligations, $name);
            self::assertSame($proof, $obligation['proof'], $name);
            self::assertSame($proof === 'B' ? null : 'PASS', $obligation['mechanical'], $name);
            self::assertSame($proof === 'A' ? null : 'PENDING', $obligation['semantic'], $name);
        }

        $archives = $this->section($evidence, 'archives');
        self::assertSame(['git-archive', 'composer-archive'], array_keys($archives));
        foreach (array_keys($archives) as $name) {
            $archive = $this->section($archives, $name);
            $files   = $this->section($archive, 'files');
            self::assertSame(hash_file('sha256', $this->fixture->path('README.md')), $files['README.md'], $name);
            self::assertArrayHasKey('src/Rate.php', $files, $name);
            self::assertArrayHasKey('tests/RateTest.php', $files, $name);
            self::assertArrayNotHasKey('AGENTS.md', $files, $name);
            self::assertIsString($archive['file']);
            self::assertSame(hash_file('sha256', $this->outputPath($archive['file'])), $archive['sha256'], $name);
        }

        self::assertStringContainsString('NOT COMPLETE', $output);
        self::assertStringContainsString((string) hash_file('sha256', $this->outputPath('evidence.json')), $output);
    }

    /** @return array<string, array{\Closure(ReleaseFixture): void, string, string}> */
    public static function faults(): array
    {
        $changelog = static fn(string $content): \Closure => static fn(ReleaseFixture $f) => $f->write('CHANGELOG.md', $content);

        return [
            'another package name' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', ReleaseFixture::PACKAGE . '"', 'maatify/another"'),
                'RP-MANIFEST', 'maatify/another',
            ],
            'a version in the manifest' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"type": "library",', '"type": "library", "version": "0.9.0",'),
                'RP-MANIFEST', 'declares a version',
            ],
            'another package type' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"type": "library",', '"type": "project",'),
                'RP-MANIFEST', 'type "library"',
            ],
            'a manifest without its source repository' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"support": {', '"extra": {'),
                'RP-MANIFEST', 'support.source',
            ],
            'a branch as a requirement' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"php": "^8.4"', '"php": "^8.4", "acme/other": "dev-main"'),
                'RP-MANIFEST', 'acme/other',
            ],
            'a manifest Composer refuses' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"license": "proprietary",', ''),
                'RP-MANIFEST', 'composer validate',
            ],
            'a required file that is not there' => [
                static fn(ReleaseFixture $f) => $f->delete('llms.txt'),
                'RP-FILES', 'git-archive lacks llms.txt',
            ],
            'a required file the archives leave out' => [
                static fn(ReleaseFixture $f) => $f->append('.gitattributes', "/SECURITY.md export-ignore\n"),
                'RP-FILES', 'composer-archive lacks SECURITY.md',
            ],
            'a file only Composer leaves out' => [
                static fn(ReleaseFixture $f) => $f->replace('composer.json', '"type": "library",', '"type": "library", "archive": {"exclude": ["/schema"]},'),
                'RP-FILES', 'composer-archive lacks schema/01_rates.sql',
            ],
            'deprecations the archives leave out' => [
                static function (ReleaseFixture $f): void {
                    $f->write('DEPRECATIONS.md', "# Deprecations\n");
                    $f->append('.gitattributes', "/DEPRECATIONS.md export-ignore\n");
                },
                'RP-FILES', 'git-archive lacks DEPRECATIONS.md',
            ],
            'a deprecation registry nothing links to' => [
                static fn(ReleaseFixture $f) => $f->write('DEPRECATIONS.md', "# Deprecations\n"),
                'RP-FILES', 'links to DEPRECATIONS.md',
            ],
            'a link to a file that is left out' => [
                static fn(ReleaseFixture $f) => $f->append('README.md', "[Decisions](docs/decisions/DECISIONS_INDEX.md)\n"),
                'RP-FILES', 'README.md links to docs/decisions/DECISIONS_INDEX.md',
            ],
            'a link in another letter case' => [
                static fn(ReleaseFixture $f) => $f->append('README.md', "[Guide](docs/guides/usage_guide.md)\n"),
                'RP-FILES', 'README.md links to docs/guides/usage_guide.md',
            ],
            'shipped governance' => [
                static fn(ReleaseFixture $f) => $f->replace('.gitattributes', "/AGENTS.md export-ignore\n", ''),
                'RP-DIST', 'holds AGENTS.md',
            ],
            'a lock file' => [
                static fn(ReleaseFixture $f) => $f->write('composer.lock', "{}\n"),
                'RP-DIST', 'holds composer.lock',
            ],
            'an environment file' => [
                static fn(ReleaseFixture $f) => $f->write('examples/.env', "PASSWORD=x\n"),
                'RP-DIST', 'holds examples/.env',
            ],
            'a private key' => [
                static fn(ReleaseFixture $f) => $f->write('examples/key.txt', '-----BEGIN ' . "PRIVATE KEY-----\n"),
                'RP-DIST', 'examples/key.txt',
            ],
            'a PGP private key' => [
                static fn(ReleaseFixture $f) => $f->write('examples/signing.txt', '-----BEGIN PGP ' . "PRIVATE KEY BLOCK-----\n"),
                'RP-DIST', 'private key in examples/signing.txt',
            ],
            'a PuTTY private key' => [
                static fn(ReleaseFixture $f) => $f->write('examples/putty.txt', 'PuTTY-User-Key-' . "File-3: ssh-ed25519\n"),
                'RP-DIST', 'private key in examples/putty.txt',
            ],
            'a link' => [
                static function (ReleaseFixture $f): void {
                    symlink('01-first.php', $f->path('examples/latest.php'));
                },
                'RP-DIST', 'holds the link examples/latest.php',
            ],
            'bytes the archive changes' => [
                static function (ReleaseFixture $f): void {
                    $f->append('.gitattributes', "/llms.txt export-subst\n");
                    $f->append('llms.txt', "\$Format:%H\$\n");
                },
                'RP-DIST', 'git-archive changes llms.txt',
            ],
            'the target nowhere in the README' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', $f->target, '9.9.9'),
                'RP-ID-TARGET', 'README.md does not name',
            ],
            'only a longer version in the README' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', $f->target, $f->target . '0'),
                'RP-ID-TARGET', 'README.md does not name',
            ],
            'the target only in a code block of the README' => [
                static fn(ReleaseFixture $f) => $f->write('README.md', "# Exchange Rates\n\n```bash\ncomposer require " . ReleaseFixture::PACKAGE . ":{$f->target}\n```\n"),
                'RP-ID-TARGET', 'outside code blocks',
            ],
            'the target only in a fence of a list item' => [
                static fn(ReleaseFixture $f) => $f->write('README.md', "# Exchange Rates\n\n- Install:\n\n    ```bash\n    composer require " . ReleaseFixture::PACKAGE . ":{$f->target}\n    ```\n"),
                'RP-ID-TARGET', 'outside code blocks',
            ],
            'the target only in a fence beside a list marker' => [
                static fn(ReleaseFixture $f) => $f->write('README.md', "# Exchange Rates\n\n- ```bash\n  composer require " . ReleaseFixture::PACKAGE . ":{$f->target}\n  ```\n"),
                'RP-ID-TARGET', 'outside code blocks',
            ],
            'the target only in a quoted fence' => [
                static fn(ReleaseFixture $f) => $f->write('README.md', "# Exchange Rates\n\n> ```bash\n> composer require " . ReleaseFixture::PACKAGE . ":{$f->target}\n> ```\n"),
                'RP-ID-TARGET', 'outside code blocks',
            ],
            'an install command without the target' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', ':' . $f->target . '`', '`'),
                'RP-INSTALL', 'no composer require',
            ],
            'an install command for another version' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', ':' . $f->target . '`', ':0.9.0`'),
                'RP-INSTALL', 'no composer require',
            ],
            'an install command for a package with a longer name' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', ReleaseFixture::PACKAGE . ':', ReleaseFixture::PACKAGE . '-extra:'),
                'RP-INSTALL', 'no composer require',
            ],
            'an install command inside a comment' => [
                static fn(ReleaseFixture $f) => $f->replace('README.md', 'After publication', '<!-- After publication' . "\n"),
                'RP-INSTALL', 'no composer require',
            ],
            'no section for the target' => [$changelog("# Changelog\n\n## [Unreleased]\n"), 'RP-CL-STRUCT', 'no section'],
            'a dated section' => [
                static fn(ReleaseFixture $f) => $f->replace('CHANGELOG.md', "## [{$f->target}]", "## [{$f->target}] - 2027-01-01"),
                'RP-CL-STRUCT', 'exactly',
            ],
            'a section marked unreleased' => [
                static fn(ReleaseFixture $f) => $f->replace('CHANGELOG.md', "## [{$f->target}]", "## [{$f->target}] — Unreleased"),
                'RP-CL-STRUCT', 'exactly',
            ],
            'two sections for the target' => [
                static fn(ReleaseFixture $f) => $f->append('CHANGELOG.md', "\n## [{$f->target}]\n"),
                'RP-CL-STRUCT', '2 sections',
            ],
            'an older section above the target' => [
                static fn(ReleaseFixture $f) => $f->replace('CHANGELOG.md', "## [{$f->target}]", "## [0.9.0]\n\n## [{$f->target}]"),
                'RP-CL-STRUCT', 'first',
            ],
            'the target section only in an example' => [
                static fn(ReleaseFixture $f) => $f->replace('CHANGELOG.md', "## [{$f->target}]", "```markdown\n## [{$f->target}]\n```"),
                'RP-CL-STRUCT', 'no section',
            ],
            'security with the target only in an example' => [
                static fn(ReleaseFixture $f) => $f->write('SECURITY.md', "No version is published yet.\n\n```text\n{$f->target}\n```\n"),
                'RP-SEC-LIFECYCLE', 'SECURITY.md does not name',
            ],
            'security of a release candidate that names only a line' => [
                static fn(ReleaseFixture $f) => $f->write('SECURITY.md', "The actively supported release line is `1.x`.\n"),
                'RP-SEC-LIFECYCLE', 'SECURITY.md does not name',
            ],
            'security without the target' => [
                static fn(ReleaseFixture $f) => $f->write('SECURITY.md', "No version is published yet.\n"),
                'RP-SEC-LIFECYCLE', 'SECURITY.md does not name',
            ],
        ];
    }

    /** @param \Closure(ReleaseFixture): void $break */
    #[DataProvider('faults')]
    public function testAFaultFailsItsObligation(\Closure $break, string $obligation, string $message): void
    {
        $this->fixture = new ReleaseFixture();
        $break($this->fixture);
        $sha = $this->fixture->commit();

        [$exit, $output] = $this->verify($sha);

        self::assertSame(1, $exit, $output);
        $evidence = $this->evidence();
        self::assertSame('FAIL', $evidence['mechanical']);
        $failed = $this->section($this->section($evidence, 'obligations'), $obligation);
        self::assertSame('FAIL', $failed['mechanical'], $output);
        self::assertStringContainsString($message, implode("\n", array_filter($this->section($failed, 'failures'), 'is_string')), $output);
        self::assertStringContainsString('Release Artifact Verification: FAILED', $output);
    }

    public function testAFileNamedByDigitsOnlyIsAFileLikeAnyOther(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->write('2027', "x\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
        self::assertArrayHasKey('2027', $this->section($this->section($this->section($this->evidence(), 'archives'), 'git-archive'), 'files'));
    }

    /** @return array<string, array{string}> */
    public static function installCommands(): array
    {
        $package = ReleaseFixture::PACKAGE;

        return [
            'in a code block, over two lines'                     => ["```bash\ncomposer require \\\n    {$package}:1.0.0-rc.1\n```"],
            'quoted'                                              => ["`composer require \"{$package}:1.0.0-rc.1\"`"],
            'with a space'                                        => ["`composer require {$package} 1.0.0-rc.1`"],
            'with the short verb, an equals sign and a v'         => ["`composer req {$package}=v1.0.0-rc.1`"],
            'at the end of a sentence'                            => ["Run composer require {$package}:1.0.0-rc.1."],
            'after a code span that holds the start of a comment' => ["A comment starts with `<!--`.\n\n`composer require {$package}:1.0.0-rc.1`"],
        ];
    }

    #[DataProvider('installCommands')]
    public function testAnInstallCommandIsReadAsItIsWritten(string $command): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->write('README.md', "# Exchange Rates 1.0.0-rc.1\n\n{$command}\n\nSee [the guide](docs/guides/USAGE_GUIDE.md).\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
    }

    public function testOnlyCommandsOfThisPackageAreNotedForTheReview(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->append('README.md', "\n`composer require " . ReleaseFixture::PACKAGE . "-extra`\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
        $install = $this->section($this->section($this->evidence(), 'obligations'), 'RP-INSTALL');
        self::assertSame(
            ['README.md: composer require ' . ReleaseFixture::PACKAGE . ':' . $this->fixture->target],
            $this->section($install, 'facts'),
        );
    }

    public function testTheGitSettingsOfTheCallerDoNotChangeWhatIsVerified(): void
    {
        $this->fixture = new ReleaseFixture();
        $sha           = $this->fixture->commit();

        [$exit, $output] = $this->fixture->script(
            'verify-release-artifact.php',
            [$this->fixture->target, $sha, '--repository=' . $this->fixture->repository, '--output=' . $this->fixture->root . '/out'],
            ['GIT_DIR' => $this->fixture->root . '/elsewhere'],
        );

        self::assertSame(0, $exit, $output);
    }

    /** The tests also run from Git hooks, where GIT_DIR names the repository of the package itself. */
    public function testTheFixtureStaysInItsOwnRepositoryWhateverGitDirSays(): void
    {
        $this->fixture = new ReleaseFixture();
        $other         = new ReleaseFixture();
        $head          = $other->commit();
        $exported      = getenv('GIT_DIR');

        try {
            putenv('GIT_DIR=' . $other->path('.git'));
            $this->fixture->commit();
        } finally {
            putenv($exported === false ? 'GIT_DIR' : 'GIT_DIR=' . $exported);
        }

        try {
            self::assertSame($head, $other->head());
        } finally {
            $other->remove();
        }
    }

    /** Library Presentation Standard §14.5: a patch or minor release in a supported line needs no policy change. */
    public function testAStableReleaseWhoseSecurityPolicyNamesItsLinePasses(): void
    {
        $this->fixture = new ReleaseFixture('1.0.1');
        $this->fixture->write('SECURITY.md', "The actively supported release line is `1.x`.\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
    }

    public function testAStableReleaseWhoseSecurityPolicyNamesAnotherLineFails(): void
    {
        $this->fixture = new ReleaseFixture('1.0.1');
        $this->fixture->write('SECURITY.md', "The actively supported release line is `2.x`.\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('SECURITY.md does not name 1.0.1', $output);
    }

    /** The byte 0x85, which is a line break in Latin-1, is inside many characters of UTF-8. */
    public function testCharactersThatHoldTheByteOfALineBreakStayWhole(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->append('SECURITY.md', "\n| 1.x | \u{2705} supported \u{645} |\n");
        $this->fixture->append('CHANGELOG.md', "\n## Notes \u{2705}\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
        self::assertContains("SECURITY.md: | 1.x | \u{2705} supported \u{645} |", $this->facts('RP-SEC-LIFECYCLE'));
        self::assertContains("CHANGELOG.md has the section ## Notes \u{2705}", $this->facts('RP-CL-SEMANTIC'));
    }

    public function testADocumentThatIsNotUtf8CannotBeVerified(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->append('SECURITY.md', "\nSupport: caf\xE9\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(2, $exit, $output);
        self::assertStringContainsString('Cannot verify', $output);
        self::assertFileDoesNotExist($this->outputPath('evidence.json'));
    }

    public function testGitAttributesOfTheCallerDoNotShapeTheArchive(): void
    {
        $this->fixture = new ReleaseFixture();
        $sha           = $this->fixture->commit();
        mkdir($this->fixture->root . '/config/git', 0o700, true);
        file_put_contents($this->fixture->root . '/config/git/attributes', "tests export-ignore\n");

        [$exit, $output] = $this->fixture->script(
            'verify-release-artifact.php',
            [$this->fixture->target, $sha, '--repository=' . $this->fixture->repository, '--output=' . $this->fixture->root . '/out'],
            ['XDG_CONFIG_HOME' => $this->fixture->root . '/config'],
        );

        self::assertSame(0, $exit, $output);
        $archive = $this->section($this->section($this->evidence(), 'archives'), 'git-archive');
        self::assertArrayHasKey('tests/RateTest.php', $this->section($archive, 'files'));
    }

    public function testADeprecationRegistryThatTheReadmeLinksToPasses(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->write('DEPRECATIONS.md', "# Deprecations\n\nRetired in 0.9.0.\n");
        $this->fixture->append('README.md', "\n[Deprecations](DEPRECATIONS.md)\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
        self::assertContains('DEPRECATIONS.md', $this->section($this->evidence(), 'releaseDocuments'));
        self::assertContains('DEPRECATIONS.md also names 0.9.0', $this->facts('RP-ID-TARGET'));
    }

    public function testTheEvidenceNotesWhatTheLeadHasToRead(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->append('README.md', "\nVersion {$this->fixture->target} is published and supported, as 0.9.0 was.\n");
        $this->fixture->append('CHANGELOG.md', "\n## [0.9.0] - 2026-01-01\n\n[0.9.0]: https://example.invalid/0.9.0\n");

        [$exit, $output] = $this->verify($this->fixture->commit());

        // A false claim is for the review to find: the command reports the obligation as pending, never as passed.
        self::assertSame(0, $exit, $output);
        $claim = $this->section($this->section($this->evidence(), 'obligations'), 'RP-NO-FALSE-PUB');
        self::assertNull($claim['mechanical']);
        self::assertSame('PENDING', $claim['semantic']);
        self::assertContains('README.md also names 0.9.0', $this->facts('RP-ID-TARGET'));
        self::assertContains('CHANGELOG.md has the section ## [0.9.0] - 2026-01-01', $this->facts('RP-CL-SEMANTIC'));
        self::assertContains('CHANGELOG.md links [0.9.0]: https://example.invalid/0.9.0', $this->facts('RP-CL-SEMANTIC'));
        self::assertContains(
            "SECURITY.md: Status: {$this->fixture->target} is a release target. Stable support starts after publication.",
            $this->facts('RP-SEC-LIFECYCLE'),
        );
    }

    public function testAHeadingInAnExampleAndACommentIsNotASection(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->append('CHANGELOG.md', "\n~~~text\n## [{$this->fixture->target}]\n~~~\n<!--\n## [{$this->fixture->target}]\n-->\n");
        $this->fixture->replace('CHANGELOG.md', '# Changelog', "# Changelog\n\n## [Unreleased]");

        [$exit, $output] = $this->verify($this->fixture->commit());

        self::assertSame(0, $exit, $output);
    }

    /** @return array<string, array{\Closure(ReleaseFixture, string): list<string>, string}> */
    public static function refusals(): array
    {
        return [
            'a version that is not exact'   => [static fn(ReleaseFixture $f, string $sha) => ['1.0', $sha], 'exact version'],
            'a short SHA'                   => [static fn(ReleaseFixture $f, string $sha) => [$f->target, substr($sha, 0, 12)], 'full 40'],
            'a SHA that is not checked out' => [
                static function (ReleaseFixture $f, string $sha): array {
                    $f->write('llms.txt', "changed\n");
                    $f->commit();

                    return [$f->target, $sha];
                },
                'HEAD',
            ],
            'a tree with local changes'     => [
                static function (ReleaseFixture $f, string $sha): array {
                    $f->write('llms.txt', "changed\n");

                    return [$f->target, $sha];
                },
                'local changes',
            ],
            'a directory that is not the root of a repository' => [
                static fn(ReleaseFixture $f, string $sha) => [$f->target, $sha, '--repository=' . $f->path('src')],
                'not the root of a Git repository',
            ],
            'an output that holds files'    => [
                static function (ReleaseFixture $f, string $sha): array {
                    mkdir($f->root . '/out');
                    file_put_contents($f->root . '/out/old', '');

                    return [$f->target, $sha];
                },
                'empty',
            ],
        ];
    }

    /** @param \Closure(ReleaseFixture, string): list<string> $arguments */
    #[DataProvider('refusals')]
    public function testWhatCannotBeVerifiedIsRefused(\Closure $arguments, string $message): void
    {
        $this->fixture = new ReleaseFixture();
        $sha           = $this->fixture->commit();

        [$exit, $output] = $this->command(...$arguments($this->fixture, $sha));

        self::assertSame(2, $exit, $output);
        self::assertStringContainsString($message, $output);
        self::assertFileDoesNotExist($this->outputPath('evidence.json'));
    }

    /** @return array{int, string} */
    private function verify(string $sha): array
    {
        return $this->command($this->fixture->target, $sha);
    }

    /** @return array{int, string} */
    private function command(string $target, string $sha, string ...$options): array
    {
        return $this->fixture->script('verify-release-artifact.php', [
            $target,
            $sha,
            '--repository=' . $this->fixture->repository,
            '--output=' . $this->fixture->root . '/out',
            ...array_values($options),
        ]);
    }

    /** @return array<mixed> */
    private function facts(string $obligation): array
    {
        return $this->section($this->section($this->section($this->evidence(), 'obligations'), $obligation), 'facts');
    }

    private function outputPath(string $file): string
    {
        return $this->fixture->root . '/out/' . $file;
    }

    /** @return array<mixed> */
    private function evidence(): array
    {
        $evidence = json_decode((string) file_get_contents($this->outputPath('evidence.json')), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($evidence);

        return $evidence;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function section(array $data, string $key): array
    {
        self::assertArrayHasKey($key, $data);
        self::assertIsArray($data[$key]);

        return $data[$key];
    }
}
