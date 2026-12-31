<?php

namespace App\system\Database;

use InvalidArgumentException;
use PDO;

/**
 * Changes tables without writing SQL for one particular database.
 *
 *     $schema = new Schema($pdo);
 *     $schema->create('users', function (Table $table): void {
 *         $table->id();
 *         $table->string('email')->nullable();
 *         $table->unique('uq_users_email', 'email');
 *     });
 *     $schema->addColumns('users', fn (Table $table) => $table->boolean('active')->default(true));
 *     $schema->drop('users');
 *
 * It covers what the sample needs on MySQL and SQLite. Use $pdo->exec() for
 * anything else.
 */
class Schema {
    private readonly string $driver;

    public function __construct(private readonly PDO $pdo) {
        $this->driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($this->driver, ['mysql', 'sqlite'], true)) {
            throw new InvalidArgumentException("The schema builder does not support {$this->driver}.");
        }
    }

    /** @param callable(Table): mixed $define */
    public function create(string $name, callable $define): void {
        $define($table = new Table($name));
        $this->run($table->toCreateSql($this->driver));
    }

    /** @param callable(Table): mixed $define */
    public function addColumns(string $name, callable $define): void {
        $define($table = new Table($name));
        $this->run($table->toAddSql($this->driver));
    }

    public function dropColumn(string $table, string $column): void {
        array_map(Table::assertName(...), [$table, $column]);
        $this->run(["ALTER TABLE {$table} DROP COLUMN {$column}"]);
    }

    public function drop(string $table): void {
        Table::assertName($table);
        $this->run(["DROP TABLE {$table}"]);
    }

    public function has(string $table): bool {
        $statement = $this->pdo->prepare($this->driver === 'sqlite'
            ? "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name"
            : 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
        $statement->execute([':name' => $table]);
        return (int) $statement->fetchColumn() > 0;
    }

    /** @param list<string> $statements */
    private function run(array $statements): void {
        foreach ($statements as $sql) {
            $this->pdo->exec($sql);
        }
    }
}
