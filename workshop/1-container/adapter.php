<?php

namespace App\system;

use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The framework's container on top of yours.
 *
 * Yours builds objects, runs factories and shares singletons. Method injection
 * and ready-made instances are not part of the lesson, so they are done here.
 */
class Container {
    /** @var array<string, array{shared: bool}> The X-ray reads this. */
    protected array $bindings = [];

    /** @var array<string, mixed> */
    protected array $instances = [];

    private readonly \Workshop\Container $yours;

    public function __construct() {
        $this->instances[self::class] = $this;
        // When your container needs another object, it calls get() on itself. This sends the call
        // through the framework's container, so the X-ray sees every object and instances are found.
        $this->yours = new class ($this) extends \Workshop\Container {
            public function __construct(private readonly Container $__framework) {
                if (method_exists(parent::class, '__construct')) {
                    parent::__construct();
                }
            }

            public function get(string $id): mixed {
                return $this->__framework->get($id);
            }

            public function __yours(string $id): mixed {
                return parent::get($id);
            }
        };
    }

    public function instance(string $id, mixed $value): static {
        unset($this->bindings[$id]);
        $this->instances[$id] = $value;
        return $this;
    }

    public function singleton(string $id, callable $factory): static {
        return $this->register('singleton', $id, $factory);
    }

    public function bind(string $id, callable $factory): static {
        return $this->register('bind', $id, $factory);
    }

    private function register(string $method, string $id, callable $factory): static {
        unset($this->instances[$id]);
        $this->bindings[$id] = ['shared' => $method === 'singleton'];
        $this->yours->{$method}($id, fn (): mixed => $factory($this));
        return $this;
    }

    public function has(string $id): bool {
        return $this->isRegistered($id) || (class_exists($id) && (new ReflectionClass($id))->isInstantiable());
    }

    public function get(string $id): mixed {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        // The framework fills "?PDO $pdo = null" when PDO is registered. In the lesson, the default wins.
        return !isset($this->bindings[$id]) && $this->hasOptionalService($id) ? $this->make($id) : $this->yours->__yours($id);
    }

    public function make(string $class, array $parameters = []): object {
        $constructor = (new ReflectionClass($class))->getConstructor();
        return $constructor === null ? new $class() : new $class(...$this->arguments($constructor, $parameters));
    }

    public function call(callable|array $callable, array $parameters = []): mixed {
        $reflection = is_array($callable) ? new ReflectionMethod(...$callable) : new ReflectionFunction($callable(...));
        return $callable(...$this->arguments($reflection, $parameters));
    }

    private function isRegistered(string $id): bool {
        return array_key_exists($id, $this->instances) || isset($this->bindings[$id]);
    }

    private function hasOptionalService(string $class): bool {
        foreach (class_exists($class) ? (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] : [] as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isDefaultValueAvailable() && $type instanceof ReflectionNamedType && $this->isRegistered($type->getName())) {
                return true;
            }
        }
        return false;
    }

    private function arguments(ReflectionFunctionAbstract $function, array $parameters): array {
        $arguments = [];
        foreach ($function->getParameters() as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
            $arguments[] = match (true) {
                array_key_exists($name, $parameters) => $parameters[$name],
                $class !== null && $this->isRegistered($class) => $this->get($class),
                $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
                $class !== null => $this->get($class),
                default => throw new ContainerException("Cannot resolve parameter \${$name} of {$function->getName()}()."),
            };
        }
        return $arguments;
    }
}
