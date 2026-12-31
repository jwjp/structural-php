# structural-php

**[Try it in your browser](https://jiwon.io/structural-php/)** — change the framework, send requests and see every step inside, without installing anything. Also [in Korean (한국어)](https://jiwon.io/structural-php/ko/).

`structural-php` is a small PHP framework built from scratch to study how framework internals work. Each part is short enough to read in one sitting and has its own walkthrough in [`docs/`](docs/), also [in Korean](docs/ko/):

| Part | Code | Walkthrough |
| --- | --- | --- |
| Dependency injection container | `system/Container.php` | [docs/container.md](docs/container.md) |
| Routing and middleware pipeline | `system/Routing/`, `system/Middleware/`, `system/Kernel.php` | [docs/middleware.md](docs/middleware.md) |
| Template engine | `system/View/` | [docs/templates.md](docs/templates.md) |
| Migrations and schema builder | `system/Database/`, `bin/migrate` | [docs/migrations.md](docs/migrations.md) |
| Request X-ray and error pages | `system/Debug/` | [docs/xray.md](docs/xray.md) |
| Query builder | `system/QueryBuilder.php` | [Query Builder](#query-builder) below |

Every request can be opened afterwards to see what happened inside it, from the outermost middleware down to the SQL:

![The X-ray of one request](docs/images/xray.png)

There are no runtime dependencies. Composer is used only for PSR-4 autoloading; everything else is plain PHP and PDO.

If you want a framework that shows how to build an application (sign-up, sessions, CSRF, a board), see [php-mvc](https://github.com/jwjp/php-mvc). This project focuses on the machinery underneath.

## Quick start

You need PHP 8.2 or newer with `pdo_sqlite`, and Composer.

```bash
composer install
composer start
```

This creates a SQLite database in `.runtime/`, runs the migrations and serves `http://127.0.0.1:8000/`. There is nothing to configure. Open the page, send the form, then look inside both requests at `http://127.0.0.1:8000/_trace`.

```bash
curl -i -X POST http://127.0.0.1:8000/foo -d message=hello
curl http://127.0.0.1:8000/foo
```

The same view works in a terminal, without a server:

```bash
php bin/console trace GET /foo
php bin/console routes
```

On Windows, enable the driver by removing the `;` in front of `extension=pdo_sqlite` in `php.ini`.

### Using MySQL or MariaDB

Enable `pdo_mysql`, copy `.ini.example` to `.ini` and edit it, or set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Create the database, then:

```bash
composer migrate -- migrate
composer serve
```

## Build it yourself

The [workshop](workshop/README.md) has eight lessons in which you write a container, a pipeline, a router, a template compiler, a query builder, a migration runner, an error handler and CSRF protection from an almost empty file. A checker gives you one step at a time and explains what is still wrong:

```bash
php bin/workshop 1
php bin/workshop run    # start the framework with the classes you wrote in place of its own
```

The same lessons run [in the browser](https://jiwon.io/structural-php/#workshop), also [in Korean](https://jiwon.io/structural-php/ko/#workshop) (`--lang=ko` on the command line).

## How a request flows

```text
public/index.php          Request::fromGlobals()
  -> App\Application      builds the container, the route table and the global middleware
  -> Kernel::handle()
       SecurityHeaders    global middleware, outermost first
       HandleErrors
       Routes::match()    404 / 405 / OPTIONS
       ReadOnlyMode       route middleware (write routes only)
       SampleController   built by the container; the action's arguments are injected
  -> Response::send()
```

`src/Application.php` is the one place where services are registered, and `src/routes.php` is the route table:

```php
$routes->get('/foo/{fooId:\d+}', [SampleController::class, 'foo'])->name('foo.show');

$routes->group('', function (Routes $routes): void {
    $routes->post('/foo', [SampleController::class, 'createFoo'])->name('foo.store');
}, middleware: [ReadOnlyMode::class]);
```

Controllers are plain classes. Constructor dependencies are injected by type, route parameters arrive as arguments with the same name, and the `Request` is injected when an action asks for it:

```php
class SampleController {
    public function __construct(private readonly SampleService $service, private readonly Routes $routes) {
    }

    public function foo(string $fooId): array {
        return $this->service->foo($fooId);
    }

    public function updateFoo(string $fooId, Request $request): array {
        return $this->service->updateFoo($fooId, $request->input()['message'] ?? null);
    }
}
```

An action returns a `Response`, or any other value, which is encoded as JSON. `HttpException` messages are shown to clients; any other exception is logged and becomes a generic 500. Browsers get errors as a small page, other clients as JSON.

## Configuration

| Setting | Meaning |
| --- | --- |
| `[DATABASE]` `DRIVER` | `mysql` or `sqlite`. When missing: MySQL if any of the settings below is present, otherwise SQLite. |
| `[DATABASE]` `HOST`, `PORT`, `DBNAME`, `USERNAME`, `PASSWORD` | MySQL connection. |
| `[DATABASE]` `PATH` | SQLite file, `.runtime/database.sqlite` by default. |
| `[APP]` `DEBUG` | `"true"` records requests at `/_trace` and explains errors. `APP_DEBUG` overrides it. The default is on for `composer serve` and off everywhere else. Never use it in production. |
| `[APP]` `READ_ONLY` | `"true"` makes write routes answer `503`. It is an example of route middleware. |

The environment variables `DB_DRIVER`, `DB_PATH`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` override the file. Times are stored in UTC on both databases.

Compiled templates are cached in `.runtime/views/`. `.runtime/` is ignored by Git, and the web server needs write access to it.

## Sample routes

| Method | Path | Name | Action |
| --- | --- | --- | --- |
| `GET` | `/`, `/sample/view` | `home`, `sample.view` | Render the sample page |
| `GET` | `/foo?page=1` | `foo.index` | List foo rows, newest first, 50 per page |
| `POST` | `/foo` | `foo.store` | Create a foo row from `message` |
| `GET` | `/foo/{fooId}` | `foo.show` | Read one foo row |
| `PUT` | `/foo/{fooId}` | `foo.update` | Update its `message` |
| `DELETE` | `/foo/{fooId}` | `foo.destroy` | Soft-delete it |
| `GET` | `/bar?page=1` | `bar.index` | List bar rows, newest first, 50 per page |
| `POST` | `/bar` | `bar.store` | Create a bar row from `fooId` and `comment` |
| `GET` | `/bar/{barId}` | `bar.show` | Read one bar row |
| `PUT` | `/bar/{barId}` | `bar.update` | Update its `comment` |
| `DELETE` | `/bar/{barId}` | `bar.destroy` | Soft-delete it |
| `GET` | `/foobar/{fooId}` | `foobar.show` | Read the bars of one foo |
| `POST` | `/foobar` | `foobar.store` | Create a foo from `fooMessage` and a bar from `barComment` in one transaction |

Creating answers `201` with a `Location` header, deleting answers `204`, a missing row is `404` and invalid input is `400`.

JSON and `application/x-www-form-urlencoded` request bodies are supported. `POST` requests with `_method=PUT`, `_method=PATCH` or `_method=DELETE` are accepted for HTML forms.

## Query Builder

`App\system\QueryBuilder` supports:

- `select`, `insert`, `upsert`, `update`, `delete`
- `join`, `where`, `having`, `groupBy`, `orderBy`, `limit`, `offset`
- prepared statement binding
- basic value options such as `PASSWORD`, `NUMBER`, `ALPHABET`, `PHONE` and `EMAIL`
- `transaction(callable $callback)` with rollback on failure
- `debug()` for inspecting SQL and parameters without executing the query

Identifier and sort inputs are validated before SQL is generated. Write queries require a `where` condition, and clauses a query cannot use (such as `limit` on `delete`) are errors instead of being ignored. A `transaction()` inside another one becomes a savepoint.

## Tests

```bash
composer lint
composer test
composer test:database
composer test:workshop
```

The database tests run the migrations, roll them back and send requests through the kernel. They use SQLite in memory by default. To run them on MySQL or MariaDB, name a disposable database; its tables are dropped:

```bash
TEST_MYSQL_DSN='mysql:host=127.0.0.1;port=3306;dbname=structural_php_test;charset=utf8mb4' \
TEST_MYSQL_USER=root \
TEST_MYSQL_PASSWORD= \
composer test:database
```

GitHub Actions runs everything on PHP 8.2 to 8.5 with SQLite, MySQL 8.0 and 8.4, and MariaDB 11.4.

## Upgrading from the lifecycle router

Earlier versions used `RouterLifecycle` with fixed `middleware()`, `guard()`, `interceptor()`, `pipe()` and `filter()` hooks, a `Controller` base class and PHP views under `public/`.

- Declare routes in `src/routes.php` with `$routes->get()` and friends instead of `exec()` inside `get()` / `post()` methods.
- Move hook code into middleware classes. `filter()` became `HandleErrors`.
- Controllers no longer extend `Controller`. Take dependencies in the constructor and read route parameters and the request from action arguments.
- Views live in `views/*.tpl` and use the template syntax. `public/` now holds only the front controller and static assets.
- `database/schema.sql` became the first migration. On a database created from the old schema, record it as applied instead of running it:
  `INSERT INTO migrations (name, batch) VALUES ('2025_08_18_000000_create_foo_and_bar_tables', 1);` after running `composer migrate -- status` once to create the table.

## Upgrading the sample API

The sample routes used to answer `200` for everything: a missing row was `[]`, a write returned the number of affected rows. They now return one object per row and the status codes listed above. In the code, `SampleModel`, `SampleService` and `SampleController` share short method names such as `foo()`, `createFoo()` and `barsOf()`. The tables did not change.

New MySQL connections use UTC, so rows written earlier in another time zone keep their old local times.

## Notes

This is a learning framework, not a production one. The parts are deliberately small; each walkthrough ends with what a production implementation adds.
