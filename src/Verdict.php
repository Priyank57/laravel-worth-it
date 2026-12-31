<?php

namespace Priyank57\WorthIt;

enum Verdict: string
{
    case NotEnoughData = 'not-enough-data';
    case FastEnough = 'fast-enough';
    case FixQueries = 'fix-queries';
    case StopWaiting = 'stop-waiting';
    case LoadLess = 'load-less';
    case TryOctane = 'try-octane';
    case ConsiderPorting = 'consider-porting';

    public function label(): string
    {
        return match ($this) {
            self::NotEnoughData => 'Need more requests',
            self::FastEnough => 'Already fast',
            self::FixQueries => 'Fix the queries',
            self::StopWaiting => 'Stop waiting',
            self::LoadLess => 'Load less data',
            self::TryOctane => 'Try Octane',
            self::ConsiderPorting => 'Rust or Go could help',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotEnoughData => 'gray',
            self::FastEnough => 'green',
            self::ConsiderPorting => 'red',
            default => 'yellow',
        };
    }
}
