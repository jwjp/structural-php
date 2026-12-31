<?php

namespace App\system\Database;

use Closure;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies and reverts migration files in database/migrations.
 *
 * Files are named YYYY_MM_DD_HHMMSS_description.php and run in name order.
 * The `migrations` table records which files ran and in which batch; one
 * `migrate` call is one batch, and `rollback` reverts the latest batch.
 *
 * SQLite can roll back DDL statements (CREATE, ALTER, DROP), so there each
 * migration is one transaction. MySQL commits them immediately: if a migration
 * fails halfway, the runner stops, does not record it and reports which file
 * failed; clean up the partial change by hand. See docs/migrations.md.
 */
class Migrator {
    /** Hashed because MySQL lock names are server-wide and at most 64 characters long. */
    private const LOCK = "MD5(CONCAT(DATABASE(), '.migrations'))";

    private const NAME = '/^\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+$/D';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
        private readonly int $lockSeconds = 10
    ) {
    }

    /**
     * @return list<array{name: string, batch: ?int, ran_at: ?string}> Every migration file, applied or not.
     */
    public function status(): array {
        $this->ensureTable();
        $applied = [];
        foreach ($this->pdo->query('SELECT name, batch, ran_at FROM migrations')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $applied[$row['name']] = $row;
        }

        $status = [];
        foreach ($this->files() as $name => $path) {
            $status[] = [
                'name' => $name,
                'batch' => isset($applied[$name]) ? (int) $applied[$name]['batch'] : null,
                'ran_at' => $applied[$name]['ran_at'] ?? null,
            ];
            unset($applied[$name]);
        }
        foreach ($applied as $name => $row) {
            throw new RuntimeException("Migration {$name} is recorded as applied but its file is missing.");
        }
        return $status;
    }

    /**
     * Runs every pending migration as one new batch.
     *
     * @return list<string> Names of the migrations that ran.
     */
    public function migrate(): array {
        return $this->locked($this->runPending(...));
    }

    /** @return list<string> */
    private function runPending(): array {
        $pending = array_values(array_filter($this->status(), static fn (array $row): bool => $row['batch'] === null));
        if ($pending === []) {
            return [];
        }

        $batch = (int) $this->pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations')->fetchColumn();
        $files = $this->files();
        $ran = [];
        foreach ($pending as $row) {
            $this->run($row['name'], $files[$row['name']], 'up', fn () => $this->pdo
                ->prepare('INSERT INTO migrations (name, batch) VALUES (:name, :batch)')
                ->execute([':name' => $row['name'], ':batch' => $batch]));
            $ran[] = $row['name'];
        }
        return $ran;
    }

    /**
     * Reverts the latest $batches batches, newest migration first.
     *
     * @return list<string> Names of the migrations that were reverted.
     */
    public function rollback(int $batches = 1): array {
        if ($batches < 1) {
            throw new InvalidArgumentException('Roll back at least one batch.');
        }
        return $this->locked(fn (): array => $this->revert($batches));
    }

    /** @return list<string> */
    private function revert(int $batches): array {
        $this->status();
        $statement = $this->pdo->prepare(
            'SELECT name FROM migrations
             WHERE batch > (SELECT COALESCE(MAX(batch), 0) FROM migrations) - :batches
             ORDER BY batch DESC, name DESC'
        );
        $statement->bindValue(':batches', $batches, PDO::PARAM_INT);
        $statement->execute();

        $files = $this->files();
        $reverted = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $this->run($name, $files[$name], 'down', fn () => $this->pdo
                ->prepare('DELETE FROM migrations WHERE name = :name')
                ->execute([':name' => $name]));
            $reverted[] = $name;
        }
        return $reverted;
    }

    /**
     * Writes an example migration file and returns its path. Needs no database connection.
     */
    public static function create(string $directory, string $description, ?int $timestamp = null): string {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($description)), '_');
        if ($slug === '') {
            throw new InvalidArgumentException('Describe the migration, e.g. "create users table".');
        }
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the migrations directory.');
        }
        $path = $directory . '/' . date('Y_m_d_His', $timestamp ?? time()) . "_{$slug}.php";
        if (file_exists($path)) {
            throw new RuntimeException('A migration with this name already exists: ' . basename($path));
        }
        $template = <<<'PHP'
            <?php

            use App\system\Database\Migration;
            use App\system\Database\Schema;
            use App\system\Database\Table;

            return new class implements Migration {
                public function up(PDO $pdo): void {
                    (new Schema($pdo))->create('table_name', static function (Table $table): void {
                        $table->id();
                        $table->timestamps();
                    });
                }

                public function down(PDO $pdo): void {
                    (new Schema($pdo))->drop('table_name');
                }
            };

            PHP;
        file_put_contents($path, $template);
        return $path;
    }

    /** Runs one file and records the result. Where DDL can be rolled back, both succeed or neither does. */
    private function run(string $name, string $path, string $direction, Closure $record): void {
        $migration = (static fn (string $path): mixed => require $path)($path);
        if (!$migration instanceof Migration) {
            throw new RuntimeException("{$name} must return an object implementing " . Migration::class . '.');
        }
        $transaction = $this->driver() === 'sqlite' && $this->pdo->beginTransaction();
        try {
            $migration->{$direction}($this->pdo);
            $record();
            if ($transaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($transaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException("Migration {$name} failed during {$direction}(): " . $exception->getMessage(), 0, $exception);
        }
    }

    /** @return array<string, string> Migration name => file path, sorted by name. */
    private function files(): array {
        $files = [];
        foreach (glob($this->directory . '/*.php') ?: [] as $path) {
            $name = basename($path, '.php');
            if (!preg_match(self::NAME, $name)) {
                throw new RuntimeException("Unexpected migration file name: {$name}.php (use YYYY_MM_DD_HHMMSS_description.php).");
            }
            $files[$name] = $path;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    private function ensureTable(): void {
        $schema = new Schema($this->pdo);
        if ($schema->has('migrations')) {
            return;
        }
        $schema->create('migrations', static function (Table $table): void {
            $table->id();
            $table->string('name');
            $table->unsigned('batch');
            $table->dateTime('ran_at')->defaultNow();
            $table->unique('uq_migrations_name', 'name');
        });
    }

    /** Two deployments must not migrate at once. SQLite needs no lock: it has a single writer. */
    private function locked(Closure $work): array {
        if ($this->driver() !== 'mysql') {
            return $work();
        }
        if ((int) $this->pdo->query('SELECT GET_LOCK(' . self::LOCK . ", {$this->lockSeconds})")->fetchColumn() !== 1) {
            throw new RuntimeException('Another process is migrating this database.');
        }
        try {
            return $work();
        } finally {
            $this->pdo->query('SELECT RELEASE_LOCK(' . self::LOCK . ')')->fetchColumn();
        }
    }

    private function driver(): string {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }
}
