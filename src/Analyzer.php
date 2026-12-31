<?php

namespace Priyank57\WorthIt;

class Analyzer
{
    public function __construct(
        protected int $minRequests,
        protected float $fastEnough,
        protected int $manyModels,
    ) {}

    /**
     * @param  iterable<Sample>  $samples
     * @return list<RouteReport> The routes that take the most time in total come first.
     */
    public function analyze(iterable $samples): array
    {
        $routes = [];

        foreach ($samples as $sample) {
            if ($sample->cpuMeasured) {
                $routes[$sample->route][] = $sample;
            }
        }

        $reports = [];

        foreach ($routes as $route => $group) {
            $reports[] = $this->report($route, $group);
        }

        usort($reports, fn (RouteReport $a, RouteReport $b) => $b->total() * $b->requests <=> $a->total() * $a->requests);

        return $reports;
    }

    /**
     * @param  non-empty-list<Sample>  $samples
     */
    protected function report(string $route, array $samples): RouteReport
    {
        $typical = $this->typical($samples);
        $average = fn (string $part) => array_sum(array_column($typical, $part)) / count($typical);

        $boot = $average('boot');
        $php = $average('php');
        $database = $average('database');
        $waiting = $average('waiting');
        $models = (int) round($average('models'));

        return new RouteReport(
            route: $route,
            requests: count($samples),
            boot: $boot,
            php: $php,
            database: $database,
            waiting: $waiting,
            queries: (int) round($average('queries')),
            repeatedQueries: (int) round($average('repeatedQueries')),
            models: $models,
            verdict: $this->verdict(count($samples), $boot, $php, $database, $waiting, $models),
        );
    }

    /**
     * Use only the middle half. Right after a deploy, the first requests are far
     * slower while caches fill up, and they must not decide the verdict.
     *
     * @param  non-empty-list<Sample>  $samples
     * @return non-empty-list<Sample>
     */
    protected function typical(array $samples): array
    {
        usort($samples, fn (Sample $a, Sample $b) => $a->total() <=> $b->total());

        $cut = intdiv(count($samples), 4);

        return array_slice($samples, $cut, count($samples) - 2 * $cut);
    }

    protected function verdict(int $requests, float $boot, float $php, float $database, float $waiting, int $models): Verdict
    {
        return match (true) {
            $requests < $this->minRequests => Verdict::NotEnoughData,
            $boot + $php + $database + $waiting <= $this->fastEnough => Verdict::FastEnough,
            $database + $waiting >= $boot + $php => $database >= $waiting ? Verdict::FixQueries : Verdict::StopWaiting,
            $boot >= $php => Verdict::TryOctane,
            $models >= $this->manyModels => Verdict::LoadLess,
            default => Verdict::ConsiderPorting,
        };
    }
}
