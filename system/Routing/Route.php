<?php

namespace App\system\Routing;

use App\system\Middleware\Middleware;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * One declared route: an HTTP method, a path pattern and a controller action.
 *
 * Path segments written as {name} capture one URL segment, and {name:regex}
 * only matches segments that fit the expression, e.g. {id:\d+}. The captured
 * values are passed to the action as named arguments.
 */
class Route {
    /** {name} or {name:regex}; the regex may contain one level of braces, as in {year:\d{4}}. */
    public const PLACEHOLDER = '/\{([A-Za-z_][A-Za-z0-9_]*)(?::((?:[^{}]|\{[^{}]*\})+))?\}/';

    /** @var list<string|Middleware|Closure> */
    private array $middleware = [];
    private ?string $name = null;
    private string $pattern;

    /** @param array{0: class-string, 1: string} $action */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $action,
        private readonly Routes $routes,
        private readonly string $namePrefix = ''
    ) {
        $this->pattern = self::compile($path);
    }

    /** Turns "/foo/{id:\d+}" into "#^/foo/(?P<id>\d+)$#D", refusing paths that could never match. */
    private static function compile(string $path): string {
        $pattern = '';
        $names = [];
        $offset = 0;
        preg_match_all(self::PLACEHOLDER, $path, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as [[$placeholder, $position], [$name], [$constraint]]) {
            if (isset($names[$name])) {
                throw new InvalidArgumentException("Route {$path} uses the parameter {{$name}} twice.");
            }
            $names[$name] = true;
            $pattern .= self::literal(substr($path, $offset, $position - $offset), $path);
            $pattern .= "(?P<{$name}>" . ($constraint === null ? '[^/]+' : str_replace('#', '\#', $constraint)) . ')';
            $offset = $position + strlen($placeholder);
        }
        $pattern = '#^' . $pattern . self::literal(substr($path, $offset), $path) . '$#D';
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException("Route {$path} contains an invalid expression.");
        }
        return $pattern;
    }

    private static function literal(string $text, string $path): string {
        if (strpbrk($text, '{}') !== false) {
            throw new InvalidArgumentException("Route {$path} has a malformed placeholder. Use {name} or {name:regex} with letters, digits and _ in the name.");
        }
        return preg_quote($text, '#');
    }

    /** Names the route so URLs can be generated with Routes::url(). Group name prefixes are added. */
    public function name(string $name): static {
        if ($this->name !== null) {
            throw new LogicException("Route {$this->method} {$this->path} is already named '{$this->name}'.");
        }
        $name = $this->namePrefix . $name;
        $this->name = $name;
        $this->routes->registerName($name, $this);
        return $this;
    }

    public function getName(): ?string {
        return $this->name;
    }

    /** Adds middleware that runs only for this route, after group and global middleware. */
    public function middleware(string|Middleware|Closure ...$middleware): static {
        $this->middleware = [...$this->middleware, ...$middleware];
        return $this;
    }

    /** @return list<string|Middleware|Closure> */
    public function getMiddleware(): array {
        return $this->middleware;
    }

    /**
     * Returns the captured parameters when $path matches, otherwise null.
     *
     * @return array<string, string>|null
     */
    public function match(string $path): ?array {
        if (!preg_match($this->pattern, $path, $matches)) {
            return null;
        }
        $parameters = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $parameters[$key] = rawurldecode($value);
            }
        }
        return $parameters;
    }
}
