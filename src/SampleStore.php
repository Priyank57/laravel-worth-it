<?php

namespace Priyank57\WorthIt;

class SampleStore
{
    public function __construct(
        protected string $directory,
        protected int $maxFileSize,
    ) {}

    public function add(Sample $sample): void
    {
        if (! is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
            @file_put_contents($this->directory.'/.gitignore', "*\n");
        }

        // Measuring must never break a request, so a full disk or a missing
        // permission is ignored here. The report explains an empty result...
        @file_put_contents($this->file(), $sample->toJson()."\n", FILE_APPEND | LOCK_EX);

        clearstatcache(true, $this->file());

        if (@filesize($this->file()) >= $this->maxFileSize) {
            @rename($this->file(), $this->olderFile());
        }
    }

    /**
     * @return iterable<Sample>
     */
    public function all(): iterable
    {
        foreach ([$this->olderFile(), $this->file()] as $path) {
            if (! is_file($path) || ! $handle = @fopen($path, 'r')) {
                continue;
            }

            while (($line = fgets($handle)) !== false) {
                if ($sample = Sample::fromJson($line)) {
                    yield $sample;
                }
            }

            fclose($handle);
        }
    }

    public function clear(): void
    {
        foreach ([$this->olderFile(), $this->file()] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function directory(): string
    {
        return $this->directory;
    }

    protected function file(): string
    {
        return $this->directory.'/requests.jsonl';
    }

    protected function olderFile(): string
    {
        return $this->directory.'/requests.old.jsonl';
    }
}
