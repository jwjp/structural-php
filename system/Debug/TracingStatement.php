<?php

namespace App\system\Debug;

use PDO;
use PDOStatement;

/** A prepared statement that records its SQL and bound values each time it is executed. */
class TracingStatement extends PDOStatement {
    /** @var array<int|string, mixed> */
    private array $bound = [];

    /** PDO creates statements itself and requires this constructor not to be public. */
    protected function __construct(private readonly Tracer $tracer) {
    }

    public function bindValue(int|string $param, mixed $value, int $type = PDO::PARAM_STR): bool {
        $this->bound[$param] = $value;
        return parent::bindValue($param, $value, $type);
    }

    public function execute(?array $params = null): bool {
        return $this->tracer->span(
            'sql',
            $this->queryString,
            fn (): bool => parent::execute($params),
            ['values' => $params ?? $this->bound]
        );
    }
}
