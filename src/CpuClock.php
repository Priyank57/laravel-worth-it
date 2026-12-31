<?php

namespace Priyank57\WorthIt;

class CpuClock
{
    /**
     * The CPU time used so far, in milliseconds, or null when it can't be
     * measured for this request alone.
     */
    public function now(): ?float
    {
        return PHP_ZTS ? $this->thread() : $this->process();
    }

    public function process(): ?float
    {
        $usage = getrusage();

        if ($usage === false) {
            return null;
        }

        return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1e3
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e3;
    }

    /**
     * Threaded servers like FrankenPHP handle several requests in one process,
     * so the CPU time of the process would include other people's requests.
     * Linux keeps the time of each thread, in nanoseconds, in this file.
     */
    public function thread(): ?float
    {
        $stat = @file_get_contents('/proc/thread-self/schedstat');

        return $stat ? (float) strtok($stat, ' ') / 1e6 : null;
    }
}
