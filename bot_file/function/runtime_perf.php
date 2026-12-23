<?php

function runtime_perf_begin(string $route): void
{
    if (!defined('RUNTIME_PERF') || RUNTIME_PERF !== true || mt_rand(1, 100) !== 1) {
        return;
    }
    $GLOBALS['runtime_perf'] = ['route' => $route, 'started' => hrtime(true), 'calls' => []];
    register_shutdown_function(static function () {
        $trace = $GLOBALS['runtime_perf'];
        $trace['elapsed_ms'] = round((hrtime(true) - $trace['started']) / 1e6, 2);
        unset($trace['started']);
        foreach ($trace['calls'] as &$metric) {
            $metric['ms'] = round($metric['ns'] / 1e6, 2);
            unset($metric['ns']);
        }
        unset($metric);
        error_log('runtime_perf ' . json_encode($trace));
    });
}

function runtime_perf_start(): int
{
    return isset($GLOBALS['runtime_perf']) ? hrtime(true) : 0;
}

function runtime_perf_end(string $component, int $start, int $count = 1): void
{
    if ($start === 0) {
        return;
    }
    $metric = &$GLOBALS['runtime_perf']['calls'][$component];
    $metric['count'] = ($metric['count'] ?? 0) + $count;
    $metric['ns'] = ($metric['ns'] ?? 0) + hrtime(true) - $start;
}
