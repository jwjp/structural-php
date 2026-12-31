<?php

namespace Workshop;

class Router {
    /** @var list<array{method: string, pattern: string, name: string}> */
    private array $routes = [];

    public function add(string $method, string $path, string $name): void {
        // preg_quote() turns {id} into \{id\}, so that is what to look for.
        $pattern = preg_replace('/\\\\\{(\w+)\\\\\}/', '(?P<$1>[^/]+)', preg_quote($path, '#'));
        $this->routes[] = ['method' => $method, 'pattern' => "#^{$pattern}$#D", 'name' => $name];
    }

    /** @return array{0: string, 1: array<string, string>}|null The name and the values from the path. */
    public function match(string $method, string $path): ?array {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $path, $matches)) {
                return [$route['name'], array_map(rawurldecode(...), array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY))];
            }
        }
        return null;
    }

    /** @return list<string> */
    public function allowed(string $path): array {
        $fitting = array_filter($this->routes, static fn (array $route): bool => preg_match($route['pattern'], $path) === 1);
        return array_values(array_unique(array_column($fitting, 'method')));
    }
}
