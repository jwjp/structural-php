<?php

namespace App\system;

use PDO;
use RuntimeException;

abstract class Database {
    protected PDO $pdo;

    /**
     * The container injects the shared PDO connection. Without one, the model
     * connects with the .ini / DB_* settings itself.
     */
    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? self::connect((new Ini())->getAll()['DATABASE'] ?? []);
    }

    /**
     * Opens a PDO connection from DATABASE settings. DB_* environment variables override them.
     *
     * DRIVER is "mysql" or "sqlite". Without it, any MySQL setting means MySQL and
     * no settings at all mean SQLite, so a fresh clone runs without a database server.
     *
     * @param class-string<PDO> $class The PDO class to create; see Debug\TracingPdo.
     */
    public static function connect(mixed $settings, string $class = PDO::class): PDO {
        if (!is_array($settings)) {
            throw new RuntimeException('DATABASE must be a configuration section.');
        }
        $environment = [
            'DRIVER' => 'DB_DRIVER',
            'PATH' => 'DB_PATH',
            'HOST' => 'DB_HOST',
            'PORT' => 'DB_PORT',
            'DBNAME' => 'DB_DATABASE',
            'USERNAME' => 'DB_USERNAME',
            'PASSWORD' => 'DB_PASSWORD',
        ];
        foreach ($environment as $key => $name) {
            $value = getenv($name);
            if ($value !== false) {
                $settings[$key] = $value;
            }
        }
        $isMySql = array_intersect_key($settings, array_flip(['HOST', 'PORT', 'DBNAME', 'USERNAME', 'PASSWORD'])) !== [];
        $driver = $settings['DRIVER'] ?? ($isMySql ? 'mysql' : 'sqlite');
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('The database DRIVER must be mysql or sqlite.');
        }
        if (!in_array($driver, PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException("The PHP extension pdo_{$driver} is not enabled.");
        }
        return $driver === 'mysql' ? self::mysql($settings, $class) : self::sqlite($settings, $class);
    }

    private const OPTIONS = [
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    private static function mysql(array $settings, string $class): PDO {
        $settings += ['HOST' => '127.0.0.1', 'PORT' => '3306'];
        foreach (['HOST', 'DBNAME', 'USERNAME', 'PASSWORD'] as $key) {
            if (!isset($settings[$key]) || !is_string($settings[$key])
                || ($key !== 'PASSWORD' && $settings[$key] === '')) {
                throw new RuntimeException("Database {$key} is required; configure .ini or the DB_* environment variables.");
            }
        }
        $port = filter_var($settings['PORT'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false || preg_match('/[;\x00-\x1f]/', $settings['HOST'] . $settings['DBNAME'])) {
            throw new RuntimeException('The database host, port or name is invalid.');
        }

        $pdo = new $class(
            "mysql:host={$settings['HOST']};port={$port};dbname={$settings['DBNAME']};charset=utf8mb4",
            $settings['USERNAME'],
            $settings['PASSWORD'],
            self::OPTIONS
        );
        // CURRENT_TIMESTAMP is always UTC in SQLite; make MySQL agree, whatever the server's time zone is.
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    private static function sqlite(array $settings, string $class): PDO {
        $path = $settings['PATH'] ?? '.runtime/database.sqlite';
        if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
            throw new RuntimeException('The database PATH is invalid.');
        }
        if ($path !== ':memory:') {
            // Relative paths start at the project root, not at the directory PHP was started from.
            $path = preg_match('#^(/|\\\\|[A-Za-z]:)#', $path) ? $path : dirname(__DIR__) . '/' . $path;
            if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
                throw new RuntimeException('The directory of the SQLite database cannot be created.');
            }
        }
        $pdo = new $class("sqlite:{$path}", null, null, self::OPTIONS);
        // SQLite ignores foreign keys unless asked, and fails at once when another request is writing.
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    }

    public function queryBuilder(): QueryBuilder {
        return new QueryBuilder($this->pdo);
    }
}
