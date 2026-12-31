<?php

return [

    /*
     * Turn measuring on or off. It is off while your tests run.
     */
    'enabled' => env('WORTH_IT_ENABLED', env('APP_ENV') !== 'testing'),

    /*
     * The share of requests to measure, from 0 to 1. Lower it on a busy
     * server: 0.05 measures about one request in twenty.
     */
    'sample_rate' => env('WORTH_IT_SAMPLE_RATE', 1.0),

    /*
     * Where the measurements are kept. Only timings and route names are
     * written, never URLs, input or user details.
     */
    'path' => storage_path('worth-it'),

    /*
     * When the file reaches this size it is rotated, and one older file is
     * kept, so the package never uses more than about twice this much disk.
     */
    'max_file_size' => 5 * 1024 * 1024,

    /*
     * Routes with fewer measured requests than this get no verdict.
     */
    'min_requests' => 20,

    /*
     * Routes that respond within this many milliseconds are left alone. People
     * experience a response within about 100 milliseconds as instant.
     */
    'fast_enough' => 100,

    /*
     * A slow route that loads this many Eloquent models should load fewer
     * before anyone thinks about porting it.
     */
    'many_models' => 500,

];
