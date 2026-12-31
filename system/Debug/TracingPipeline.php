<?php

namespace App\system\Debug;

use App\system\Container;
use App\system\Middleware\Middleware;
use App\system\Middleware\Pipeline;
use App\system\Request;
use App\system\Response;
use Closure;
use ReflectionFunction;
use ReflectionMethod;

/** Shows every middleware layer. Whatever a layer wraps is nested inside its span. */
class TracingPipeline extends Pipeline {
    public function __construct(Container $container, private readonly Tracer $tracer) {
        parent::__construct($container);
    }

    protected function enter(string|Middleware|Closure $entry, Request $request, Closure $next): Response {
        $reflection = $entry instanceof Closure ? new ReflectionFunction($entry) : new ReflectionMethod($entry, 'process');
        $label = match (true) {
            $entry instanceof Closure => 'closure',
            is_string($entry) => $entry,
            default => $entry::class,
        };
        $continued = false;
        $inner = function (Request $request) use ($next, &$continued): Response {
            $continued = true;
            return $next($request);
        };
        return $this->tracer->span(
            'middleware',
            $label,
            fn (): Response => parent::enter($entry, $request, $inner),
            ['code' => TracingContainer::location($reflection)],
            static function (Response $response) use (&$continued): array {
                return ['called $next' => $continued ? 'yes' : 'no, it answered by itself', 'status' => $response->status];
            }
        );
    }
}
