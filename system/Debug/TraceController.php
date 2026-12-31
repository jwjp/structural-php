<?php

namespace App\system\Debug;

use App\system\HttpException;
use App\system\Response;
use App\system\View\View;

/** The pages under /_trace. */
class TraceController {
    /** Span type => [what it means, walkthrough]. */
    public const TYPES = [
        'request' => ['The whole request', 'xray'],
        'middleware' => ['A layer of the onion; everything it wraps is inside', 'middleware'],
        'route' => ['The route table is searched', 'middleware'],
        'service' => ['The container provides an object', 'container'],
        'action' => ['A controller method runs', 'container'],
        'sql' => ['A statement is sent to the database', 'migrations'],
        'template' => ['A template, layout or partial is rendered', 'templates'],
        'compile' => ['A changed template is translated to PHP', 'templates'],
    ];

    public function __construct(private readonly View $view, private readonly TraceStore $store) {
    }

    public function index(): Response {
        $traces = array_map(static fn (array $trace): array => $trace + [
            'time' => $trace['spans'][0]['time'],
            'sql' => count(array_filter($trace['spans'], static fn (array $span): bool => $span['type'] === 'sql')),
        ], $this->store->latest());
        return $this->view->render('index', ['traces' => $traces]);
    }

    public function show(string $id): Response {
        $trace = $this->store->find($id) ?? throw new HttpException(404, 'This trace does not exist. Only the latest ones are kept.');
        $children = [];
        $counts = [];
        foreach ($trace['spans'] as $span) {
            $children[$span['parent'] ?? -1][] = $span;
            $counts[$span['type']] = ($counts[$span['type']] ?? 0) + 1;
        }
        return $this->view->render('show', [
            'trace' => $trace,
            'children' => $children,
            'counts' => $counts,
            'types' => self::TYPES,
            'total' => max($trace['spans'][0]['time'], 0.001),
        ]);
    }
}
