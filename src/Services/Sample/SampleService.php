<?php

namespace App\Services\Sample;

use App\Models\Sample\SampleModel;
use App\system\HttpException;

/**
 * The rules of the sample: validates input and decides what a missing row means.
 * Input arrives as mixed because it comes straight from the request.
 */
class SampleService {
    public function __construct(private readonly SampleModel $model) {
    }

    public function foos(mixed $page): array {
        return $this->model->foos($this->positive($page, 'page'));
    }

    public function foo(mixed $id): array {
        $id = $this->positive($id, 'fooId');
        return $this->model->foo($id) ?? throw new HttpException(404, "foo {$id} does not exist.");
    }

    public function createFoo(mixed $message): array {
        return $this->foo($this->model->createFoo($this->text($message, 'message')));
    }

    public function updateFoo(mixed $id, mixed $message): array {
        // Look first: MySQL reports 0 affected rows both for a missing row and for an unchanged one.
        $foo = $this->foo($id);
        $this->model->updateFoo((int) $foo['id'], $this->text($message, 'message'));
        return $this->foo($id);
    }

    public function deleteFoo(mixed $id): void {
        $id = $this->positive($id, 'fooId');
        if (!$this->model->deleteFoo($id)) {
            throw new HttpException(404, "foo {$id} does not exist.");
        }
    }

    public function bars(mixed $page): array {
        return $this->model->bars($this->positive($page, 'page'));
    }

    public function barsOf(mixed $fooId): array {
        return $this->model->barsOf((int) $this->foo($fooId)['id']);
    }

    public function bar(mixed $id): array {
        $id = $this->positive($id, 'barId');
        return $this->model->bar($id) ?? throw new HttpException(404, "bar {$id} does not exist.");
    }

    public function createBar(mixed $fooId, mixed $comment): array {
        $fooId = $this->positive($fooId, 'fooId');
        $comment = $this->text($comment, 'comment');
        if ($this->model->foo($fooId) === null) {
            // The URL is fine; the body refers to something that is not there.
            throw new HttpException(422, "foo {$fooId} does not exist.");
        }
        return $this->bar($this->model->createBar($fooId, $comment));
    }

    public function updateBar(mixed $id, mixed $comment): array {
        $bar = $this->bar($id);
        $this->model->updateBar((int) $bar['id'], $this->text($comment, 'comment'));
        return $this->bar($id);
    }

    public function deleteBar(mixed $id): void {
        $id = $this->positive($id, 'barId');
        if (!$this->model->deleteBar($id)) {
            throw new HttpException(404, "bar {$id} does not exist.");
        }
    }

    /** @return array{fooId: int, barId: int} */
    public function createFooWithBar(mixed $fooMessage, mixed $barComment): array {
        return $this->model->createFooWithBar($this->text($fooMessage, 'fooMessage'), $this->text($barComment, 'barComment'));
    }

    private function positive(mixed $value, string $field): int {
        $number = is_int($value) || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value))
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        return $number !== false ? $number : throw new HttpException(400, "$field must be a positive integer.");
    }

    private function text(mixed $value, string $field): string {
        if (!is_string($value) || !preg_match('//u', $value) || !preg_match('/[^\s\p{Z}]/u', $value)) {
            throw new HttpException(400, "$field must be a non-empty UTF-8 string.");
        }

        // Count Unicode code points without requiring the mbstring extension.
        if (preg_match_all('/./us', $value) > 150) {
            throw new HttpException(400, "$field must not exceed 150 characters.");
        }

        return $value;
    }
}
