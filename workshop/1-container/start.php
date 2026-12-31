<?php

namespace Workshop;

class Container {
    /** Returns the object for $id, usually a class name. */
    public function get(string $id): mixed {
        throw new \LogicException('get() is not written yet.');
    }
}
