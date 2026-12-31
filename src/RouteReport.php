<?php

namespace Priyank57\WorthIt;

/**
 * A typical request to one route. Times are in milliseconds.
 */
final readonly class RouteReport
{
    public function __construct(
        public string $route,
        public int $requests,
        public float $boot,
        public float $php,
        public float $database,
        public float $waiting,
        public int $queries,
        public int $repeatedQueries,
        public int $models,
        public Verdict $verdict,
    ) {}

    public function total(): float
    {
        return $this->boot + $this->php + $this->database + $this->waiting;
    }

    /**
     * The time left if Rust or Go needed no time at all for the work that PHP
     * does now. A real port can't be faster than this.
     */
    public function bestCasePorted(): float
    {
        return $this->database + $this->waiting;
    }

    public function bestCaseOctane(): float
    {
        return $this->total() - $this->boot;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'route' => $this->route,
            'requests' => $this->requests,
            'verdict' => $this->verdict->value,
            'total_ms' => round($this->total(), 1),
            'boot_ms' => round($this->boot, 1),
            'php_ms' => round($this->php, 1),
            'database_ms' => round($this->database, 1),
            'waiting_ms' => round($this->waiting, 1),
            'queries' => $this->queries,
            'repeated_queries' => $this->repeatedQueries,
            'models' => $this->models,
            'best_case_octane_ms' => round($this->bestCaseOctane(), 1),
            'best_case_rust_or_go_ms' => round($this->bestCasePorted(), 1),
        ];
    }
}
