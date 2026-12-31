<?php

namespace Workshop\Map;

use Workshop\Router;
use function Workshop\expect;

$router = static function (array $routes): Router {
    $router = new Router();
    foreach ($routes as [$method, $path, $name]) {
        $router->add($method, $path, $name);
    }
    return $router;
};

return [
    'title' => 'Router',
    'goal' => 'Find the route for a method and a path, and read the values in the path.',
    'compare' => 'system/Routing/Route.php',
    'steps' => [
        [
            'title' => 'Fixed paths',
            'task' => 'add($method, $path, $name) remembers a route. match($method, $path) returns [$name, []] for the first route that fits, or null.',
            'hint' => 'Store the three values in an array and loop over it.',
            'check' => static function () use ($router): void {
                $routes = $router([['GET', '/', 'home'], ['GET', '/foo', 'list'], ['POST', '/foo', 'create']]);
                expect(['list', []], $routes->match('GET', '/foo'), 'GET /foo');
                expect(['create', []], $routes->match('POST', '/foo'), 'POST /foo');
                expect(null, $routes->match('GET', '/bar'), 'GET /bar');
            },
        ],
        [
            'title' => 'Placeholders',
            'task' => '/foo/{id} fits /foo/7, and match() returns [$name, ["id" => "7"]]. A placeholder covers one segment: it does not contain a slash and is not empty.',
            'hint' => 'Turn the path into a regular expression: replace {id} with (?P<id>[^/]+) using preg_replace(). preg_match() then returns the values by name; keep only the string keys.',
            'check' => static function () use ($router): void {
                $routes = $router([['GET', '/foo/{id}', 'show'], ['GET', '/foo/{fooId}/bar/{barId}', 'nested']]);
                expect(['show', ['id' => '7']], $routes->match('GET', '/foo/7'), 'GET /foo/7');
                expect(['nested', ['fooId' => '7', 'barId' => '9']], $routes->match('GET', '/foo/7/bar/9'), 'GET /foo/7/bar/9');
                expect(null, $routes->match('GET', '/foo/'), 'GET /foo/ has no id');
            },
        ],
        [
            'title' => 'Match all of it, and only it',
            'task' => 'The route /v1.0/foo must not fit /v1x0/foo, /v1.0/foo/more, /old/v1.0/foo or a path that ends with a line break.',
            'hint' => 'Anchor the expression with ^ and $ and use the D modifier. Pass the fixed text through preg_quote(), which also escapes { and }.',
            'check' => static function () use ($router): void {
                $routes = $router([['GET', '/v1.0/foo', 'versioned'], ['GET', '/v1.0/foo/{id}', 'show']]);
                expect(['versioned', []], $routes->match('GET', '/v1.0/foo'), 'GET /v1.0/foo');
                expect(['show', ['id' => '7']], $routes->match('GET', '/v1.0/foo/7'), 'GET /v1.0/foo/7');
                foreach (['/v1x0/foo', '/v1.0/foo/7/more', '/old/v1.0/foo', "/v1.0/foo\n"] as $path) {
                    expect(null, $routes->match('GET', $path), 'GET ' . json_encode($path, JSON_UNESCAPED_SLASHES));
                }
            },
        ],
        [
            'title' => 'Decode the values',
            'task' => 'In a URL, a space is %20 and a slash inside a value is %2F. Return decoded values, but do not let %2F split a segment.',
            'hint' => 'Match first, then call rawurldecode() on each value.',
            'check' => static fn () => expect(
                ['show', ['name' => 'a/b c+d']],
                $router([['GET', '/foo/{name}', 'show']])->match('GET', '/foo/a%2Fb%20c+d'),
                'GET /foo/a%2Fb%20c+d'
            ),
        ],
        [
            'title' => 'Tell 404 and 405 apart',
            'task' => 'allowed($path) returns the methods that fit a path, in the order they were added. A framework answers 405 when the list is not empty, and 404 when it is.',
            'hint' => 'Share the matching code between match() and allowed().',
            'check' => static function () use ($router): void {
                $routes = $router([['GET', '/foo/{id}', 'show'], ['POST', '/foo', 'create'], ['DELETE', '/foo/{id}', 'remove']]);
                expect(['GET', 'DELETE'], $routes->allowed('/foo/7'), 'Methods for /foo/7');
                expect([], $routes->allowed('/bar'), 'Methods for /bar');
            },
        ],
    ],
];
