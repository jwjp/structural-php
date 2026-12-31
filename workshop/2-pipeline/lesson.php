<?php

namespace Workshop\Onion;

use Workshop\Pipeline;
use function Workshop\expect;

$handler = static fn (string $request): string => "answer to {$request}";
$wrap = static fn (string $name): \Closure => static fn (string $request, callable $next): string => "{$name}({$next($request)})";

return [
    'title' => 'Middleware pipeline',
    'goal' => 'Wrap a handler in layers that can act before it, after it, or instead of it.',
    'compare' => 'system/Middleware/Pipeline.php',
    'steps' => [
        [
            'title' => 'Without layers',
            'task' => 'run($layers, $handler, $request) calls $handler($request) when $layers is empty and returns its answer. Requests and answers are plain strings here.',
            'hint' => 'One line is enough for now.',
            'check' => static fn () => expect('answer to ping', (new Pipeline())->run([], $handler, 'ping'), 'The answer of the handler'),
        ],
        [
            'title' => 'One layer',
            'task' => 'A layer is a function ($request, $next). $next is a function that takes a request and runs everything further inside.',
            'hint' => 'For one layer, $next is simply the handler.',
            'check' => static fn () => expect('A(answer to ping)', (new Pipeline())->run([$wrap('A')], $handler, 'ping'), 'The layer must be able to change the answer'),
        ],
        [
            'title' => 'Many layers, first one outermost',
            'task' => 'With [A, B, C], A wraps B, B wraps C and C wraps the handler.',
            'hint' => 'Build it from the inside out. Start with $next = $handler, go through array_reverse($layers), and replace $next with a function that calls the layer with the previous $next.',
            'check' => static fn () => expect('A(B(C(answer to ping)))', (new Pipeline())->run([$wrap('A'), $wrap('B'), $wrap('C')], $handler, 'ping'), 'The order of the layers'),
        ],
        [
            'title' => 'Pass changed requests on',
            'task' => 'A layer may call $next with a different request. Everything further inside must see the new one.',
            'hint' => 'The function you build for $next needs a parameter for the request. Do not use the original $request inside it.',
            'check' => static fn () => expect('B(answer to PING)', (new Pipeline())->run([
                static fn (string $request, callable $next): string => $next(strtoupper($request)),
                $wrap('B'),
            ], $handler, 'ping'), 'The changed request must reach the handler'),
        ],
        [
            'title' => 'Stop early, or try again',
            'task' => 'A layer that never calls $next answers by itself, and nothing further inside may run. A layer may also call $next twice, for example to retry.',
            'hint' => 'If you built the layers as nested functions, this already works. If you walk through the list with a counter or array_shift(), calling $next twice skips layers.',
            'check' => static function () use ($wrap): void {
                $runs = 0;
                $count = static function () use (&$runs): string {
                    return 'run ' . ++$runs;
                };
                expect('closed', (new Pipeline())->run([static fn (): string => 'closed', $wrap('B')], $count, 'ping'), 'The first layer answers by itself');
                expect(0, $runs, 'Number of times the handler ran');
                $twice = static fn (string $request, callable $next): string => $next($request) . ', ' . $next($request);
                expect('B(run 1), B(run 2)', (new Pipeline())->run([$twice, $wrap('B')], $count, 'ping'), 'Calling $next twice must run everything inside twice');
            },
        ],
    ],
];
