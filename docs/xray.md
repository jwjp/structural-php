# Request X-ray

[한국어](ko/xray.md) · Code: [`system/Debug/`](../system/Debug/) · Tests: [`tests/debug.php`](../tests/debug.php)

![The X-ray of one request: middleware, route, services, controller and SQL as nested rows with durations](images/xray.png)

The other walkthroughs explain one part each. The X-ray shows all of them working on one real request.

## Using it

`composer start` turns it on. Send a request, then open `http://127.0.0.1:8000/_trace`. Every response also names its own trace:

```text
X-Trace: /_trace/01a2c98575ba9bcd
```

Without a server:

```bash
php bin/console trace GET /foo
php bin/console trace POST /foobar fooMessage=hello barComment=world
```

This really runs the request, so a `POST` writes to the configured database. In Git Bash on Windows, leave out the first slash (`foo`), because the shell rewrites `/foo` to a Windows path.

## What to look for

- **The onion.** `HandleErrors` is indented under `SecurityHeaders` because it runs *inside* it. Open a middleware row to see whether it called `$next`. With `READ_ONLY = "true"`, a `POST` stops at `ReadOnlyMode` and no controller appears.
- **Autowiring.** Nobody creates `SampleService` by hand. `SampleController` asks for it, it asks for `SampleModel`, which asks for `PDO`: three nested rows.
- **Laziness.** `GET /` has no `PDO` row. The connection is a singleton factory, and that page never needs it.
- **Route order.** Open the `route` row to see each route that was tried before one matched.
- **Compiling once.** Change a template and reload: a `compile` row appears, and it is gone on the next request.

## Comparing two runs

The [playground](https://jiwon.io/structural-php/) has a *Compare* tab. Send a request, change some code and send the same request again: it lines up both lists of steps and marks the ones that are gone or new. Try removing `SecurityHeaders` in `src/Application.php`, or swapping two middleware.

## How it works

`Tracer::span()` runs a closure, measures it, and remembers which span was running when it started. That "current span" stack is all it takes to turn flat calls into a tree.

The interesting question is how to call `span()` everywhere without filling the framework with tracing code. The answer here is substitution. Each traced part is a subclass that overrides one method:

| Part | Subclass | Overridden |
| --- | --- | --- |
| `Container` | `TracingContainer` | `get()`, `call()` |
| `Pipeline` | `TracingPipeline` | `enter()` |
| `Routes` | `TracingRoutes` | `match()` |
| `View` | `TracingView` | `evaluate()`, `compile()` |
| `PDO` | `TracingPdo`, `TracingStatement` | `exec()`, `query()`, `execute()` ... |
| `Kernel` | `TracingKernel` | `handle()` |

`DebugTools` creates them and `Application::create()` uses them when debug mode is on. Nothing else knows. The controller type-hints `View` and receives a `TracingView`. This is the practical payoff of dependency injection: classes that do not create their collaborators can be given different ones.

## Error pages

In debug mode, `ShowErrors` sits inside `HandleErrors` and answers unexpected exceptions with the message, the code around the line and the calls that led there. Errors in templates point at the `.tpl` file, because compiled templates keep their line numbers. `HttpException`s pass through: a 404 is an answer, not a mistake.

Without debug mode, clients only learn that something went wrong. Browsers get a small page and other clients get JSON.

## Do not use it in production

A trace contains request input, SQL and its values. Debug mode is therefore on by default only for PHP's development server, and `APP_DEBUG` or `[APP] DEBUG` decides everywhere else. Fields whose names look like passwords or tokens are hidden, but SQL values are not. The latest 30 traces are kept in `.runtime/traces/`.

## What a production tool adds

Sampling, trace ids that follow a request across services (`traceparent`), exporting to a collector such as OpenTelemetry, and access control.
