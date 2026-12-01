<?php

namespace Tests\Unit;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Tests\GovernmentJobInspectionTestCase;

class GovernmentTestEnvironmentTest extends TestCase
{
    #[DataProvider('lifecycleFailures')]
    public function test_environment_is_restored_after_laravel_cleanup(?string $failure): void
    {
        $originalProcess = getenv('APP_URL');
        $originalEnv = $_ENV;
        $originalServer = $_SERVER;
        $originalHost = getenv('DB_HOST');
        $builderProperty = new ReflectionProperty(Application::class, 'applicationBuilder');
        $originalBuilder = $builderProperty->getValue();

        putenv('APP_URL=http://process.invalid');
        $_ENV['APP_URL'] = 'http://env.invalid';
        $_SERVER['APP_URL'] = null;
        putenv('DB_HOST');
        unset($_ENV['DB_HOST'], $_SERVER['DB_HOST']);

        $probe = new class('test_probe') extends GovernmentJobInspectionTestCase
        {
            public bool $cleanupSawIsolatedEnvironment = false;

            public function test_probe(): void {}

            public function open(?string $failure): void
            {
                $this->afterApplicationCreated(function () use ($failure): void {
                    $this->beforeApplicationDestroyed(function () use ($failure): void {
                        $this->cleanupSawIsolatedEnvironment = getenv('APP_URL') === 'http://localhost'
                            && DB::connection()->getDriverName() === 'sqlite'
                            && DB::connection()->getDatabaseName() === ':memory:';

                        if ($failure === 'cleanup') {
                            throw new RuntimeException('Expected cleanup failure.');
                        }
                    });

                    if ($failure === 'setup') {
                        throw new RuntimeException('Expected setup failure.');
                    }
                });

                parent::setUp();
            }

            public function close(): void
            {
                parent::tearDown();
            }
        };

        try {
            if ($failure === 'bootstrap') {
                $builderProperty->setValue(null, FailingGovernmentBootstrapBuilder::class);
            }

            try {
                $probe->open($failure);
                $this->assertSame('http://localhost', getenv('APP_URL'));
                $this->assertSame('127.0.0.1', getenv('DB_HOST'));
            } catch (RuntimeException $exception) {
                $this->assertContains($failure, ['setup', 'bootstrap']);
                $this->assertSame("Expected {$failure} failure.", $exception->getMessage());
            } finally {
                $builderProperty->setValue(null, $originalBuilder);

                try {
                    $probe->close();
                } catch (RuntimeException $exception) {
                    $this->assertSame('cleanup', $failure);
                    $this->assertSame('Expected cleanup failure.', $exception->getMessage());
                }
            }

            $this->assertSame($failure !== 'bootstrap', $probe->cleanupSawIsolatedEnvironment);
            $this->assertSame('http://process.invalid', getenv('APP_URL'));
            $this->assertSame('http://env.invalid', $_ENV['APP_URL']);
            $this->assertArrayHasKey('APP_URL', $_SERVER);
            $this->assertNull($_SERVER['APP_URL']);
            $this->assertFalse(getenv('DB_HOST'));
            $this->assertArrayNotHasKey('DB_HOST', $_ENV);
            $this->assertArrayNotHasKey('DB_HOST', $_SERVER);
        } finally {
            $builderProperty->setValue(null, $originalBuilder);
            putenv($originalProcess === false ? 'APP_URL' : 'APP_URL='.$originalProcess);
            putenv($originalHost === false ? 'DB_HOST' : 'DB_HOST='.$originalHost);
            $_ENV = $originalEnv;
            $_SERVER = $originalServer;
        }
    }

    public static function lifecycleFailures(): array
    {
        return [
            'normal cleanup' => [null],
            'failed bootstrap' => ['bootstrap'],
            'failed setup' => ['setup'],
            'failed cleanup callback' => ['cleanup'],
        ];
    }
}

class FailingGovernmentBootstrapBuilder extends ApplicationBuilder
{
    public function create()
    {
        $app = parent::create();
        $app->beforeBootstrapping(LoadConfiguration::class, function (): void {
            throw new RuntimeException('Expected bootstrap failure.');
        });

        return $app;
    }
}
