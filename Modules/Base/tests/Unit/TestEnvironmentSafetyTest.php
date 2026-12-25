<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\TestEnvironment;

class TestEnvironmentSafetyTest extends TestCase
{
    public static function unsafeConfigurations(): iterable
    {
        yield 'production environment' => ['app.env', 'production'];

        yield 'production default connection' => ['database.default', 'mysql'];

        yield 'persistent sqlite' => ['database.connections.sqlite.database', '/non-disposable/database.sqlite'];

        yield 'database URL overrides memory' => ['database.connections.sqlite.url', 'sqlite:///non-disposable/database.sqlite'];

        yield 'driver mismatch' => ['database.connections.sqlite.driver', 'mysql'];

        yield 'smtp mail' => ['mail.default', 'smtp'];

        yield 'external queue' => ['queue.default', 'redis'];

        yield 'persistent sessions' => ['session.driver', 'database'];

        yield 'external cache' => ['cache.default', 'redis'];

        yield 'central production connection' => ['tenancy.database.central_connection', 'mysql'];

        yield 'base central production connection' => ['base.central_connection', 'mysql'];

        yield 'shared production geography' => ['base.geography_connection', 'mysql'];
    }

    public function test_disposable_configuration_is_accepted(): void
    {
        TestEnvironment::assertSafe(self::configuration());
        self::assertSame(':memory:', self::configuration()['database']['connections']['sqlite']['database']);
    }

    #[DataProvider('unsafeConfigurations')]
    public function test_unsafe_configuration_is_rejected_before_providers_boot(string $key, mixed $value): void
    {
        $configuration = self::configuration();
        data_set($configuration, $key, $value);
        $this->expectException(RuntimeException::class);
        TestEnvironment::assertSafe($configuration);
    }

    public function test_forked_children_cannot_remove_the_parent_runtime_and_the_owner_still_cleans_up(): void
    {
        $code = 'require ' . var_export(dirname(__DIR__, 4) . '/tests/bootstrap.php', true) . ';' . <<<'PHP'
        $runtime = INSURE360_TEST_RUNTIME;
        file_put_contents($runtime . '/parent-owned-marker', 'preserved');
        $child = pcntl_fork();
        if ($child === -1) {
            throw new RuntimeException('Cannot fork the bootstrap isolation fixture.');
        }
        if ($child === 0) {
            exit(0);
        }
        pcntl_waitpid($child, $status);
        echo json_encode(['runtime' => $runtime, 'child_exit' => pcntl_wexitstatus($status),
            'capture_flag' => ini_get('lerd.devtools_flag'),
            'preserved' => is_file($runtime . '/parent-owned-marker') ? file_get_contents($runtime . '/parent-owned-marker') : null,
        ], JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([PHP_BINARY, '-d', 'pcov.enabled=0', '-r', $code], dirname(__DIR__, 4));
        $process->setTimeout(30)->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(0, $result['child_exit']);
        self::assertSame('preserved', $result['preserved']);
        self::assertTrue(in_array($result['capture_flag'], [false, $result['runtime'] . '/disabled-devtools.flag'], true));
        self::assertDirectoryDoesNotExist($result['runtime']);
        self::assertDirectoryExists(INSURE360_TEST_RUNTIME);
    }

    private static function configuration(): array
    {
        return [
            'app' => ['env' => 'testing'],
            'database' => [
                'default' => 'sqlite',
                'connections' => ['sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'url' => null,
                ]],
            ],
            'mail' => ['default' => 'array'],
            'queue' => ['default' => 'sync'],
            'session' => ['driver' => 'array'],
            'cache' => ['default' => 'array'],
            'tenancy' => ['database' => ['central_connection' => 'sqlite']],
        ];
    }
}
