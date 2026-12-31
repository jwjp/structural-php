<?php

namespace App\system\Database;

use InvalidArgumentException;

/**
 * One column of a Table. The modifiers return the column, so they chain:
 *
 *     $table->string('email', 191)->nullable();
 */
class Column {
    private const TYPES = [
        'mysql' => [
            'id' => 'BIGINT UNSIGNED', 'reference' => 'BIGINT UNSIGNED', 'integer' => 'INT', 'unsigned' => 'INT UNSIGNED',
            'boolean' => 'TINYINT(1)', 'string' => 'VARCHAR(%d)', 'text' => 'TEXT', 'dateTime' => 'DATETIME',
        ],
        // SQLite stores by affinity: it accepts VARCHAR(150) but does not enforce the length.
        'sqlite' => [
            'id' => 'INTEGER', 'reference' => 'INTEGER', 'integer' => 'INTEGER', 'unsigned' => 'INTEGER',
            'boolean' => 'INTEGER', 'string' => 'VARCHAR(%d)', 'text' => 'TEXT', 'dateTime' => 'DATETIME',
        ],
    ];

    private bool $nullable = false;
    private bool|int|string|null $default = null;
    private bool $defaultsToNow = false;

    public function __construct(
        public readonly string $name,
        private readonly string $type,
        private readonly int $length = 0
    ) {
        Table::assertName($name);
    }

    public function nullable(): static {
        $this->nullable = true;
        return $this;
    }

    public function default(bool|int|string $value): static {
        $this->default = $value;
        return $this;
    }

    public function defaultNow(): static {
        $this->defaultsToNow = true;
        return $this;
    }

    public function toSql(string $driver): string {
        $sql = $this->name . ' ' . sprintf(self::TYPES[$driver][$this->type], $this->length);
        if ($this->type === 'id') {
            return $sql . ($driver === 'sqlite' ? ' PRIMARY KEY AUTOINCREMENT' : ' NOT NULL AUTO_INCREMENT PRIMARY KEY');
        }
        $sql .= $this->nullable ? ' NULL' : ' NOT NULL';
        return $sql . match (true) {
            $this->defaultsToNow => ' DEFAULT CURRENT_TIMESTAMP',
            is_string($this->default) => ' DEFAULT ' . self::quote($this->default),
            $this->default !== null => ' DEFAULT ' . (int) $this->default,
            default => '',
        };
    }

    /** DDL cannot use bound parameters, so only text that needs no escaping is accepted. */
    private static function quote(string $value): string {
        if (preg_match('/[\'\\\\\x00-\x1f]/', $value)) {
            throw new InvalidArgumentException('Default values cannot contain quotes, backslashes or control characters.');
        }
        return "'{$value}'";
    }
}
