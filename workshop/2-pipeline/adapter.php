<?php

namespace App\system\Middleware;

use App\system\Container;
use App\system\Request;
use App\system\Response;
use Closure;
use LogicException;

/**
 * The framework's pipeline on top of yours.
 *
 * In the lesson, requests and answers are strings. So this class works like a
 * cloakroom: your pipeline passes tickets around, and the real objects are
 * fetched when a layer runs.
 */
class Pipeline {
    /** @var array<string, Request|Response> */
    private array $cloakroom = [];

    public function __construct(protected readonly Container $container) {
    }

    /** @param list<string|Middleware|Closure> $middleware */
    public function process(Request $request, array $middleware, Closure $handler): Response {
        $layers = array_map(fn (string|Middleware|Closure $entry): Closure => fn (string $ticket, callable $next): string => $this->ticket(
            $this->enter($entry, $this->object($ticket), fn (Request $request): Response => $this->object($next($this->ticket($request))))
        ), $middleware);
        return $this->object((new \Workshop\Pipeline())->run(
            $layers,
            fn (string $ticket): string => $this->ticket($handler($this->object($ticket))),
            $this->ticket($request)
        ));
    }

    /** Runs one layer. $next is everything inside it. */
    protected function enter(string|Middleware|Closure $entry, Request $request, Closure $next): Response {
        $layer = is_string($entry) ? $this->container->get($entry) : $entry;
        return $layer instanceof Middleware ? $layer->process($request, $next) : $layer($request, $next);
    }

    private function ticket(Request|Response $object): string {
        $ticket = ($object instanceof Request ? 'request ' : 'answer ') . (count($this->cloakroom) + 1);
        $this->cloakroom[$ticket] = $object;
        return $ticket;
    }

    private function object(string $ticket): Request|Response {
        return $this->cloakroom[$ticket] ?? throw new LogicException("Your pipeline passed on '{$ticket}', which is neither a request nor an answer it received.");
    }
}
