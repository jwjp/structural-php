<?php

namespace Workshop\Garage;

use Workshop\Container;
use function Workshop\{expect, expectException};

class Engine {
}

class Car {
    public function __construct(public Engine $engine) {
    }
}

class Driver {
    public function __construct(public Car $car, public int $age = 30) {
    }
}

interface Paint {
}

class RedPaint implements Paint {
}

class PaintedCar {
    public function __construct(public Paint $paint) {
    }
}

class NumberPlate {
    public function __construct(public string $text) {
    }
}

class Chicken {
    public function __construct(public Egg $egg) {
    }
}

class Egg {
    public function __construct(public Chicken $chicken) {
    }
}

return [
    'title' => 'Dependency injection container',
    'goal' => 'Build objects together with everything their constructors ask for.',
    'compare' => 'system/Container.php',
    'steps' => [
        [
            'title' => 'Create an object from its class name',
            'task' => 'get(Engine::class) returns a new Engine. Engine has no constructor.',
            'hint' => 'In PHP, "new $id()" works when $id is a string with a class name.',
            'check' => static fn () => expect(true, (new Container())->get(Engine::class) instanceof Engine, 'get(Engine::class) must return an Engine'),
        ],
        [
            'title' => 'Read the constructor and build what it needs',
            'task' => 'Car has the constructor __construct(Engine $engine). get(Car::class) must notice that and pass an Engine.',
            'hint' => '(new ReflectionClass($id))->getConstructor() is null or has getParameters(). For each parameter, $parameter->getType()->getName() is the class to build. Call $this->get() for it, so it works at any depth.',
            'check' => static fn () => expect(true, (new Container())->get(Car::class)->engine instanceof Engine, 'The car must have an engine'),
        ],
        [
            'title' => 'Keep default values',
            'task' => 'Driver has __construct(Car $car, int $age = 30). An int cannot be built, but it has a default.',
            'hint' => 'Look at $parameter->isDefaultValueAvailable() and getDefaultValue() before the type.',
            'check' => static fn () => expect(30, (new Container())->get(Driver::class)->age, 'The age must keep its default'),
        ],
        [
            'title' => 'Let the application decide',
            'task' => 'Nobody can build the interface Paint. bind(Paint::class, $factory) stores a function; get() calls it and passes the container.',
            'hint' => 'Keep an array of factories by id. Check it first in get().',
            'check' => static function (): void {
                $container = new Container();
                $container->bind(Paint::class, static fn (Container $c) => $c->get(RedPaint::class));
                expect(true, $container->get(PaintedCar::class)->paint instanceof RedPaint, 'The bound factory must be used for constructor parameters too');
                expect(false, $container->get(Paint::class) === $container->get(Paint::class), 'bind() must run the factory on every get(); the same object was returned twice');
            },
        ],
        [
            'title' => 'Share one object',
            'task' => 'singleton($id, $factory) works like bind(), but the factory runs once and everyone receives the same object. A database connection is the typical case.',
            'hint' => 'Store the result of the factory in a second array and look there first.',
            'check' => static function (): void {
                $container = new Container();
                $runs = 0;
                $container->singleton(Engine::class, static function () use (&$runs): Engine {
                    $runs++;
                    return new Engine();
                });
                expect(0, $runs, 'The factory must not run before somebody asks');
                expect(true, $container->get(Car::class)->engine === $container->get(Car::class)->engine, 'Both cars must share the engine');
                expect(1, $runs, 'Number of times the factory ran');
            },
        ],
        [
            'title' => 'Fail with a useful message',
            'task' => 'NumberPlate needs a string $text without a default. Throw an exception whose message contains "text" and "NumberPlate".',
            'hint' => '$parameter->getType()->isBuiltin() is true for string, int and so on.',
            'check' => static function (): void {
                $message = expectException(static fn () => (new Container())->get(NumberPlate::class), 'A plain string cannot be guessed')->getMessage();
                expect(true, str_contains($message, 'text') && str_contains($message, 'NumberPlate'), "The message must name the parameter and the class. It was: {$message}");
            },
        ],
        [
            'title' => 'Notice circles',
            'task' => 'A Chicken needs an Egg and an Egg needs a Chicken. Throw an exception whose message contains "Chicken" and "Egg" instead of recursing until PHP gives up.',
            'hint' => 'Keep a list of the ids being built. If get() is asked for one that is already on the list, that is a circle. Remove the id when it is done, also after an exception (finally).',
            'check' => static function (): void {
                $container = new Container();
                $message = expectException(static fn () => $container->get(Chicken::class), 'Chicken and Egg need each other')->getMessage();
                expect(true, str_contains($message, 'Chicken') && str_contains($message, 'Egg'), "The message must show the circle. It was: {$message}");
                $container->bind(Egg::class, static fn () => (new \ReflectionClass(Egg::class))->newInstanceWithoutConstructor());
                expect(true, $container->get(Chicken::class) instanceof Chicken, 'After the failure, the container must still work');
            },
        ],
    ],
];
