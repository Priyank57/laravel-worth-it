<?php

namespace Priyank57\WorthIt;

/**
 * Where the time of one request went, in milliseconds.
 */
final readonly class Sample
{
    public function __construct(
        public string $route,
        public float $boot,
        public float $php,
        public float $database,
        public float $waiting,
        public int $queries = 0,
        public int $repeatedQueries = 0,
        public int $models = 0,
        public bool $slowedByTooling = false,
        public bool $cpuMeasured = true,
    ) {}

    public function total(): float
    {
        return $this->boot + $this->php + $this->database + $this->waiting;
    }

    public function toJson(): string
    {
        return json_encode([
            $this->route,
            round($this->boot, 3),
            round($this->php, 3),
            round($this->database, 3),
            round($this->waiting, 3),
            $this->queries,
            $this->repeatedQueries,
            $this->models,
            (int) $this->slowedByTooling,
            (int) $this->cpuMeasured,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);

        if (! is_array($data) || count($data) !== 10 || ! is_string($data[0])) {
            return null;
        }

        return new self(
            $data[0], (float) $data[1], (float) $data[2], (float) $data[3], (float) $data[4],
            (int) $data[5], (int) $data[6], (int) $data[7], (bool) $data[8], (bool) $data[9],
        );
    }
}
