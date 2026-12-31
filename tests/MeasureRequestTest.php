<?php

namespace Priyank57\WorthIt\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Priyank57\WorthIt\CpuClock;
use RuntimeException;

class MeasureRequestTest extends TestCase
{
    private const SLOW_QUERY = 'with recursive c(x) as (select 1 union all select x + 1 from c where x < 200000) select sum(x) from c';

    public function test_work_done_by_php_counts_as_php(): void
    {
        Route::get('/work', function () {
            $until = hrtime(true) + 40e6;
            while (hrtime(true) < $until) {
                hash('sha256', 'work');
            }
        });

        $this->get('/work')->assertOk();

        [$sample] = $this->samples();
        $this->assertSame('GET /work', $sample->route);
        $this->assertGreaterThan($sample->total() - $sample->boot - $sample->php, $sample->php);
    }

    public function test_sleeping_counts_as_waiting(): void
    {
        Route::get('/wait', fn () => usleep(40_000));

        $this->get('/wait');

        [$sample] = $this->samples();
        $this->assertGreaterThan(30, $sample->waiting);
        $this->assertGreaterThan($sample->php, $sample->waiting);
    }

    /**
     * SQLite runs inside the PHP process, so its work must not be blamed on PHP.
     */
    #[DataProvider('connections')]
    public function test_queries_count_as_database_time_on_every_connection(string $connection): void
    {
        Route::get('/query', function () use ($connection) {
            DB::connection($connection)->select(self::SLOW_QUERY);
        });

        $this->get('/query');

        [$sample] = $this->samples();
        $this->assertSame(1, $sample->queries);
        $this->assertGreaterThan($sample->php + $sample->waiting, $sample->database);
    }

    public static function connections(): array
    {
        return ['default connection' => ['first'], 'another connection' => ['second']];
    }

    public function test_repeated_queries_are_counted(): void
    {
        Route::get('/n-plus-one', function () {
            DB::select('select 0');
            foreach (range(1, 5) as $id) {
                DB::select('select ?', [$id]);
            }
        });

        $this->get('/n-plus-one');

        [$sample] = $this->samples();
        $this->assertSame(6, $sample->queries);
        $this->assertSame(4, $sample->repeatedQueries);
    }

    public function test_loaded_models_are_counted(): void
    {
        Route::get('/models', fn () => User::hydrate([['id' => 1], ['id' => 2]])->count());

        $this->get('/models')->assertSee('2');

        $this->assertSame(2, $this->samples()[0]->models);
    }

    public function test_one_request_does_not_leak_into_the_next(): void
    {
        Route::get('/query', fn () => count(DB::select('select 1')));
        Route::get('/plain', fn () => 'ok');

        $this->get('/query');
        DB::select('select 1');
        $this->get('/plain');

        [$query, $plain] = $this->samples();
        $this->assertSame(1, $query->queries);
        $this->assertSame(0, $plain->queries);
        $this->assertSame(0.0, $plain->database);
    }

    public function test_only_the_route_pattern_is_stored(): void
    {
        Route::get('/users/{user}', fn () => 'ok');
        Route::domain('api.example.com')->get('/ping', fn () => 'ok');

        $this->get('/users/secret-name?token=secret-token');
        $this->get('http://api.example.com/ping');

        $this->assertSame('GET /users/{user}', $this->samples()[0]->route);
        $this->assertSame('GET api.example.com/ping', $this->samples()[1]->route);
        $this->assertStringNotContainsString('secret', file_get_contents($this->directory.'/requests.jsonl'));
    }

    public function test_failing_routes_are_measured_and_still_fail(): void
    {
        Route::get('/fail', fn () => throw new RuntimeException('Oops'));

        $this->get('/fail')->assertStatus(500);

        $this->assertCount(1, $this->samples());
    }

    public function test_unknown_pages_and_streams_are_skipped(): void
    {
        Route::get('/stream', fn () => response()->stream(fn () => print 'ok'));

        $this->get('/missing')->assertNotFound();
        $this->get('/stream')->assertOk();

        $this->assertSame([], $this->samples());
    }

    public function test_nothing_is_measured_when_disabled_or_not_sampled(): void
    {
        Route::get('/plain', fn () => 'ok');

        config(['worth-it.sample_rate' => 0]);
        $this->get('/plain')->assertOk();

        config(['worth-it.sample_rate' => 1, 'worth-it.enabled' => false]);
        $this->get('/plain')->assertOk();

        $this->assertSame([], $this->samples());
    }

    public function test_requests_survive_a_directory_that_cannot_be_written(): void
    {
        file_put_contents($this->directory, 'a file, not a directory');
        Route::get('/plain', fn () => 'ok');

        $this->get('/plain')->assertOk();

        unlink($this->directory);
    }

    public function test_requests_are_marked_when_cpu_time_is_not_available(): void
    {
        $this->app->bind(CpuClock::class, fn () => new class extends CpuClock
        {
            public function now(): ?float
            {
                return null;
            }
        });
        Route::get('/query', fn () => count(DB::select('select 1')));

        $this->get('/query')->assertOk();

        $this->assertFalse($this->samples()[0]->cpuMeasured);
    }

    public function test_octane_requests_have_no_startup_time(): void
    {
        if (! defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        Route::get('/plain', fn () => 'ok');

        $this->get('/plain');
        $_SERVER['LARAVEL_OCTANE'] = 1;

        try {
            $this->get('/plain');
        } finally {
            unset($_SERVER['LARAVEL_OCTANE']);
        }

        [$normal, $octane] = $this->samples();
        $this->assertGreaterThan(0, $normal->boot);
        $this->assertSame(0.0, $octane->boot);
    }
}
