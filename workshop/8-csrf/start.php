<?php

namespace Workshop;

use Workshop\Door\Session;

class Guard {
    /** @param Session $session $session->data is an array like $_SESSION, $session->renew() replaces the id. */
    public function __construct(private Session $session) {
    }

    /** The secret that your own forms send along in a hidden field. */
    public function token(): string {
        throw new \LogicException('token() is not written yet.');
    }

    /** May this request change something? */
    public function allows(string $method, array $fields): bool {
        throw new \LogicException('allows() is not written yet.');
    }

    public function login(string $user): void {
        throw new \LogicException('login() is not written yet.');
    }

    public function user(): ?string {
        throw new \LogicException('user() is not written yet.');
    }

    public function logout(): void {
        throw new \LogicException('logout() is not written yet.');
    }
}
