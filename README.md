# Is a rewrite worth it?

Laravel now comes in PHP, Rust and Go. Before you move a route, find out whether that would make it faster.

This package measures your real requests and shows where the time goes: starting Laravel, running PHP, the database, or waiting for something else. Then it tells you, route by route, whether to fix your queries, try Octane, or consider a port to Rust or Go.

![A report with a verdict for each route](art/report.png)

*The report for a demo app. The colored bar shows where the time went.*

## Installation

You need PHP 8.2 to 8.6 and Laravel 12 or 13.

```bash
composer require priyank57/laravel-worth-it
```

That's all. The package starts measuring right away. Use your app for a while, then run:

```bash
php artisan worth-it
```

Measure on a server that is set up like production. Xdebug, or PHP without OPcache, makes PHP look much slower than it is, and the report warns you when it sees either one.

## The verdicts

| Verdict | What it means |
| --- | --- |
| **Already fast** | The route responds within 100 ms, which feels instant. Leave it alone. |
| **Fix the queries** | At least half of the time isn't PHP, and most of that is the database. The report also counts repeated queries, which often point to an N+1 problem. |
| **Stop waiting** | At least half of the time isn't PHP, and most of that is waiting for something else, such as an API, Redis or a file. Cache it, queue it, or make the calls at the same time. |
| **Load less data** | Most of the time is PHP, but the route loads 500 or more Eloquent models. Select or paginate fewer first, because most of the PHP work may go away with them. |
| **Try Octane** | Most of the time is PHP, and starting Laravel takes the larger part. Octane keeps your app in memory, so you can avoid that without a rewrite. |
| **Rust or Go could help** | Most of the time is your own PHP code at work. Profile it first, because a better algorithm may be enough. If not, this route is a good candidate. |
| **Need more requests** | Fewer than 20 requests were measured. |

"At the very best" means that Rust or Go would do all the work of PHP in no time at all. No real port can beat that number, so if it doesn't impress you, don't port the route.

## Configuration

These environment variables cover most needs:

```ini
# Turn measuring off
WORTH_IT_ENABLED=false

# Measure about one request in twenty, for busy servers
WORTH_IT_SAMPLE_RATE=0.05
```

To change the other settings, such as what counts as fast, publish the config file:

```bash
php artisan vendor:publish --tag=worth-it-config
```

## More commands

```bash
# Show more routes (the default is 20)
php artisan worth-it --limit=50

# Get the report as JSON
php artisan worth-it --json

# Delete the measurements, for example after you fixed something
php artisan worth-it:clear
```

## How it works

A middleware compares two clocks for each request: the time that passed, and the time the CPU spent on it. When the CPU was busy, PHP was working. When it wasn't, the request was waiting. Database time comes from Laravel's own query events. It includes the CPU time that SQLite or a database driver uses inside the PHP process, so PHP doesn't get the blame for it.

The report uses the middle half of the requests to each route, so slow requests right after a deploy don't decide the verdict.

The measurements stay on your server, in `storage/worth-it`. They contain timings, query and model counts, and route patterns like `/users/{user}`, never the real URL, input, queries or user. The files use at most about 10 MB.

In our test, measuring added about 0.15 ms to a request.

We checked it on [BookStack](https://github.com/BookStackApp/BookStack) and [Snipe-IT](https://github.com/grokability/snipe-it) with thousands of records. On 13 routes, the total time stayed within 4% of what PHP-FPM reported itself.

A book page in BookStack shows why the verdicts look at more than the clock. With 5,000 pages in the book it took about 720 ms, nearly all of it PHP, which looks like a perfect reason for Rust. The same page in a book with 12 pages took 45 ms. The report says to load less data.

## Good to know

- **It judges response time, not capacity.** Rust and Go can hold many waiting requests open with little memory, while PHP-FPM needs a worker for each one. If you stream AI responses or keep thousands of connections open, a port may help even when this report says that you are only waiting.
- **An overloaded server looks like waiting.** When requests queue up for the CPU, that time is counted as waiting.
- **Some requests are skipped.** Streamed responses, file downloads, pages without a route, and queued jobs aren't measured.
- **Each server keeps its own measurements.** With several servers, the report covers the one you run it on.
- **FrankenPHP is only supported on Linux.** Its CPU times are also a few milliseconds less exact there.

## Testing

```bash
composer test
```

## License

The MIT License. See [LICENSE.md](LICENSE.md).

This is a community package. It isn't affiliated with Laravel.
