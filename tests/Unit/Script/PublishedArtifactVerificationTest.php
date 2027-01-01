<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Script;

use Maatify\ExchangeRates\Tests\Support\ReleaseFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs scripts/verify-published-artifact.php against a Composer channel on disk that serves the fixture package,
 * with the evidence that scripts/verify-release-artifact.php left for the same tree. Nothing uses the network.
 */
final class PublishedArtifactVerificationTest extends TestCase
{
    /** @var array<string, ReleaseFixture> one qualified fixture per target, which each test copies */
    private static array $qualified = [];

    private ReleaseFixture $fixture;
    private string $sha;

    protected function tearDown(): void
    {
        $this->fixture->remove();
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$qualified as $fixture) {
            $fixture->remove();
        }
        self::$qualified = [];
    }

    private static function qualified(string $target): ReleaseFixture
    {
        if (! isset(self::$qualified[$target])) {
            $fixture = new ReleaseFixture($target);
            [$exit, $output] = $fixture->script('verify-release-artifact.php', [
                $target, $fixture->commit(), '--repository=' . $fixture->repository, '--output=' . $fixture->root . '/qualified',
            ]);
            self::assertSame(0, $exit, $output);
            self::$qualified[$target] = $fixture;
        }

        return self::$qualified[$target];
    }

    /** A fixture qualified for $target, tagged and served. */
    private function publish(string $target = '1.0.0-rc.1'): void
    {
        $this->fixture = self::qualified($target)->copy();
        $this->tagAndServe();
    }

    private function tagAndServe(): void
    {
        $this->sha = $this->fixture->head();
        $this->fixture->git('tag', 'v' . $this->fixture->target, $this->sha);
        $this->fixture->channel($this->sha);
    }

    /** Qualifies the fixture of the test again, after $change. */
    private function requalify(\Closure $change): void
    {
        $change($this->fixture);
        [$exit, $output] = $this->fixture->script('verify-release-artifact.php', [
            $this->fixture->target, $this->fixture->commit(), '--repository=' . $this->fixture->repository, '--output=' . $this->fixture->root . '/again',
        ]);
        self::assertSame(0, $exit, $output);
    }

    /** @return array<string, string> the options of a run, each as "--name=value" */
    private function options(): array
    {
        $evidence = $this->fixture->root . '/qualified/evidence.json';

        return [
            'evidence'        => $evidence,
            'evidence-sha256' => (string) hash_file('sha256', $evidence),
            'acceptance'      => 'work-record-1',
            'channel'         => 'file://' . $this->fixture->root . '/channel',
            'source'          => 'file://' . $this->fixture->repository,
            'output'          => $this->fixture->root . '/published',
        ];
    }

    /**
     * @param array<string, string> $options
     * @param array<string, string> $environment
     *
     * @return array{int, string}
     */
    private function verify(array $options, array $environment = []): array
    {
        $arguments = [];
        foreach ($options as $name => $value) {
            $arguments[] = "--{$name}={$value}";
        }

        return $this->fixture->script('verify-published-artifact.php', $arguments, $environment);
    }

    /** @return array<mixed> */
    private function published(): array
    {
        $result = json_decode((string) file_get_contents($this->fixture->root . '/published/pav.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($result);

        return $result;
    }

    /** @return array<string, array{string}> */
    public static function targets(): array
    {
        return ['a release candidate' => ['1.0.0-rc.1'], 'a stable version' => ['1.2.3']];
    }

    #[DataProvider('targets')]
    public function testThePublishedVersionThatWasQualifiedPasses(string $target): void
    {
        $this->publish($target);

        [$exit, $output] = $this->verify($this->options());

        self::assertSame(0, $exit, $output);
        $result = $this->published();
        self::assertSame('PASS', $result['result']);
        self::assertNull($result['cause']);
        self::assertNull($result['publicationState']);
        self::assertSame($target, $result['version']);
        self::assertSame($this->sha, $result['sha']);
        self::assertSame('dist', $result['installationSource']);
        self::assertSame('dist', $result['preferredInstall']);
        self::assertSame('false', $result['sourceFallback']);
        self::assertIsString($result['composer']);
        self::assertStringContainsString('Composer', $result['composer']);
        self::assertSame($this->sha, $this->section($result, 'dist')['reference']);
        self::assertSame($this->sha, $this->section($result, 'source')['reference']);
        self::assertSame('work-record-1', $result['acceptance']);
        self::assertSame(
            ['repository' => 'file://' . $this->fixture->repository, 'from' => '--source', 'ref' => 'refs/tags/v' . $target, 'commit' => $this->sha],
            $this->section($result, 'tag'),
        );
        self::assertStringContainsString('refs/tags/v' . $target, $output);
        self::assertArrayHasKey('src/Rate.php', $this->section($result, 'files'));
        self::assertIsString($result['installPath']);
        self::assertFileExists($this->fixture->root . '/published/installed.json');
        self::assertFileExists($this->fixture->root . '/published/composer.lock');
        self::assertStringContainsString('Published Artifact Verification: PASS', $output);
        $project = json_decode((string) file_get_contents($this->fixture->root . '/published/composer.json'), true);
        self::assertIsArray($project);
        self::assertSame(
            [['type' => 'composer', 'url' => $this->options()['channel']], ['packagist.org' => false]],
            $this->section($project, 'repositories'),
        );
    }

    public function testTheSourceRepositoryOfTheEvidenceIsReadWithoutAnOption(): void
    {
        $this->publish();
        $source  = 'file://' . $this->fixture->repository;
        $options = $this->changedEvidence('"sourceRepository": "' . ReleaseFixture::SOURCE . '"', '"sourceRepository": "' . $source . '"');
        unset($options['source']);
        $this->fixture->channel($this->sha, change: static function (array $entry) use ($source): array {
            self::assertIsArray($entry['source']);
            $entry['source']['url'] = $source;

            return $entry;
        });

        [$exit, $output] = $this->verify($options);

        self::assertSame(0, $exit, $output);
        $tag = $this->section($this->published(), 'tag');
        self::assertSame($source, $tag['repository']);
        self::assertSame('evidence', $tag['from']);
    }

    /** The command runs Git in the output directory, and the path is one of the directory it was called in. */
    public function testALocalCloneNamedByARelativePathIsReadFromTheDirectoryOfTheCall(): void
    {
        $this->publish();

        [$exit, $output] = $this->verify(['source' => '.'] + $this->options());

        self::assertSame(0, $exit, $output);
    }

    /** CI Workflow Standard §2.6: without a reference, the installed content is what ties it to the commit. */
    public function testAChannelThatExposesNoReferencePassesOnTheContent(): void
    {
        $this->publish();
        $this->fixture->channel($this->sha, change: static function (array $entry): array {
            self::assertIsArray($entry['dist']);
            unset($entry['source'], $entry['dist']['reference']);

            return $entry;
        });

        [$exit, $output] = $this->verify($this->options());

        self::assertSame(0, $exit, $output);
        self::assertNull($this->published()['source']);
    }

    public function testAnExtensionTheVerifyingMachineLacksDoesNotDecideThePublication(): void
    {
        $this->publish();
        $this->fixture->channel($this->sha, change: static function (array $entry): array {
            $entry['require'] = ['php' => '^8.4', 'ext-exchange_rates_none' => '*'];

            return $entry;
        });

        [$exit, $output] = $this->verify($this->options());

        self::assertSame(0, $exit, $output);
        self::assertSame('ext-*', $this->published()['ignoredPlatformRequirements']);
    }

    public function testTheInstallationHasItsOwnHomeAndCache(): void
    {
        $this->publish();
        $log      = $this->fixture->root . '/directories.log';
        $composer = $this->standIn(sprintf(
            'file_put_contents(%s, json_encode([getenv("COMPOSER_HOME"), getenv("COMPOSER_CACHE_DIR")]) . "\n", FILE_APPEND);',
            var_export($log, true),
        ));

        [$exit, $output] = $this->verify(['composer' => $composer] + $this->options(), [
            'COMPOSER_HOME'      => $this->fixture->root . '/home',
            'COMPOSER_CACHE_DIR' => $this->fixture->root . '/cache',
        ]);

        self::assertSame(0, $exit, $output);
        $lines = file($log, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertNotEmpty($lines);
        foreach ($lines as $line) {
            $directories = json_decode($line, true);
            self::assertIsArray($directories);
            self::assertCount(2, $directories);
            foreach ($directories as $directory) {
                self::assertIsString($directory);
                self::assertStringStartsWith(sys_get_temp_dir() . '/exchange-rates-verify-', $directory);
            }
        }
    }

    public function testAnAnnotatedTagAndAnotherSpellingOfTheSourcePass(): void
    {
        $this->publish();
        $this->fixture->git('tag', '--force', '--annotate', '--message=release', 'v' . $this->fixture->target, $this->sha);
        $this->fixture->channel($this->sha, change: static function (array $entry): array {
            self::assertIsArray($entry['source']);
            $entry['source']['url'] = ReleaseFixture::SOURCE . '.git';

            return $entry;
        });

        [$exit, $output] = $this->verify($this->options());

        self::assertSame(0, $exit, $output);
    }

    public function testAFileNamedByDigitsOnlyIsAFileLikeAnyOther(): void
    {
        $this->fixture = self::qualified('1.0.0-rc.1')->copy();
        $this->requalify(static fn(ReleaseFixture $f) => $f->write('2027', "x\n"));
        $this->tagAndServe();
        $evidence = $this->fixture->root . '/again/evidence.json';

        [$exit, $output] = $this->verify(['evidence' => $evidence, 'evidence-sha256' => (string) hash_file('sha256', $evidence)] + $this->options());

        self::assertSame(0, $exit, $output);
        self::assertArrayHasKey('2027', $this->section($this->published(), 'files'));
    }

    public function testTheDistributionThatIsNamedIsTheOneCompared(): void
    {
        $this->fixture = self::qualified('1.0.0-rc.1')->copy();
        // The Composer archive leaves out the tests, and the git archive holds them.
        $this->requalify(static fn(ReleaseFixture $f) => $f->replace('composer.json', '"type": "library",', '"type": "library", "archive": {"exclude": ["/tests"]},'));
        $this->tagAndServe();
        $evidence = $this->fixture->root . '/again/evidence.json';
        $options  = ['evidence' => $evidence, 'evidence-sha256' => (string) hash_file('sha256', $evidence)] + $this->options();

        [$exit, $output] = $this->verify($options);
        self::assertSame(0, $exit, $output);

        [$exit, $output] = $this->verify(['distribution' => 'composer-archive', 'output' => $this->fixture->root . '/compared'] + $options);
        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('holds tests/RateTest.php', $output);
    }

    public function testAnUnknownDistributionIsRefused(): void
    {
        $this->publish();

        [$exit, $output] = $this->verify(['distribution' => 'zip'] + $this->options());

        self::assertSame(2, $exit, $output);
        self::assertStringContainsString('git-archive or composer-archive', $output);
    }

    public function testTheEnvironmentOfTheCallerDoesNotDecideTheInstallation(): void
    {
        $this->publish();
        mkdir($this->fixture->root . '/home');
        file_put_contents($this->fixture->root . '/home/config.json', '{"config": {"preferred-install": "source"}}');

        [$exit, $output] = $this->verify($this->options(), [
            'COMPOSER'      => $this->fixture->root . '/no-such.json',
            'COMPOSER_HOME' => $this->fixture->root . '/home',
        ]);

        self::assertSame(0, $exit, $output);
        self::assertSame('dist', $this->published()['installationSource']);
    }

    /**
     * @return array<string, array{\Closure(self): array<string, string>, ?string, ?string, string}>
     *         the options of the run, then the cause, the publication state and a part of the failure
     */
    public static function failures(): array
    {
        $reserve = static fn(string $field, mixed $value): \Closure => static function (self $t) use ($field, $value): array {
            $t->fixture->channel($t->sha, change: static function (array $entry) use ($field, $value): array {
                [$group, $key] = explode('.', $field);
                self::assertIsArray($entry[$group]);
                $entry[$group][$key] = $value;

                return $entry;
            });

            return $t->options();
        };
        $other = static fn(\Closure $change): \Closure => static function (self $t) use ($change): array {
            $change($t->fixture);
            $t->fixture->channel($t->sha, archived: $t->fixture->commit());

            return $t->options();
        };

        return [
            'another evidence than the accepted one' => [
                static fn(self $t) => ['evidence-sha256' => str_repeat('0', 64)] + $t->options(),
                'undetermined', null, 'does not have the recorded SHA-256',
            ],
            'no evidence' => [
                static fn(self $t) => ['evidence' => $t->fixture->root . '/none.json'] + $t->options(),
                'undetermined', null, 'cannot be read',
            ],
            'evidence of a failed verification' => [
                static fn(self $t) => $t->changedEvidence('"mechanical": "PASS"', '"mechanical": "FAIL"'),
                'undetermined', null, 'mechanical',
            ],
            'evidence without its commit' => [
                static fn(self $t) => $t->changedEvidence('"sha": "' . $t->sha . '"', '"sha": "unknown"'),
                'undetermined', null, 'incomplete',
            ],
            'evidence of another package' => [
                static fn(self $t) => $t->changedEvidence('"package": "maatify/php-exchange-rates"', '"package": "maatify/another"'),
                'undetermined', null, 'another package',
            ],
            'no acceptance' => [
                static fn(self $t) => array_diff_key($t->options(), ['acceptance' => 0]),
                'undetermined', null, 'acceptance',
            ],
            'a tag on other content' => [
                static function (self $t): array {
                    $t->fixture->write('llms.txt', "changed\n");
                    $t->fixture->git('tag', '--force', 'v' . $t->fixture->target, $t->fixture->commit());

                    return $t->options();
                },
                'content', null, 'points to',
            ],
            'no tag' => [
                static function (self $t): array {
                    $t->fixture->git('tag', '--delete', 'v' . $t->fixture->target);

                    return $t->options();
                },
                'undetermined', null, 'has no tag',
            ],
            'other bytes than the qualified ones' => [
                $other(static fn(ReleaseFixture $f) => $f->write('llms.txt', "changed\n")),
                'channel', null, 'differs: llms.txt',
            ],
            'a file too many' => [
                $other(static fn(ReleaseFixture $f) => $f->replace('.gitattributes', "/AGENTS.md export-ignore\n", '')),
                'channel', null, 'holds AGENTS.md',
            ],
            'a file too few' => [
                $other(static fn(ReleaseFixture $f) => $f->delete('llms.txt')),
                'channel', null, 'lacks llms.txt',
            ],
            'another dist reference' => [$reserve('dist.reference', str_repeat('a', 40)), 'channel', null, 'dist reference'],
            'another source reference' => [$reserve('source.reference', str_repeat('a', 40)), 'channel', null, 'source reference'],
            'another source repository' => [$reserve('source.url', 'file:///tmp/elsewhere'), 'channel', null, 'source repository'],
            'only a source' => [
                static fn(self $t) => $t->withSourceOnDisk(static function (array $entry): array {
                    unset($entry['dist']);

                    return $entry;
                }),
                'channel', null, 'no dist',
            ],
            'a dist that cannot be downloaded' => [
                static fn(self $t) => $t->withSourceOnDisk(static function (array $entry): array {
                    self::assertIsArray($entry['dist']);
                    $entry['dist']['url'] = 'file:///tmp/exchange-rates-none.zip';

                    return $entry;
                }),
                'undetermined', 'RE-VERIFY', 'did not install',
            ],
            'a version the channel does not serve' => [
                static function (self $t): array {
                    file_put_contents($t->fixture->root . '/channel/packages.json', '{"packages":{}}');

                    return $t->options();
                },
                'undetermined', 'RE-VERIFY', 'did not install',
            ],
            'installed from source although a dist is there' => [
                static fn(self $t) => ['composer' => $t->composerThatRecords('"installation-source": "dist"', '"installation-source": "source"')] + $t->options(),
                'channel', null, 'installed from source',
            ],
            'another version installed' => [
                static fn(self $t) => ['composer' => $t->composerThatRecords('"version_normalized": "1.0.0.0-RC1"', '"version_normalized": "1.0.0.0-RC2"')] + $t->options(),
                'channel', null, 'installed the version 1.0.0.0-RC2',
            ],
            'a required file that is not there, whatever the evidence lists' => [
                static function (self $t): array {
                    $options = $t->changedEvidence('"llms.txt": "' . hash_file('sha256', $t->fixture->path('llms.txt')) . '",', '');
                    $t->fixture->delete('llms.txt');
                    $t->fixture->channel($t->sha, archived: $t->fixture->commit());

                    return $options;
                },
                'channel', null, 'lacks llms.txt',
            ],
        ];
    }

    /** @param \Closure(self): array<string, string> $arrange */
    #[DataProvider('failures')]
    public function testAnythingElseDoesNotPass(\Closure $arrange, ?string $cause, ?string $publicationState, string $message): void
    {
        $this->publish();
        $options = $arrange($this);

        [$exit, $output] = $this->verify($options);

        self::assertSame(1, $exit, $output);
        $result = $this->published();
        self::assertSame('NOT PASS', $result['result'], $output);
        self::assertSame($cause, $result['cause'], $output);
        self::assertSame($publicationState, $result['publicationState'], $output);
        self::assertStringContainsString($message, implode("\n", array_filter($this->section($result, 'failures'), 'is_string')), $output);
        self::assertStringContainsString('Published Artifact Verification: NOT PASS', $output);
    }

    /** @return array<string, array{string}> */
    public static function programsThatAreNotComposer(): array
    {
        return ['a file that is not there' => [''], 'a program that says nothing' => ['<?php exit(0);']];
    }

    #[DataProvider('programsThatAreNotComposer')]
    public function testWithoutAComposerThereIsNoVerdict(string $program): void
    {
        $this->publish();
        $composer = $this->fixture->root . '/not-composer.php';
        if ($program !== '') {
            file_put_contents($composer, $program);
        }

        [$exit, $output] = $this->verify(['composer' => $composer] + $this->options());

        self::assertSame(2, $exit, $output);
        self::assertStringContainsString('is not a Composer', $output);
        self::assertFileDoesNotExist($this->fixture->root . '/published/pav.json');
    }

    public function testAnUnknownOptionIsRefused(): void
    {
        $this->publish();

        [$exit, $output] = $this->verify(['unknown' => 'x'] + $this->options());

        self::assertSame(2, $exit, $output);
        self::assertStringContainsString('--unknown', $output);
    }

    /**
     * Serves the entry $change makes with the source on disk, so that a run that installs from it, or falls back
     * to it, needs no network.
     *
     * @param \Closure(array<string, mixed>): array<string, mixed> $change
     *
     * @return array<string, string> the options of the run
     */
    private function withSourceOnDisk(\Closure $change): array
    {
        $source = 'file://' . $this->fixture->repository;
        $this->fixture->channel($this->sha, change: static function (array $entry) use ($source, $change): array {
            self::assertIsArray($entry['source']);
            $entry['source']['url'] = $source;

            return $change($entry);
        });

        return $this->options();
    }

    /** @return array<string, string> the options with evidence that says something else, under its own hash */
    private function changedEvidence(string $search, string $replacement): array
    {
        $evidence = $this->fixture->root . '/changed.json';
        $content  = (string) file_get_contents($this->fixture->root . '/qualified/evidence.json');
        self::assertStringContainsString($search, $content);
        file_put_contents($evidence, str_replace($search, $replacement, $content));

        return ['evidence' => $evidence, 'evidence-sha256' => (string) hash_file('sha256', $evidence)] + $this->options();
    }

    /** A stand-in for Composer: runs the real one, then changes what it recorded in installed.json. */
    private function composerThatRecords(string $search, string $replacement): string
    {
        return $this->standIn('', sprintf(
            '$file = "vendor/composer/installed.json"; if ($status === 0 && is_file($file)) { file_put_contents($file, str_replace(%s, %s, file_get_contents($file))); }',
            var_export($search, true),
            var_export($replacement, true),
        ));
    }

    /** A script that runs the real Composer, with PHP code before and after it. */
    private function standIn(string $before, string $after = ''): string
    {
        $stand = $this->fixture->root . '/composer.php';
        $real  = getenv('COMPOSER_BINARY');
        file_put_contents($stand, sprintf(
            <<<'PHP'
                <?php
                $real    = %s;
                $command = $real === null ? ['composer'] : [PHP_BINARY, $real];
                %s
                $process = proc_open([...$command, ...array_slice($argv, 1)], [STDIN, STDOUT, STDERR], $pipes);
                $status  = proc_close($process);
                %s
                exit($status);
                PHP,
            var_export($real === false ? null : $real, true),
            $before,
            $after,
        ));

        return $stand;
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
