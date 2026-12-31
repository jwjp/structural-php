<?php

namespace App\Controllers\Sample;

use App\Services\Sample\SampleService;
use App\system\Request;
use App\system\Response;
use App\system\Routing\Routes;

/**
 * JSON actions for the foo/bar sample.
 *
 * The service arrives through constructor injection. Route parameters such as
 * {fooId} arrive as arguments with the same name, and the Request is injected
 * by type when an action needs it. An array becomes a 200 JSON response.
 */
class SampleController {
    public function __construct(private readonly SampleService $service, private readonly Routes $routes) {
    }

    public function foos(Request $request): array {
        return $this->service->foos($request->input()['page'] ?? 1);
    }

    public function foo(string $fooId): array {
        return $this->service->foo($fooId);
    }

    public function createFoo(Request $request): Response {
        $foo = $this->service->createFoo($request->input()['message'] ?? null);
        return $this->created($foo, 'foo.show', ['fooId' => $foo['id']]);
    }

    public function updateFoo(string $fooId, Request $request): array {
        return $this->service->updateFoo($fooId, $request->input()['message'] ?? null);
    }

    public function deleteFoo(string $fooId): Response {
        $this->service->deleteFoo($fooId);
        return new Response('', 204);
    }

    public function bars(Request $request): array {
        return $this->service->bars($request->input()['page'] ?? 1);
    }

    public function bar(string $barId): array {
        return $this->service->bar($barId);
    }

    public function createBar(Request $request): Response {
        $input = $request->input();
        $bar = $this->service->createBar($input['fooId'] ?? null, $input['comment'] ?? null);
        return $this->created($bar, 'bar.show', ['barId' => $bar['id']]);
    }

    public function updateBar(string $barId, Request $request): array {
        return $this->service->updateBar($barId, $request->input()['comment'] ?? null);
    }

    public function deleteBar(string $barId): Response {
        $this->service->deleteBar($barId);
        return new Response('', 204);
    }

    public function barsOf(string $fooId): array {
        return $this->service->barsOf($fooId);
    }

    public function createFooWithBar(Request $request): Response {
        $input = $request->input();
        $ids = $this->service->createFooWithBar($input['fooMessage'] ?? null, $input['barComment'] ?? null);
        return $this->created($ids, 'foobar.show', ['fooId' => $ids['fooId']]);
    }

    /** 201 with the address of the new resource. */
    private function created(array $body, string $route, array $parameters): Response {
        return Response::json($body, 201, ['Location' => $this->routes->url($route, $parameters)]);
    }
}
