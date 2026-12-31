<?php

namespace Workshop;

class Query {
    public function __construct(private string $table) {
    }

    public function sql(): string {
        throw new \LogicException('sql() is not written yet.');
    }

    /** @return list<mixed> The values for the question marks, in order. */
    public function values(): array {
        throw new \LogicException('values() is not written yet.');
    }
}
