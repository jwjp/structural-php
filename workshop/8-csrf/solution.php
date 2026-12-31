<?php

namespace Workshop;

use Workshop\Door\Session;

class Guard {
    public function __construct(private Session $session) {
    }

    /** The secret that your own forms send along in a hidden field. */
    public function token(): string {
        return $this->session->data['token'] ??= bin2hex(random_bytes(32));
    }

    /** May this request change something? */
    public function allows(string $method, array $fields): bool {
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }
        $given = $fields['_token'] ?? null;
        return is_string($given) && hash_equals($this->token(), $given);
    }

    public function login(string $user): void {
        $this->session->renew();
        unset($this->session->data['token']);
        $this->session->data['user'] = $user;
    }

    public function user(): ?string {
        return $this->session->data['user'] ?? null;
    }

    public function logout(): void {
        $this->session->data = [];
        $this->session->renew();
    }
}
