<?php

namespace App\system\Debug;

use App\system\Container;
use App\system\Database;
use App\system\Kernel;
use App\system\Middleware\Pipeline;
use App\system\Routing\Routes;
use App\system\View\View;
use PDO;

/**
 * Builds the traced version of each part.
 *
 * The parts themselves know nothing about tracing. Every traced version is a
 * subclass that wraps one method in a span, and Application swaps them in when
 * debug mode is on. See docs/xray.md.
 */
final class DebugTools {
    private readonly Tracer $tracer;
    private readonly TraceStore $store;

    public function __construct(private readonly string $runtimePath) {
        $this->tracer = new Tracer();
        $this->store = new TraceStore($runtimePath . '/traces');
    }

    public function container(): Container {
        $container = new TracingContainer($this->tracer);
        // The kernel asks the container for its pipeline, so replacing it is one binding.
        $container->bind(Pipeline::class, fn (): Pipeline => new TracingPipeline($container, $this->tracer));

        // The debug pages have their own templates and are not traced themselves.
        $view = new View(__DIR__ . '/views', $this->runtimePath . '/views');
        $container->singleton(TraceController::class, fn (): TraceController => new TraceController($view, $this->store));
        $container->singleton(ShowErrors::class, static fn (): ShowErrors => new ShowErrors($view));
        return $container;
    }

    public function connect(mixed $settings): PDO {
        /** @var TracingPdo $pdo */
        $pdo = Database::connect($settings, TracingPdo::class);
        return $pdo->trace($this->tracer);
    }

    public function view(string $viewsPath, string $cachePath): View {
        return new TracingView($viewsPath, $cachePath, $this->tracer);
    }

    public function routes(): Routes {
        $routes = new TracingRoutes($this->tracer);
        $routes->get(TracingKernel::PREFIX, [TraceController::class, 'index'])->name('trace.index');
        $routes->get(TracingKernel::PREFIX . '/{id:[0-9a-f]{16}}', [TraceController::class, 'show'])->name('trace.show');
        return $routes;
    }

    public function kernel(Container $container, Routes $routes, array $middleware): Kernel {
        return new TracingKernel($container, $routes, $middleware, $this->tracer, $this->store);
    }
}
