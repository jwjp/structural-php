<?php

use App\Application;
use App\system\Database\Migrator;
use App\system\Database\Schema;
use App\system\Database\Table;
use App\system\QueryBuilder;
use App\system\Request;

require __DIR__ . '/bootstrap.php';

// The same tests run on SQLite in memory and, with TEST_MYSQL_DSN, on a disposable MySQL database.
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];
$dsn = getenv('TEST_MYSQL_DSN') ?: 'sqlite::memory:';
if ($dsn === 'sqlite::memory:' && !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SKIP database: enable pdo_sqlite, or set TEST_MYSQL_DSN, TEST_MYSQL_USER and TEST_MYSQL_PASSWORD.\n";
    exit(0);
}
$pdo = new PDO($dsn, getenv('TEST_MYSQL_USER') ?: '', getenv('TEST_MYSQL_PASSWORD') ?: '', $options);
$sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
$pdo->exec($sqlite ? 'PRAGMA foreign_keys = ON' : "SET time_zone = '+00:00'");
echo 'Database tests on ' . ($sqlite ? 'SQLite' : 'MySQL') . ' ' . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . "\n";

$migrations = dirname(__DIR__) . '/database/migrations';

/** The test database starts empty: the tables and the migration history are removed. */
$reset = static function () use ($pdo): void {
    foreach (['bar', 'foo', 'migrations', 'partial', 'widgets'] as $table) {
        $pdo->exec("DROP TABLE IF EXISTS {$table}");
    }
};

