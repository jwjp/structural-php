<?php

namespace App\system\Database;

use InvalidArgumentException;

/**
 * Collects the columns, indexes and foreign keys of one table and writes the
 * SQL for a database driver. It never talks to the database; Schema does.
 */
class Table {
    /** @var list<Column> */
    private array $columns = [];

    /** @var list<array{name: string, columns: string, unique: bool}> */
    private array $indexes = [];

    /** @var list<string> */
    private array $foreignKeys = [];

    public function __construct(private readonly string $name) {
        self::assertName($name);
    }

    /** An auto-incrementing primary key. */
    public function id(string $name = 'id'): Column {
        return $this->add(new Column($name, 'id'));
    }

    public function integer(string $name): Column {
        return $this->add(new Column($name, 'integer'));
    }

    public function unsigned(string $name): Column {
        return $this->add(new Column($name, 'unsigned'));
    }

    public function boolean(string $name): Column {
        return $this->add(new Column($name, 'boolean'));
    }

    public function string(string $name, int $length = 191): Column {
        return $this->add(new Column($name, 'string', $length));
    }

    public function text(string $name): Column {
        return $this->add(new Column($name, 'text'));
    }

    public function dateTime(string $name): Column {
        return $this->add(new Column($name, 'dateTime'));
    }

    /** created_at, updated_at and deleted_at, as the sample tables use them. */
    public function timestamps(): void {
        $this->dateTime('created_at')->defaultNow();
        $this->dateTime('updated_at')->nullable();
        $this->dateTime('deleted_at')->nullable();
    }

    /** A column that refers to the id of another table. Rows that are referred to cannot be deleted. */
    public function references(string $column, string $table): Column {
        self::assertName($table);
        $this->foreignKeys[] = "CONSTRAINT fk_{$this->name}_{$table} FOREIGN KEY ({$column}) REFERENCES {$table} (id)"
            . ' ON UPDATE RESTRICT ON DELETE RESTRICT';
        return $this->add(new Column($column, 'reference'));
    }

    public function index(string $name, string ...$columns): void {
        $this->addIndex($name, $columns, false);
    }

    public function unique(string $name, string ...$columns): void {
        $this->addIndex($name, $columns, true);
    }

    /** @return list<string> The statements that create this table. */
    public function toCreateSql(string $driver): array {
        if ($this->columns === []) {
            throw new InvalidArgumentException("Table {$this->name} has no columns.");
        }
        $parts = array_map(static fn (Column $column): string => $column->toSql($driver), $this->columns);
        $after = [];
        foreach ($this->indexes as ['name' => $name, 'columns' => $columns, 'unique' => $unique]) {
            // MySQL declares indexes inside CREATE TABLE; SQLite only has CREATE INDEX.
            if ($driver === 'mysql') {
                $parts[] = ($unique ? 'UNIQUE KEY' : 'INDEX') . " {$name} ({$columns})";
            } else {
                $after[] = 'CREATE ' . ($unique ? 'UNIQUE ' : '') . "INDEX {$name} ON {$this->name} ({$columns})";
            }
        }
        $create = "CREATE TABLE {$this->name} (\n    " . implode(",\n    ", [...$parts, ...$this->foreignKeys]) . "\n)";
        if ($driver === 'mysql') {
            $create .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }
        return [$create, ...$after];
    }

    /** @return list<string> The statements that add these columns to an existing table. */
    public function toAddSql(string $driver): array {
        if ($this->indexes !== [] || $this->foreignKeys !== [] || $this->columns === []) {
            throw new InvalidArgumentException('Only plain columns can be added to an existing table. Write other changes in SQL.');
        }
        return array_map(
            fn (Column $column): string => "ALTER TABLE {$this->name} ADD COLUMN " . $column->toSql($driver),
            $this->columns
        );
    }

    /** Names go into the SQL text, so only plain identifiers are allowed. */
    public static function assertName(string $name): void {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new InvalidArgumentException("Invalid table, column or index name '{$name}'.");
        }
    }

    private function add(Column $column): Column {
        return $this->columns[] = $column;
    }

    /** @param list<string> $columns */
    private function addIndex(string $name, array $columns, bool $unique): void {
        array_map(self::assertName(...), [$name, ...$columns]);
        if ($columns === []) {
            throw new InvalidArgumentException("Index {$name} has no columns.");
        }
        $this->indexes[] = ['name' => $name, 'columns' => implode(', ', $columns), 'unique' => $unique];
    }
}
