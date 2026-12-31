<?php

namespace Priyank57\WorthIt\Tests;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Orchestra;
use Priyank57\WorthIt\Sample;
use Priyank57\WorthIt\SampleStore;
use Priyank57\WorthIt\WorthItServiceProvider;

abstract class TestCase extends Orchestra
{
    protected string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/worth-it-'.bin2hex(random_bytes(6));

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->directory);
    }

    protected function getPackageProviders($app): array
    {
        return [WorthItServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('worth-it.enabled', true);
        $app['config']->set('worth-it.path', $this->directory);
        $app['config']->set('database.default', 'first');

        foreach (['first', 'second'] as $connection) {
            $app['config']->set("database.connections.{$connection}", ['driver' => 'sqlite', 'database' => ':memory:']);
        }
    }

    /**
     * @return list<Sample>
     */
    protected function samples(): array
    {
        return iterator_to_array($this->app->make(SampleStore::class)->all(), false);
    }
}
