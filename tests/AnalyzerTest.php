<?php

namespace Priyank57\WorthIt\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Priyank57\WorthIt\Analyzer;
use Priyank57\WorthIt\Sample;
use Priyank57\WorthIt\Verdict;

class AnalyzerTest extends TestCase
{
    #[DataProvider('verdicts')]
    public function test_it_gives_a_verdict(Verdict $expected, int $requests, float $boot, float $php, float $database, float $waiting, int $models = 0): void
    {
        $samples = array_fill(0, $requests, new Sample('GET /', $boot, $php, $database, $waiting, models: $models));

        [$report] = (new Analyzer(10, 50, 500))->analyze($samples);

        $this->assertSame($expected, $report->verdict);
    }

    public static function verdicts(): array
    {
        return [
            'too few requests' => [Verdict::NotEnoughData, 9, 10, 200, 10, 10],
            'fast' => [Verdict::FastEnough, 10, 10, 20, 10, 10],
            'mostly database' => [Verdict::FixQueries, 10, 10, 20, 100, 10],
            'mostly waiting' => [Verdict::StopWaiting, 10, 10, 20, 10, 100],
            'mostly startup' => [Verdict::TryOctane, 10, 50, 20, 10, 10],
            'mostly PHP, for many models' => [Verdict::LoadLess, 10, 10, 100, 10, 10, 500],
            'mostly database, with many models' => [Verdict::FixQueries, 10, 10, 20, 100, 10, 500],
            'mostly PHP' => [Verdict::ConsiderPorting, 10, 10, 100, 10, 10],
        ];
    }

    public function test_best_cases(): void
    {
        [$report] = (new Analyzer(1, 50, 500))->analyze([new Sample('GET /', 10, 60, 20, 5)]);

        $this->assertSame(95.0, $report->total());
        $this->assertSame(85.0, $report->bestCaseOctane());
        $this->assertSame(25.0, $report->bestCasePorted());
    }

    public function test_slow_requests_after_a_deploy_do_not_change_the_result(): void
    {
        $samples = array_fill(0, 16, new Sample('GET /', 0, 60, 0, 0));
        array_unshift($samples, ...array_fill(0, 4, new Sample('GET /', 900, 60, 0, 0)));

        [$report] = (new Analyzer(10, 50, 500))->analyze($samples);

        $this->assertSame(60.0, $report->total());
        $this->assertSame(20, $report->requests);
    }

    public function test_routes_that_take_the_most_time_overall_come_first(): void
    {
        $reports = (new Analyzer(1, 50, 500))->analyze([
            new Sample('GET /slow-but-rare', 0, 300, 0, 0),
            ...array_fill(0, 10, new Sample('GET /busy', 0, 60, 0, 0)),
        ]);

        $this->assertSame(['GET /busy', 'GET /slow-but-rare'], array_column($reports, 'route'));
    }

    public function test_requests_without_cpu_time_are_left_out(): void
    {
        $this->assertSame([], (new Analyzer(1, 50, 500))->analyze([new Sample('GET /', 0, 0, 0, 60, cpuMeasured: false)]));
    }
}
