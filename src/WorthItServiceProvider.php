<?php

namespace Priyank57\WorthIt;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Priyank57\WorthIt\Commands\ClearCommand;
use Priyank57\WorthIt\Commands\ReportCommand;
use WeakMap;

class WorthItServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/worth-it.php', 'worth-it');

        $this->app->scoped(Recorder::class);

        $this->app->bind(SampleStore::class, fn () => new SampleStore(
            config('worth-it.path'), (int) config('worth-it.max_file_size'),
        ));

        $this->app->bind(Analyzer::class, fn () => new Analyzer(
            (int) config('worth-it.min_requests'), (float) config('worth-it.fast_enough'), (int) config('worth-it.many_models'),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/worth-it.php' => config_path('worth-it.php')], 'worth-it-config');
            $this->commands([ReportCommand::class, ClearCommand::class]);
        }

        if (! config('worth-it.enabled')) {
            return;
        }

        $kernel = $this->app->make(Kernel::class);

        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(MeasureRequest::class);
        }

        $this->listenForQueries();
    }

    /**
     * The recorder is looked up when a query runs, because Octane gives each
     * request a recorder of its own.
     */
    protected function listenForQueries(): void
    {
        $watched = new WeakMap;

        $watch = function (Connection $connection) use ($watched) {
            if (! isset($watched[$connection])) {
                $watched[$connection] = true;
                $connection->beforeExecuting(fn () => app(Recorder::class)->queryStarting());
            }
        };

        // Another package may have opened a connection already...
        if ($this->app->resolved('db')) {
            array_map($watch, $this->app->make('db')->getConnections());
        }

        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $watch($event->connection));
        Event::listen(QueryExecuted::class, fn (QueryExecuted $event) => app(Recorder::class)->queryFinished($event->sql, (float) $event->time));
        Event::listen('eloquent.retrieved: *', fn () => app(Recorder::class)->modelRetrieved());
    }
}
