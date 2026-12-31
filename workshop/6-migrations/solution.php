<?php

namespace Workshop;

use Workshop\Ledger\History;

class Migrator {
    public function __construct(private array $migrations, private History $history) {
        ksort($this->migrations, SORT_STRING);
    }

    /** @return list<string> The names that ran. */
    public function migrate(): array {
        $done = $this->recorded();
        $batch = max([0, ...array_values($done)]) + 1;
        $ran = [];
        foreach (array_diff_key($this->migrations, $done) as $name => $migration) {
            ($migration['up'])();
            $this->history->add($name, $batch);
            $ran[] = $name;
        }
        return $ran;
    }

    /** @return list<string> The names that were undone. */
    public function rollback(): array {
        $done = $this->recorded();
        $names = array_keys($done, max([0, ...array_values($done)]), true);
        rsort($names, SORT_STRING);
        foreach ($names as $name) {
            ($this->migrations[$name]['down'])();
            $this->history->remove($name);
        }
        return $names;
    }

    /** @return array<string, int> */
    private function recorded(): array {
        $done = $this->history->all();
        $missing = array_keys(array_diff_key($done, $this->migrations));
        if ($missing !== []) {
            throw new \RuntimeException('These migrations ran but are missing: ' . implode(', ', $missing));
        }
        return $done;
    }
}
