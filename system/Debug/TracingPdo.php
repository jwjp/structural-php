<?php

namespace App\system\Debug;

use PDO;
use PDOStatement;

/** Shows every SQL statement. Prepared statements are recorded when they run; see TracingStatement. */
class TracingPdo extends PDO {
    private ?Tracer $tracer = null;

    /** PDO's own constructor connects, so the tracer arrives afterwards. */
    public function trace(Tracer $tracer): static {
        $this->tracer = $tracer;
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [TracingStatement::class, [$tracer]]);
        return $this;
    }

    public function exec(string $statement): int|false {
        return $this->record($statement, fn (): int|false => parent::exec($statement));
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        return $this->record($query, fn (): PDOStatement|false => parent::query($query, $fetchMode, ...$fetchModeArgs));
    }

    public function beginTransaction(): bool {
        return $this->record('BEGIN', fn (): bool => parent::beginTransaction());
    }

    public function commit(): bool {
        return $this->record('COMMIT', fn (): bool => parent::commit());
    }

    public function rollBack(): bool {
        return $this->record('ROLLBACK', fn (): bool => parent::rollBack());
    }

    private function record(string $sql, \Closure $work): mixed {
        return $this->tracer === null ? $work() : $this->tracer->span('sql', $sql, $work);
    }
}
