<?php

namespace Workshop;

use Workshop\Alarm\HttpError; // has a public $status and a message

class ErrorHandler {
    /** @param \Closure $log Takes one line of text. */
    public function __construct(private \Closure $log) {
    }

    /** @return array{int, string} The status and the text of the answer. */
    public function handle(callable $action): array {
        throw new \LogicException('handle() is not written yet.');
    }
}
