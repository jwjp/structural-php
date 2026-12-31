<?php

namespace Workshop;

class Router {
    public function add(string $method, string $path, string $name): void {
        throw new \LogicException('add() is not written yet.');
    }

    /** @return array{0: string, 1: array<string, string>}|null The name and the values from the path. */
    public function match(string $method, string $path): ?array {
        throw new \LogicException('match() is not written yet.');
    }
}
