<?php

namespace Workshop;

class Pipeline {
    /**
     * @param list<callable(string, callable): string> $layers Outermost first.
     * @param callable(string): string $handler
     */
    public function run(array $layers, callable $handler, string $request): string {
        $next = $handler;
        foreach (array_reverse($layers) as $layer) {
            $next = static fn (string $request): string => $layer($request, $next);
        }
        return $next($request);
    }
}
