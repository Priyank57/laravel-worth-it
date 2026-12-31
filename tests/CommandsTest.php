<?php

namespace Priyank57\WorthIt\Tests;

use Illuminate\Support\Facades\Artisan;
use Priyank57\WorthIt\Sample;
use Priyank57\WorthIt\SampleStore;

class CommandsTest extends TestCase
{
    private function add(int $times, Sample $sample): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->app->make(SampleStore::class)->add($sample);
        }
    }

    public function test_the_report_explains_each_route(): void
    {
        $this->add(20, new Sample('GET /orders', 5, 15, 170, 0, 42, 38));
        $this->add(20, new Sample('GET /prices/{product}', 20, 160, 20, 0));

        $this->add(20, new Sample('GET /books/{book}', 5, 700, 90, 0, 25, 2, 5110));

        $this->artisan('worth-it')
            ->expectsOutputToContain('Loads 5,110 models.')
            ->expectsOutputToContain('Fix the queries')
            ->expectsOutputToContain('42 queries, 38 of them repeated, so look for an N+1. Even an instant Rust or Go port would still take 170 ms.')
            ->expectsOutputToContain('At the very best, a port could bring 200 ms down to 20 ms.')
            ->expectsOutputToContain('took 76% of the response time across 60 requests')
            ->assertSuccessful();
    }

    public function test_the_report_as_json(): void
    {
        $this->add(20, new Sample('GET /', 20, 160, 20, 0));

        $this->assertSame(0, Artisan::call('worth-it', ['--json' => true]));

        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('consider-porting', $report['routes'][0]['verdict']);
        $this->assertEquals(20, $report['routes'][0]['best_case_rust_or_go_ms']);
        $this->assertEquals(80, $report['summary']['php_percent']);
    }

    public function test_an_empty_report_says_what_to_do(): void
    {
        $this->artisan('worth-it')->expectsOutputToContain('No requests have been measured yet')->assertSuccessful();
    }

    public function test_the_report_warns_about_misleading_measurements(): void
    {
        $this->add(1, new Sample('GET /', 10, 80, 10, 0, slowedByTooling: true));
        $this->add(1, new Sample('GET /', 0, 0, 0, 10, cpuMeasured: false));

        $this->artisan('worth-it')
            ->expectsOutputToContain('Xdebug')
            ->expectsOutputToContain('left out')
            ->assertSuccessful();
    }

    public function test_clearing(): void
    {
        $this->add(1, new Sample('GET /', 10, 80, 10, 0));

        $this->artisan('worth-it:clear')->assertSuccessful();

        $this->assertSame([], $this->samples());
    }

    public function test_the_file_is_rotated_and_damaged_lines_are_skipped(): void
    {
        config(['worth-it.max_file_size' => 200]);
        $this->add(50, new Sample('GET /', 10, 80, 10, 0));
        file_put_contents($this->directory.'/requests.jsonl', "not json\n[1]\n", FILE_APPEND);

        $files = glob($this->directory.'/*.jsonl');
        $this->assertLessThan(600, array_sum(array_map(filesize(...), $files)));
        $this->assertNotEmpty($this->samples());
        $this->assertFileExists($this->directory.'/.gitignore');
    }
}
