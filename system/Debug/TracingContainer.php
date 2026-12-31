<?php

namespace App\system\Debug;

use App\system\Container;
use ReflectionFunction;
use ReflectionMethod;

/** Shows which services were requested, by whom, and where they came from. */
class TracingContainer extends Container {
    public function __construct(private readonly Tracer $tracer) {
        parent::__construct();
    }

    public function get(string $id): mixed {
        $from = match (true) {
            array_key_exists($id, $this->instances) => 'already built',
            isset($this->bindings[$id]) => $this->bindings[$id]['shared'] ? 'factory, then shared' : 'factory, new every time',
            default => 'autowired from its constructor',
        };
        return $this->tracer->span('service', $id, fn (): mixed => parent::get($id), ['from' => $from]);
    }

    public function call(callable|array $callable, array $parameters = []): mixed {
        $reflection = is_array($callable) ? new ReflectionMethod(...$callable) : new ReflectionFunction($callable(...));
        $label = $reflection instanceof ReflectionMethod
            ? $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName() . '()' : 'closure';
        return $this->tracer->span('action', $label, fn (): mixed => parent::call($callable, $parameters), [
            'from the URL' => $parameters,
            'code' => self::location($reflection),
        ], static fn (mixed $result): array => ['returned' => get_debug_type($result)]);
    }

    /** "src/Middleware/ReadOnlyMode.php:27", relative to the project root. */
    public static function location(ReflectionMethod|ReflectionFunction $code): string {
        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
        $file = (string) $code->getFileName();
        return strtr(str_starts_with($file, $root) ? substr($file, strlen($root)) : $file, '\\', '/') . ':' . $code->getStartLine();
    }
}
