<?php

use App\Models\Sample\SampleModel;
use App\Services\Sample\SampleService;
use App\system\HttpException;

/** A model without a database, to test the rules on their own. */
class SampleTestModel extends SampleModel {
    public array $foos = [9 => ['id' => 9, 'message' => 'nine']];

    public function __construct() {
    }

    public function foo(int $id): ?array {
        return $this->foos[$id] ?? null;
    }

    public function createFoo(string $message): int {
        $this->foos[10] = ['id' => 10, 'message' => $message];
        return 10;
    }
}

$status = static fn (int $status): Closure => static fn (HttpException $e) => testSame($status, $e->status());

return [
    'validates ids before calling the model' => static function () use ($status): void {
        $service = new SampleService(new SampleTestModel());
        testSame(['id' => 9, 'message' => 'nine'], $service->foo('9'));
        foreach (['0', '1.2', '', '99999999999999999999', null, ['9'], 0] as $id) {
            testThrows(fn () => $service->foo($id), HttpException::class, $status(400));
        }
    },
    'missing rows are 404, and 422 when only the body refers to them' => static function () use ($status): void {
        $service = new SampleService(new SampleTestModel());
        testThrows(fn () => $service->foo('8'), HttpException::class, $status(404));
        testThrows(fn () => $service->createBar('8', 'hello'), HttpException::class, $status(422));
    },
    'preserves user text without storing escaped HTML' => static function (): void {
        testSame('<b>Hello</b>', (new SampleService(new SampleTestModel()))->createFoo('<b>Hello</b>')['message']);
    },
    'rejects empty or overlong text values' => static function () use ($status): void {
        $service = new SampleService(new SampleTestModel());
        testThrows(fn () => $service->createFoo('   '), HttpException::class, $status(400));
        testThrows(fn () => $service->createFoo(str_repeat('가', 151)), HttpException::class, $status(400));
        testSame(150 * 3, strlen($service->createFoo(str_repeat('가', 150))['message']));
    },
];
