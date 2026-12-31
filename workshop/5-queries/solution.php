<?php

namespace Workshop;

class Query {
    private array $conditions = [];
    private array $values = [];

    public function __construct(private string $table) {
        self::checkName($table);
    }

    public function where(string $column, string $operator, mixed $value): static {
        self::checkName($column);
        if (!in_array($operator, ['=', '!=', '<', '<=', '>', '>='], true)) {
            throw new \InvalidArgumentException("Unknown operator '{$operator}'.");
        }
        return $this->with("{$column} {$operator} ?", [$value]);
    }

    public function whereIn(string $column, array $values): static {
        self::checkName($column);
        $marks = implode(', ', array_fill(0, count($values), '?'));
        return $this->with($values === [] ? '1 = 0' : "{$column} IN ({$marks})", $values);
    }

    public function sql(): string {
        return "SELECT * FROM {$this->table}" . ($this->conditions === [] ? '' : ' WHERE ' . implode(' AND ', $this->conditions));
    }

    /** @return list<mixed> The values for the question marks, in order. */
    public function values(): array {
        return $this->values;
    }

    private function with(string $condition, array $values): static {
        $copy = clone $this;
        $copy->conditions[] = $condition;
        array_push($copy->values, ...array_values($values));
        return $copy;
    }

    private static function checkName(string $name): void {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new \InvalidArgumentException("'{$name}' is not a plain name.");
        }
    }
}
