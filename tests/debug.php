<?php

use App\system\Container;
use App\system\Debug\ShowErrors;
use App\system\Debug\TraceController;
use App\system\Debug\Tracer;
use App\system\Debug\TraceStore;
use App\system\Debug\TracingContainer;
use App\system\Debug\TracingKernel;
use App\system\Debug\TracingPdo;
use App\system\Debug\TracingPipeline;
use App\system\Debug\TracingRoutes;
use App\system\Debug\TracingView;
use App\system\HttpException;
use App\system\Middleware\HandleErrors;
use App\system\Middleware\Pipeline;
use App\system\Request;
use App\system\Response;
use App\system\Routing\Routes;
use App\system\View\View;

class DebugTestController {
    public function page(View $view): Response {
        return $view->render('page', ['name' => 'Ada']);
    }

    public function broken(View $view): Response {
        return $view->render('broken');
    }

    public function missing(): never {
        throw new HttpException(404, 'No such thing.');
    }
}

/** A traced kernel around the given templates. */
function debugKernel(string $directory): TracingKernel {
    mkdir("{$directory}/views", 0775, true);
    file_put_contents("{$directory}/views/page.tpl", 'Hello {{ $name }}');
    file_put_contents("{$directory}/views/broken.tpl", "line one\n{{ strtoupper(\$undefined) }}\n");

    $tracer = new Tracer();
    $container = new TracingContainer($tracer);
    $container->bind(Pipeline::class, fn (): Pipeline => new TracingPipeline($container, $tracer));
    $container->instance(View::class, new TracingView("{$directory}/views", "{$directory}/cache", $tracer));
    $container->instance(ShowErrors::class, new ShowErrors(new View(dirname(__DIR__) . '/system/Debug/views', "{$directory}/cache")));
    $routes = new TracingRoutes($tracer);
    foreach (['page', 'broken', 'missing'] as $name) {
        $routes->get("/{$name}", [DebugTestController::class, $name]);
    }
    $container->instance(Routes::class, $routes);
    return new TracingKernel($container, $routes, [HandleErrors::class, ShowErrors::class], $tracer, new TraceStore("{$directory}/traces"));
}

/** Runs $work without writing the logged exceptions to the test output. */
function withoutLog(callable $work): mixed {
    $previous = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    try {
        return $work();
    } finally {
        ini_set('error_log', (string) $previous);
    }
}

return [
    'spans form a tree and record failures' => static function (): void {
        $tracer = new Tracer();
        $tracer->reset();
        $tracer->span('a', 'outer', static function () use ($tracer): void {
            testSame(3, $tracer->span('b', 'first', fn () => 3, ['x' => 1], fn ($result) => ['result' => $result]));
            testThrows(fn () => $tracer->span('b', 'second', fn () => throw new LogicException('no')), LogicException::class);
        });
        $tracer->span('a', 'next', fn () => null);
        $spans = $tracer->spans();
        testSame([null, 0, 0, null], array_column($spans, 'parent'));
        testSame(['x' => 1, 'result' => 3], $spans[1]['detail']);
        testSame([false, false, true, false], array_column($spans, 'failed'));
        testTrue($spans[0]['time'] >= $spans[1]['time'] + $spans[2]['time']);
    },
    'a request is recorded from the outer middleware to the template' => static function (): void {
        $directory = viewTempDir();
        $kernel = debugKernel($directory);
        $response = $kernel->handle(new Request('GET', '/page', ['password' => 'hunter2']));
        testSame('Hello Ada', $response->body);

        $spans = $kernel->tracer()->spans();
        $path = [];
        for ($span = array_values(array_filter($spans, fn ($span) => $span['type'] === 'template'))[0]; $span !== null; $span = $spans[$span['parent'] ?? -1] ?? null) {
            $path[] = "{$span['type']} {$span['label']}";
        }
        testSame([
            'template page', 'action DebugTestController::page()',
            'middleware ' . ShowErrors::class, 'middleware ' . HandleErrors::class, 'request GET /page',
        ], $path);
        testTrue(in_array('compile', array_column($spans, 'type'), true));

        // The stored copy is found through the header and hides secrets.
        $id = basename((string) $response->header('X-Trace'));
        $stored = (new TraceStore("{$directory}/traces"))->find($id);
        testSame('(hidden)', $stored['spans'][0]['detail']['input']['password']);
        testSame(null, (new TraceStore("{$directory}/traces"))->find('../../secret'));

        $pages = new TraceController(new View(dirname(__DIR__) . '/system/Debug/views', "{$directory}/cache"), new TraceStore("{$directory}/traces"));
        testTrue(str_contains($pages->index()->body, "/_trace/{$id}"));
        $page = $pages->show($id)->body;
        testTrue(str_contains($page, 'DebugTestController::page()') && !str_contains($page, 'hunter2'));
        testThrows(fn () => $pages->show('0000000000000000'), HttpException::class);
    },
    'errors in templates point at the template' => static function (): void {
        $kernel = debugKernel(viewTempDir());
        $response = withoutLog(fn () => $kernel->handle(new Request('GET', '/broken', headers: ['accept' => 'text/html'])));
        testSame(500, $response->status);
        testTrue(str_contains($response->body, 'Undefined variable $undefined'));
        testTrue(str_contains($response->body, 'broken.tpl:2'), 'The template and its line are named.');

        $json = json_decode(withoutLog(fn () => $kernel->handle(new Request('GET', '/broken')))->body, true);
        testSame(ErrorException::class, $json['exception']);
    },
    'HTTP errors stay ordinary answers in debug mode' => static function (): void {
        $response = debugKernel(viewTempDir())->handle(new Request('GET', '/missing', headers: ['accept' => 'text/html']));
        testSame(404, $response->status);
        testTrue(str_contains($response->body, 'No such thing.') && !str_contains($response->body, 'calls led here'));
    },
    'only the latest traces are kept' => static function (): void {
        $store = new TraceStore(viewTempDir());
        for ($i = 0; $i < 33; $i++) {
            $last = $store->save(['number' => $i]);
        }
        testSame(30, count($store->latest()));
        testTrue(isset($store->latest()[$last]));
    },
    'SQL is recorded with its values' => static function (): void {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return;
        }
        $tracer = new Tracer();
        $pdo = (new TracingPdo('sqlite::memory:'))->trace($tracer);
        $pdo->exec('CREATE TABLE t (a INT)');
        $pdo->prepare('INSERT INTO t VALUES (:a)')->execute([':a' => 5]);
        $statement = $pdo->prepare('SELECT a FROM t WHERE a = :a');
        $statement->bindValue(':a', 5, PDO::PARAM_INT);
        $statement->execute();
        testSame(5, (int) $statement->fetchColumn());
        testSame(1, (int) $pdo->query('SELECT COUNT(*) FROM t')->fetchColumn());
        testSame([[], ['values' => [':a' => 5]], ['values' => [':a' => 5]], []], array_column($tracer->spans(), 'detail'));
    },
    'browsers get a page for errors, other clients JSON' => static function (): void {
        $error = new HttpException(404, '<script>');
        testSame('text/html; charset=utf-8', HandleErrors::render($error, new Request('GET', '/', headers: ['accept' => 'text/html,*/*']))->header('Content-Type'));
        testTrue(!str_contains(HandleErrors::render($error, new Request('GET', '/', headers: ['accept' => 'text/html']))->body, '<script>'));
        testSame('<script>', json_decode(HandleErrors::render($error, new Request('GET', '/', headers: ['accept' => '*/*']))->body, true)['message']);
    },
];
