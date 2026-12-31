<?php

namespace App\system\Debug;

use App\system\Request;
use App\system\Routing\Routes;

/** Shows which routes were compared with the request, in order, until one matched. */
class TracingRoutes extends Routes {
    public function __construct(private readonly Tracer $tracer) {
    }

    public function match(Request $request): array {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $tried = [];
        foreach ($this->all() as $route) {
            $pathMatches = $route->match($request->path()) !== null;
            $tried["{$route->method} {$route->path}"] = match (true) {
                $pathMatches && $route->method === $method => 'match',
                $pathMatches => 'path matches, method does not',
                default => 'no',
            };
            if ($pathMatches && $route->method === $method) {
                break;
            }
        }
        return $this->tracer->span(
            'route',
            "{$request->method} {$request->path()}",
            fn (): array => parent::match($request),
            ['tried' => $tried],
            static fn (array $match): array => ['name' => $match[0]->getName(), 'parameters' => $match[1]]
        );
    }
}
