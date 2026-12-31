<?php

use App\system\Database;
use App\system\Ini;
use App\system\QueryBuilder;

return [
    'INI reads literal credentials and sections' => static function (): void {
        $path = tempnam(sys_get_temp_dir(), 'structural-ini-');
        try {
            file_put_contents($path, "[DATABASE]\nPASSWORD = \"false\"\nUSERNAME = \"null\"\n");
            $ini = new Ini($path);
            testSame(['PASSWORD' => 'false', 'USERNAME' => 'null'], $ini->get('DATABASE'));
            testSame(['DATABASE' => $ini->get('DATABASE')], $ini->getAll());
            testThrows(fn () => $ini->get('MISSING'), RuntimeException::class);
        } finally {
            unlink($path);
        }
    },
    'missing and malformed explicit configuration reports errors' => static function (): void {
        $path = tempnam(sys_get_temp_dir(), 'structural-ini-');
        try {
            file_put_contents($path, "[broken\n");
            testThrows(fn () => new Ini($path), RuntimeException::class);
        } finally {
            unlink($path);
        }
        testThrows(fn () => new Ini($path), RuntimeException::class);
    },
    'database accepts an injected PDO without reading configuration' => static function (): void {
        $pdo = new class extends PDO {
            public function __construct() {}
        };
        $database = new class($pdo) extends Database {};
        testTrue($database->queryBuilder() instanceof QueryBuilder);
    },
    'connects to SQLite by default and checks the driver' => static function (): void {
        $names = ['DB_DRIVER', 'DB_PATH', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
        $saved = array_combine($names, array_map('getenv', $names));
        array_map('putenv', $names);
        try {
            testThrows(fn () => Database::connect(['DRIVER' => 'oracle']), RuntimeException::class);
            testThrows(fn () => Database::connect(['HOST' => 'localhost']), RuntimeException::class,
                fn ($e) => testTrue(str_contains($e->getMessage(), 'DBNAME'), 'MySQL settings mean MySQL.'));
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                return;
            }
            putenv('DB_PATH=:memory:');
            $pdo = Database::connect([]);
            testSame('sqlite', $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            testSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn());
        } finally {
            foreach ($saved as $name => $value) {
                putenv($value === false ? $name : "{$name}={$value}");
            }
        }
    },
];
