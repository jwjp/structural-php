<?php

namespace App\system\Routing;

use App\system\Middleware\Middleware;
use Closure;

/**
 * A route of the framework that asks your router whether it fits.
 *
 * The framework keeps the list of routes and their middleware. Every route has
 * a router of yours with a single entry. Expressions such as {id:\d+} are not
 * part of the lesson, so they are checked here afterwards.
 */
class Route {
    /** Routes::url() uses it too. */
    public const PLACEHOLDER = '/\{([A-Za-z_][A-Za-z0-9_]*)(?::((?:[^{}]|\{[^{}]*\})+))?\}/';

    private readonly \Workshop\Router $yours;

    /** @var array<string, string> */
    private array $expressions = [];

    /** @var list<string|Middleware|Closure> */
    private array $middleware = [];
    private ?string $name = null;

    /** @param array{0: class-string, 1: string} $action */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $action,
        private readonly Routes $routes,
        private readonly string $namePrefix = ''
    ) {
        $simple = preg_replace_callback(self::PLACEHOLDER, function (array $match): string {
            if (isset($match[2])) {
                $this->expressions[$match[1]] = '#^(?:' . str_replace('#', '\#', $match[2]) . ')$#D';
            }
            return "{{$match[1]}}";
        }, $path);
        $this->yours = new \Workshop\Router();
        $this->yours->add($method, $simple, $path);
    }

    public function name(string $name): static {
        $this->name = $this->namePrefix . $name;
        $this->routes->registerName($this->name, $this);
        return $this;
    }

    public function getName(): ?string {
        return $this->name;
    }

    public function middleware(string|Middleware|Closure ...$middleware): static {
        $this->middleware = [...$this->middleware, ...$middleware];
        return $this;
    }

    /** @return list<string|Middleware|Closure> */
    public function getMiddleware(): array {
        return $this->middleware;
    }

    /** @return array<string, string>|null */
    public function match(string $path): ?array {
        [, $values] = $this->yours->match($this->method, $path) ?? [null, null];
        foreach ($values === null ? [] : $this->expressions as $name => $expression) {
            if (!preg_match($expression, $values[$name])) {
                return null;
            }
        }
        return $values;
    }
}
