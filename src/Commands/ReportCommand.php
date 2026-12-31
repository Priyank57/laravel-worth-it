<?php

namespace Priyank57\WorthIt\Commands;

use Illuminate\Console\Command;
use Priyank57\WorthIt\Analyzer;
use Priyank57\WorthIt\RouteReport;
use Priyank57\WorthIt\SampleStore;
use Priyank57\WorthIt\Verdict;
use Symfony\Component\Console\Formatter\OutputFormatter;

class ReportCommand extends Command
{
    protected $signature = 'worth-it
                            {--limit=20 : The number of routes to show}
                            {--json : Print the report as JSON}';

    protected $description = 'Show whether Rust, Go or Octane would make your routes faster';

    protected const COLORS = ['boot' => 'magenta', 'php' => 'blue', 'database' => 'yellow', 'waiting' => 'gray'];

    public function handle(SampleStore $store, Analyzer $analyzer): int
    {
        $slowed = $unmeasured = 0;

        $samples = (function () use ($store, &$slowed, &$unmeasured) {
            foreach ($store->all() as $sample) {
                $slowed += (int) $sample->slowedByTooling;
                $unmeasured += (int) ! $sample->cpuMeasured;

                yield $sample;
            }
        })();

        $routes = $analyzer->analyze($samples);
        $summary = $this->summarize($routes);

        if ($this->option('json')) {
            $this->line(json_encode([
                'summary' => $summary,
                'slowed_by_tooling' => $slowed,
                'without_cpu_time' => $unmeasured,
                'routes' => array_map(fn (RouteReport $route) => $route->toArray(), $routes),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        if ($unmeasured > 0) {
            $this->components->warn("{$unmeasured} requests were left out because CPU time can't be measured on this server. Threaded PHP, such as FrankenPHP, only supports it on Linux.");
        }

        if ($routes === []) {
            $this->components->info('No requests have been measured yet. Use your app for a while, then run this command again.');
            $this->line('  If this stays empty, check that WORTH_IT_ENABLED is on and that your web server may write to '.OutputFormatter::escape($store->directory()).'.');

            return self::SUCCESS;
        }

        if ($slowed > 0) {
            $this->components->warn("{$slowed} requests ran with Xdebug on or OPcache off, which makes PHP look slower than it is. Measure without them, then run worth-it:clear to drop the old requests.");
        }

        $this->newLine();
        $this->line('  '.implode('   ', array_map(
            fn (string $part, string $color) => "<fg={$color}>■</> ".$this->name($part),
            array_keys(self::COLORS), self::COLORS,
        )));
        $this->newLine();

        foreach (array_slice($routes, 0, max(1, (int) $this->option('limit'))) as $route) {
            $this->renderRoute($route);
        }

        $this->renderSummary($summary);

        return self::SUCCESS;
    }

    protected function renderRoute(RouteReport $route): void
    {
        $verdict = "<fg={$route->verdict->color()};options=bold>{$route->verdict->label()}</>";

        $this->components->twoColumnDetail(
            '<options=bold>'.OutputFormatter::escape($route->route).'</>',
            $this->ms($route->total()).'  '.$verdict,
        );
        $this->line('  '.$this->bar($route));
        $this->line('  <fg=gray>'.$this->advice($route).'</>');
        $this->newLine();
    }

    protected function bar(RouteReport $route, int $width = 40): string
    {
        $bar = '';
        $sum = 0;
        $drawn = 0;

        // Rounding the running total, not each part, keeps every bar the same width...
        foreach (self::COLORS as $part => $color) {
            $sum += $route->{$part};
            $end = $route->total() > 0 ? (int) round($sum / $route->total() * $width) : 0;
            $bar .= "<fg={$color}>".str_repeat('█', $end - $drawn).'</>';
            $drawn = $end;
        }

        $parts = array_map(
            fn (string $part) => $this->name($part).' '.$this->ms($route->{$part}),
            array_keys(self::COLORS),
        );

        return $bar.'  '.implode(', ', $parts);
    }

    protected function advice(RouteReport $route): string
    {
        $total = $this->ms($route->total());
        $ported = $route->bestCasePorted() < 1 ? 'under 1 ms' : $this->ms($route->bestCasePorted());

        return match ($route->verdict) {
            Verdict::NotEnoughData => "Only {$route->requests} measured so far, which is too few to judge.",
            Verdict::FastEnough => 'Leave this route alone.',
            Verdict::FixQueries => $this->queries($route)." Even an instant Rust or Go port would still take {$ported}.",
            Verdict::StopWaiting => "Cache, queue or parallelize the slow calls. Even an instant Rust or Go port would still take {$ported}.",
            Verdict::LoadLess => 'Loads '.number_format($route->models).' models. PHP is busy with those, so select or paginate fewer before you think about a port.',
            Verdict::TryOctane => "Mostly Laravel starting up. Octane could bring {$total} down to about {$this->ms($route->bestCaseOctane())} with no rewrite.",
            Verdict::ConsiderPorting => "Mostly PHP at work. Profile it first. At the very best, a port could bring {$total} down to {$ported}.",
        };
    }

    protected function queries(RouteReport $route): string
    {
        $queries = $route->queries === 1 ? '1 query' : "{$route->queries} queries";

        return $route->repeatedQueries > 0
            ? "{$queries}, {$route->repeatedQueries} of them repeated, so look for an N+1."
            : "{$queries}. Look for a missing index or a heavy query.";
    }

    /**
     * @param  list<RouteReport>  $routes
     * @return array<string, float|int>
     */
    protected function summarize(array $routes): array
    {
        $time = ['boot' => 0.0, 'php' => 0.0, 'database' => 0.0, 'waiting' => 0.0];

        foreach ($routes as $route) {
            foreach ($time as $part => $_) {
                $time[$part] += $route->{$part} * $route->requests;
            }
        }

        $total = array_sum($time) ?: 1;

        return [
            'requests' => array_sum(array_map(fn (RouteReport $route) => $route->requests, $routes)),
            ...array_combine(
                array_map(fn (string $part) => "{$part}_percent", array_keys($time)),
                array_map(fn (float $part) => round($part / $total * 100, 1), array_values($time)),
            ),
        ];
    }

    /**
     * @param  array<string, float|int>  $summary
     */
    protected function renderSummary(array $summary): void
    {
        $ours = round($summary['boot_percent'] + $summary['php_percent']);

        $this->components->info("PHP and Laravel's startup took {$ours}% of the response time across {$summary['requests']} requests.");
        $this->line('  That is the most a full rewrite in any language could save.'
            .($summary['boot_percent'] > 0 ? " Octane could save up to {$summary['boot_percent']}%." : ''));
        $this->newLine();
    }

    protected function name(string $part): string
    {
        return ['boot' => 'Startup', 'php' => 'PHP', 'database' => 'Database', 'waiting' => 'Waiting'][$part];
    }

    protected function ms(float $milliseconds): string
    {
        return ($milliseconds < 10 ? round($milliseconds, 1) : round($milliseconds)).' ms';
    }
}
