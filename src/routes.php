<?php

use App\Controllers\Sample\SampleController;
use App\Controllers\Sample\SampleViewController;
use App\Middleware\ReadOnlyMode;
use App\system\Routing\Routes;

/**
 * The application's routes. Each action is [ControllerClass::class, 'method'];
 * {name} segments are passed to the action as the argument $name, and
 * {name:regex} only matches values that fit.
 */
return static function (Routes $routes): void {
    $routes->get('/', [SampleViewController::class, 'index'])->name('home');
    $routes->get('/sample/view', [SampleViewController::class, 'index'])->name('sample.view');

    // Reads
    $routes->get('/foo', [SampleController::class, 'foos'])->name('foo.index');
    $routes->get('/foo/{fooId:\d+}', [SampleController::class, 'foo'])->name('foo.show');
    $routes->get('/bar', [SampleController::class, 'bars'])->name('bar.index');
    $routes->get('/bar/{barId:\d+}', [SampleController::class, 'bar'])->name('bar.show');
    $routes->get('/foobar/{fooId:\d+}', [SampleController::class, 'barsOf'])->name('foobar.show');

    // Writes share route-level middleware through a group without a path prefix.
    $routes->group('', static function (Routes $routes): void {
        $routes->post('/foo', [SampleController::class, 'createFoo'])->name('foo.store');
        $routes->put('/foo/{fooId:\d+}', [SampleController::class, 'updateFoo'])->name('foo.update');
        $routes->delete('/foo/{fooId:\d+}', [SampleController::class, 'deleteFoo'])->name('foo.destroy');

        $routes->post('/bar', [SampleController::class, 'createBar'])->name('bar.store');
        $routes->put('/bar/{barId:\d+}', [SampleController::class, 'updateBar'])->name('bar.update');
        $routes->delete('/bar/{barId:\d+}', [SampleController::class, 'deleteBar'])->name('bar.destroy');

        $routes->post('/foobar', [SampleController::class, 'createFooWithBar'])->name('foobar.store');
    }, middleware: [ReadOnlyMode::class]);
};
