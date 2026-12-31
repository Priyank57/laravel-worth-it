<?php

namespace Priyank57\WorthIt;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeasureRequest
{
    protected const ATTRIBUTE = 'worth-it.sample';

    public function __construct(
        protected Recorder $recorder,
        protected SampleStore $store,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldMeasure()) {
            return $next($request);
        }

        $this->recorder->start($this->bootTime());

        try {
            $response = $next($request);

            $route = $request->route();

            // Streamed responses do their work after this point, so what we
            // could measure here would say nothing about the route...
            if ($route instanceof Route
                && ! $response instanceof StreamedResponse
                && ! $response instanceof BinaryFileResponse) {
                $request->attributes->set(self::ATTRIBUTE, $this->recorder->stop($this->name($request, $route)));
            }

            return $response;
        } finally {
            $this->recorder->cancel();
        }
    }

    /**
     * Write the sample once the response has been sent.
     */
    public function terminate(Request $request): void
    {
        $sample = $request->attributes->get(self::ATTRIBUTE);

        if ($sample instanceof Sample) {
            $this->store->add($sample);
        }
    }

    protected function shouldMeasure(): bool
    {
        $rate = (float) config('worth-it.sample_rate');

        return config('worth-it.enabled') && ($rate >= 1 || mt_rand() / mt_getrandmax() < $rate);
    }

    /**
     * The time Laravel took to start. Octane keeps the application in memory,
     * so its requests don't pay for this.
     */
    protected function bootTime(): float
    {
        if (isset($_SERVER['LARAVEL_OCTANE']) || ! defined('LARAVEL_START')) {
            return 0;
        }

        return (microtime(true) - LARAVEL_START) * 1e3;
    }

    protected function name(Request $request, Route $route): string
    {
        return $request->method().' '.$route->getDomain().'/'.ltrim($route->uri(), '/');
    }
}
