<?php

namespace Priyank57\WorthIt\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\TestCase;
use Priyank57\WorthIt\CpuClock;

class CpuClockTest extends TestCase
{
    #[RequiresOperatingSystem('Linux')]
    #[DataProvider('clocks')]
    public function test_it_advances_while_working_but_not_while_sleeping(string $clock): void
    {
        $cpu = new CpuClock;

        $start = $cpu->{$clock}();
        usleep(50_000);
        $slept = $cpu->{$clock}() - $start;

        $start = $cpu->{$clock}();
        $until = hrtime(true) + 50e6;
        while (hrtime(true) < $until) {
            hash('sha256', 'work');
        }
        $worked = $cpu->{$clock}() - $start;

        $this->assertLessThan(15, $slept);
        $this->assertGreaterThan(20, $worked);
    }

    public static function clocks(): array
    {
        return ['process' => ['process'], 'thread' => ['thread']];
    }
}
