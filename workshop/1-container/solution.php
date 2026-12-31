<?php

namespace Workshop;

class Container {
    private array $factories = [];
    private array $shared = [];
    private array $objects = [];
    private array $building = [];

    public function bind(string $id, callable $factory): void {
        $this->factories[$id] = $factory;
    }

    public function singleton(string $id, callable $factory): void {
        $this->factories[$id] = $factory;
        $this->shared[$id] = true;
    }

    /** Returns the object for $id, usually a class name. */
    public function get(string $id): mixed {
        if (isset($this->objects[$id])) {
            return $this->objects[$id];
        }
        if (in_array($id, $this->building, true)) {
            throw new \RuntimeException('Circle: ' . implode(' -> ', [...$this->building, $id]));
        }
        $this->building[] = $id;
        try {
            $object = isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->build($id);
        } finally {
            array_pop($this->building);
        }
        if (isset($this->shared[$id])) {
            $this->objects[$id] = $object;
        }
        return $object;
    }

    private function build(string $class): object {
        $arguments = [];
        foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
            } elseif ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
            } else {
                throw new \RuntimeException("Cannot guess \${$parameter->getName()} of {$class}.");
            }
        }
        return new $class(...$arguments);
    }
}
