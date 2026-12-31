<?php

namespace Workshop;

use Workshop\Ledger\History;

class Migrator {
    /**
     * @param array<string, array{up: callable, down: callable}> $migrations
     * @param History $history all() returns [name => batch]; add($name, $batch) and remove($name) change it.
     */
    public function __construct(private array $migrations, private History $history) {
    }

    /** @return list<string> The names that ran. */
    public function migrate(): array {
        throw new \LogicException('migrate() is not written yet.');
    }

    /** @return list<string> The names that were undone. */
    public function rollback(): array {
        throw new \LogicException('rollback() is not written yet.');
    }
}
