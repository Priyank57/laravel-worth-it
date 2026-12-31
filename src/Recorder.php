<?php

namespace Priyank57\WorthIt;

/**
 * Follows one request and splits its time into boot, PHP, database and waiting.
 */
class Recorder
{
    protected bool $recording = false;

    protected float $boot = 0;

    protected float $startedAt = 0;

    protected ?float $cpuAtStart = null;

    protected ?float $cpuAtQuery = null;

    protected float $database = 0;

    protected float $databaseCpu = 0;

    protected int $queries = 0;

    protected int $models = 0;

    /** @var array<string, true> */
    protected array $distinctQueries = [];

    public function __construct(protected CpuClock $cpu) {}

    public function start(float $boot = 0): void
    {
        $this->recording = true;
        $this->boot = max(0, $boot);
        $this->database = $this->databaseCpu = 0;
        $this->queries = $this->models = 0;
        $this->distinctQueries = [];
        $this->cpuAtQuery = null;
        $this->cpuAtStart = $this->cpu->now();
        $this->startedAt = $this->milliseconds();
    }

    public function queryStarting(): void
    {
        if ($this->recording) {
            $this->cpuAtQuery = $this->cpu->now();
        }
    }

    public function queryFinished(string $sql, float $time): void
    {
        if (! $this->recording) {
            return;
        }

        $this->queries++;
        $this->distinctQueries[md5($sql)] = true;
        $this->database += $time;

        // SQLite, and the driver of every other database, work inside the PHP
        // process. That CPU time belongs to the database, not to PHP...
        if ($this->cpuAtQuery !== null) {
            $this->databaseCpu += min($time, max(0, $this->cpu->now() - $this->cpuAtQuery));
            $this->cpuAtQuery = null;
        }
    }

    public function modelRetrieved(): void
    {
        $this->models++;
    }

    public function stop(string $route): ?Sample
    {
        if (! $this->recording) {
            return null;
        }

        $wall = $this->milliseconds() - $this->startedAt;
        $cpu = $this->cpu->now();

        $this->recording = false;

        $measured = $cpu !== null && $this->cpuAtStart !== null;
        $database = min($wall, $this->database);
        $php = $measured ? $cpu - $this->cpuAtStart - $this->databaseCpu : 0;
        $php = min($wall - $database, max(0, $php));

        return new Sample(
            route: $route,
            boot: $this->boot,
            php: $php,
            database: $database,
            waiting: max(0, $wall - $database - $php),
            queries: $this->queries,
            repeatedQueries: $this->queries - count($this->distinctQueries),
            models: $this->models,
            slowedByTooling: $this->slowedByTooling(),
            cpuMeasured: $measured,
        );
    }

    public function cancel(): void
    {
        $this->recording = false;
    }

    protected function milliseconds(): float
    {
        return hrtime(true) / 1e6;
    }

    /**
     * Xdebug, or running without OPcache, makes PHP look far slower than it is.
     */
    protected function slowedByTooling(): bool
    {
        $xdebug = extension_loaded('xdebug') && ! in_array(ini_get('xdebug.mode'), ['off', '', false], true);

        return $xdebug || ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL);
    }
}