$tables = static fn (): array => $pdo->query($sqlite
    ? "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'" : 'SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

$scratch = static function (array $files): string {
    $directory = sys_get_temp_dir() . '/structural-migrations-' . bin2hex(random_bytes(4));
    mkdir($directory, 0775, true);
    register_shutdown_function(static function () use ($directory): void {
        array_map('unlink', glob("{$directory}/*.php") ?: []);
        @rmdir($directory);
    });
    foreach ($files as $name => $source) {
        file_put_contents("{$directory}/{$name}.php", $source);
    }
    return $directory;
};

$tests = [
    'migrate runs pending files once and rollback reverts the batch' => static function () use ($pdo, $migrations, $reset, $tables): void {
        $reset();
        $migrator = new Migrator($pdo, $migrations);
        testSame([['name' => '2025_08_18_000000_create_foo_and_bar_tables', 'batch' => null, 'ran_at' => null]], $migrator->status());
        testSame(['2025_08_18_000000_create_foo_and_bar_tables'], $migrator->migrate());
        testSame([], $migrator->migrate(), 'A second migrate has nothing to do.');
        testSame(1, $migrator->status()[0]['batch']);
        testTrue(in_array('bar', $tables(), true));

        testSame(['2025_08_18_000000_create_foo_and_bar_tables'], $migrator->rollback());
        testSame([], $migrator->rollback());
        testSame(['migrations'], $tables());
    },
    'batches roll back newest first' => static function () use ($pdo, $migrations, $reset, $scratch): void {
        $reset();
        $source = static fn (string $table): string => "<?php return new class implements App\\system\\Database\\Migration {
            public function up(PDO \$pdo): void { \$pdo->exec('CREATE TABLE {$table} (id INT)'); }
            public function down(PDO \$pdo): void { \$pdo->exec('DROP TABLE {$table}'); }
        };";
        $directory = $scratch(['2026_01_01_000000_create_widgets' => $source('widgets')]);
        $migrator = new Migrator($pdo, $directory);
        $migrator->migrate();
        copy("{$migrations}/2025_08_18_000000_create_foo_and_bar_tables.php", "{$directory}/2026_02_01_000000_create_foo_and_bar_tables.php");
        $migrator->migrate();
        testSame([1, 2], array_column($migrator->status(), 'batch'));
        testSame(['2026_02_01_000000_create_foo_and_bar_tables'], $migrator->rollback());
        testSame(['2026_01_01_000000_create_widgets'], $migrator->rollback());
    },
    'a failing migration stops the batch and is not recorded' => static function () use ($pdo, $reset, $scratch, $tables, $sqlite): void {
        $reset();
        $directory = $scratch([
            '2026_01_01_000000_ok' => "<?php return new class implements App\\system\\Database\\Migration {
                public function up(PDO \$pdo): void { \$pdo->exec('CREATE TABLE widgets (id INT)'); }
                public function down(PDO \$pdo): void { \$pdo->exec('DROP TABLE widgets'); }
            };",
            '2026_01_02_000000_broken' => "<?php return new class implements App\\system\\Database\\Migration {
                public function up(PDO \$pdo): void {
                    \$pdo->exec('CREATE TABLE partial (id INT)');
                    \$pdo->exec('CREATE TABLE widgets (id INT)');
                }
                public function down(PDO \$pdo): void {}
            };",
        ]);
        $migrator = new Migrator($pdo, $directory);
        testThrows(fn () => $migrator->migrate(), RuntimeException::class,
            fn ($e) => testTrue(str_contains($e->getMessage(), '2026_01_02_000000_broken failed during up()')));
        testSame([1, null], array_column($migrator->status(), 'batch'));
        testSame(!$sqlite, in_array('partial', $tables(), true), 'Only SQLite undoes the statements before the failure.');
    },
    'a second migrator waits for the lock' => static function () use ($pdo, $reset, $migrations, $sqlite, $dsn, $options): void {
        if ($sqlite) {
            return;
        }
        $reset();
        $other = new PDO($dsn, getenv('TEST_MYSQL_USER') ?: '', getenv('TEST_MYSQL_PASSWORD') ?: '', $options);
        $lock = "MD5(CONCAT(DATABASE(), '.migrations'))";
        testSame(1, (int) $other->query("SELECT GET_LOCK({$lock}, 0)")->fetchColumn());
        testThrows(fn () => (new Migrator($pdo, $migrations, lockSeconds: 1))->migrate(), RuntimeException::class,
            fn ($e) => testSame('Another process is migrating this database.', $e->getMessage()));
        $other = null;
        testSame(1, count((new Migrator($pdo, $migrations))->migrate()));
        testSame(1, (int) $pdo->query("SELECT IS_FREE_LOCK({$lock})")->fetchColumn(), 'The lock is released.');
    },
    'make writes a migration that runs and names are checked' => static function () use ($pdo, $reset, $scratch): void {
        $reset();
        $directory = $scratch([]);
        $path = Migrator::create($directory, 'Create Users table!', mktime(12, 30, 0, 1, 2, 2026));
        testSame('2026_01_02_123000_create_users_table.php', basename($path));
        $migrator = new Migrator($pdo, $directory);
        testSame(['2026_01_02_123000_create_users_table'], $migrator->migrate());
        testSame(['2026_01_02_123000_create_users_table'], $migrator->rollback());
        testThrows(fn () => Migrator::create($directory, '!!!'), InvalidArgumentException::class);

        file_put_contents("{$directory}/notes.php", '<?php');
        testThrows(fn () => (new Migrator($pdo, $directory))->status(), RuntimeException::class);
    },
    'the HTTP kernel writes through the injected connection' => static function () use ($pdo, $migrations, $reset): void {
        $reset();
        (new Migrator($pdo, $migrations))->migrate();
        $app = Application::create();
        $app->container()->instance(PDO::class, $pdo);

        $send = static function (string $method, string $uri, array $body = []) use ($app): array {
            [$path, $query] = explode('?', $uri) + [1 => ''];
            parse_str($query, $query);
            $response = $app->handle(new Request($method, $path, $query, $body));
            return [$response->status, $response->body === '' ? null : json_decode($response->body, true), $response->header('Location')];
        };

        [$status, $ids, $location] = $send('POST', '/foobar', ['fooMessage' => 'foo message', 'barComment' => 'bar comment']);
        testSame([201, "/foobar/{$ids['fooId']}"], [$status, $location]);
        testSame(['bar comment'], array_column($send('GET', $location)[1], 'comment'));

        [$status, $foo, $location] = $send('POST', '/foo', ['message' => '<b>안녕</b>']);
        testSame([201, "/foo/{$foo['id']}", '<b>안녕</b>', null], [$status, $location, $foo['message'], $foo['updated_at']]);
        testSame([200, $foo, null], $send('GET', $location));
        testSame([$foo['id'], $ids['fooId']], array_column($send('GET', '/foo')[1], 'id'));
        testSame([], $send('GET', '/foo?page=2')[1]);
        testSame(400, $send('GET', '/foo?page=x')[0]);

        // An update that changes nothing is still a success.
        testSame(200, $send('PUT', $location, ['message' => 'same'])[0]);
        testSame('same', $send('PUT', $location, ['message' => 'same'])[1]['message']);
        testSame([204, null, null], $send('DELETE', $location));
        foreach ([['GET'], ['PUT', ['message' => 'x']], ['DELETE']] as $request) {
            testSame(404, $send($request[0], $location, $request[1] ?? [])[0], 'A soft-deleted row is missing.');
        }
        testSame(422, $send('POST', '/bar', ['fooId' => $foo['id'], 'comment' => 'x'])[0]);

        [$status, $bar, $location] = $send('POST', '/bar', ['fooId' => $ids['fooId'], 'comment' => 'second']);
        testSame([201, 'second'], [$status, $bar['comment']]);
        testSame(['second', 'bar comment'], array_column($send('GET', '/bar')[1], 'comment'));
        testSame('edited', $send('PUT', $location, ['comment' => 'edited'])[1]['comment']);
        testTrue(abs(time() - strtotime($send('GET', $location)[1]['updated_at'] . ' UTC')) < 60, 'Times are UTC.');
        testSame([204, 404], [$send('DELETE', $location)[0], $send('GET', $location)[0]]);

        testSame([400, 404], [$send('GET', '/foo/0')[0], $send('GET', '/foo/abc')[0]]);
    },
    'the query builder binds types and nests transactions' => static function () use ($pdo, $reset): void {
        $reset();
        (new Schema($pdo))->create('widgets', static function (Table $table): void {
            $table->id();
            $table->boolean('active');
            $table->string('note', 255)->nullable();
        });
        $qb = new QueryBuilder($pdo);
        $qb->table('widgets')->insert(['active' => false, 'note' => null])->exec();
        testSame([['active' => 0, 'note' => null]], $qb->table('widgets')->select('active', 'note')->where('active', 'IS', false)->exec());

        $qb->transaction(static function (QueryBuilder $qb): void {
            $qb->table('widgets')->insert(['active' => true, 'note' => 'outer'])->exec();
            testThrows(fn () => $qb->transaction(static function (QueryBuilder $qb): void {
                $qb->table('widgets')->insert(['active' => true, 'note' => 'inner'])->exec();
                throw new LogicException('undo the inner work only');
            }), LogicException::class);
        });
        testSame([['note' => null], ['note' => 'outer']], $qb->table('widgets')->select('note')->orderBy('id', 'ASC')->exec());
        testSame([['note' => 'outer']], $qb->table('widgets')->select('note')->orderBy('id', 'ASC')->offset(1)->exec());

        $qb->table('widgets')->update(['note' => ['s3cret', 'PASSWORD']])->where('id', '=', 1)->exec();
        $login = fn (string $password): false|array => $qb->table('widgets w')->select('w.note')
            ->where('w.id', '=', 1)->where('w.note', '=', [$password, 'PASSWORD'])->exec();
        testTrue($login('s3cret') !== false && $login('wrong') === false);
    },
    'upsert inserts a new row or updates the existing one' => static function () use ($pdo, $reset): void {
        $reset();
        (new Schema($pdo))->create('widgets', static function (Table $table): void {
            $table->id();
            $table->string('code', 20);
            $table->integer('amount')->default(0);
            $table->unique('uq_widgets_code', 'code');
        });
        $qb = new QueryBuilder($pdo);
        $qb->table('widgets')->upsert(['code' => 'a', 'amount' => 1])->exec();
        $qb->table('widgets')->upsert(['code' => 'a', 'amount' => 5])->exec();
        testSame([['code' => 'a', 'amount' => 5]], $qb->table('widgets')->select('code', 'amount')->exec());
        testSame([], $qb->table('widgets')->select('code', 'SUM(amount) AS total')->groupBy('code')->having('SUM(amount)', '>', 5)->exec());
    },
    'the schema builder adds and drops columns' => static function () use ($pdo, $reset): void {
        $reset();
        $schema = new Schema($pdo);
        $schema->create('widgets', static fn (Table $table) => $table->id());
        $schema->addColumns('widgets', static function (Table $table): void {
            $table->string('color', 20)->default('red');
            $table->text('note')->nullable();
        });
        $qb = new QueryBuilder($pdo);
        $qb->table('widgets')->insert(['note' => 'x'])->exec();
        testSame([['id' => 1, 'color' => 'red', 'note' => 'x']], $qb->table('widgets')->select('*')->exec());
        $schema->dropColumn('widgets', 'note');
        testSame(['id', 'color'], array_keys($qb->table('widgets')->select('*')->exec()[0]));
        testTrue($schema->has('widgets'));
        $schema->drop('widgets');
        testTrue(!$schema->has('widgets'));
        testThrows(fn () => $schema->drop('widgets; --'), InvalidArgumentException::class);
        testThrows(fn () => $schema->create('widgets', static fn (Table $table) => $table->string('a')->default("it's")), InvalidArgumentException::class);
        testThrows(fn () => $schema->create('widgets', static fn (Table $table) => null), InvalidArgumentException::class);
    },
];

// exit() skips finally blocks, so clean up before exiting.
$code = testRun($tests);
$reset();
exit($code);
