<?php

namespace Workshop;

class Pipeline {
    /**
     * @param list<callable(string, callable): string> $layers Outermost first.
     * @param callable(string): string $handler
     */
    public function run(array $layers, callable $handler, string $request): string {
        throw new \LogicException('run() is not written yet.');
    }
}
