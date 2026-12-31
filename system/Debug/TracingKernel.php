<?php

namespace App\system\Debug;

use App\system\Container;
use App\system\Kernel;
use App\system\Request;
use App\system\Response;
use App\system\Routing\Routes;

/** Records every request, stores the trace and names it in the X-Trace response header. */
class TracingKernel extends Kernel {
    public const PREFIX = '/_trace';

    public function __construct(
        Container $container,
        Routes $routes,
        array $middleware,
        private readonly Tracer $tracer,
        private readonly TraceStore $store
    ) {
        parent::__construct($container, $routes, $middleware);
    }

    public function handle(Request $request): Response {
        $this->tracer->reset();
        if (str_starts_with($request->path(), self::PREFIX)) {
            return parent::handle($request);
        }
        $response = $this->tracer->span('request', "{$request->method} {$request->path()}", fn (): Response => parent::handle($request), [
            'input' => $request->input(),
        ], static fn (Response $response): array => [
            'status' => $response->status,
            'headers' => $response->headers,
            'body' => strlen($response->body) . ' bytes',
        ]);
        $id = $this->store->save([
            'method' => $request->method,
            'path' => $request->path(),
            'status' => $response->status,
            'at' => time(),
            'spans' => $this->tracer->spans(),
        ]);
        return $id === null ? $response : $response->withHeader('X-Trace', self::PREFIX . '/' . $id);
    }

    public function tracer(): Tracer {
        return $this->tracer;
    }
}
