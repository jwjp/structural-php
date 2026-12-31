<?php

namespace Workshop\Door;

use Workshop\Guard;
use function Workshop\expect;

/** What PHP keeps for one visitor. The browser only has the id, in a cookie. */
class Session {
    /** @var array<string, mixed> Like $_SESSION. */
    public array $data = [];
    private int $id = 1;

    public function id(): string {
        return "session-{$this->id}";
    }

    /** Like session_regenerate_id(true): the same data under a new id. */
    public function renew(): void {
        $this->id++;
    }
}

return [
    'title' => 'Login sessions and CSRF',
    'goal' => 'Accept changes only from your own forms, and keep a login in the right hands.',
    // The framework itself has no sessions.
    'compare' => 'https://github.com/jwjp/php-mvc/blob/main/Controller/Csrf.php',
    'steps' => [
        [
            'title' => 'A secret for each session',
            'task' => 'Browsers send cookies along even when another site submits a form to yours. A secret that only your pages know tells the two apart. token() returns at least 32 random letters or digits, and different sessions get different ones.',
            'hint' => 'bin2hex(random_bytes(32)). Do not use rand(), uniqid() or md5(time()): an attacker can guess them.',
            'check' => static function (): void {
                $token = (new Guard(new Session()))->token();
                expect(1, preg_match('/^[A-Za-z0-9]{32,}$/D', $token), "The token must be at least 32 letters or digits. It was: {$token}");
                expect(false, $token === (new Guard(new Session()))->token(), 'Two sessions must not share a token; both have the same one');
            },
        ],
        [
            'title' => 'The same secret on every page',
            'task' => 'A visitor may have several forms open. Keep the token in $session->data, so that the next request, with a new Guard, returns the same one.',
            'hint' => 'return $this->session->data["token"] ??= bin2hex(random_bytes(32));',
            'check' => static function (): void {
                $session = new Session();
                $token = (new Guard($session))->token();
                expect($token, (new Guard($session))->token(), 'The token in the next request');
            },
        ],
        [
            'title' => 'Check changes, not visits',
            'task' => 'allows($method, $fields) decides about a request. GET, HEAD and OPTIONS only read, so they always pass. Everything else needs the right token in $fields["_token"].',
            'hint' => 'Compare with hash_equals($known, $given). Unlike ===, it takes equally long for every wrong token, so its time gives nothing away.',
            'check' => static function (): void {
                $guard = new Guard(new Session());
                $token = $guard->token();
                foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
                    expect(true, $guard->allows($method, []), "{$method} without a token");
                }
                foreach (['POST', 'PUT', 'DELETE'] as $method) {
                    expect(true, $guard->allows($method, ['_token' => $token]), "{$method} with the right token");
                    expect(false, $guard->allows($method, ['_token' => str_repeat('0', strlen($token))]), "{$method} with a wrong token");
                }
            },
        ],
        [
            'title' => 'Expect nonsense',
            'task' => 'Attackers do not fill in forms politely. A missing token, an empty one, or a list instead of a text must be refused without an error, also when the session has no token yet.',
            'hint' => '$given = $fields["_token"] ?? null; then check is_string($given) before hash_equals(). Compare with $this->token(), which is never empty.',
            'check' => static function (): void {
                foreach (['a missing token' => [], 'an empty token' => ['_token' => ''], 'a list' => ['_token' => ['x']], 'null' => ['_token' => null]] as $what => $fields) {
                    expect(false, (new Guard(new Session()))->allows('POST', $fields), "POST with {$what}, new session");
                    $guard = new Guard(new Session());
                    $guard->token();
                    expect(false, $guard->allows('POST', $fields), "POST with {$what}");
                }
            },
        ],
        [
            'title' => 'A new id at login',
            'task' => 'An attacker can give a visitor a session id they know, and wait for the login. login($user) stores the name for user(), and replaces both the session id and the token, so old copies are worthless.',
            'hint' => '$this->session->renew() replaces the id. unset() the token, and token() makes a new one. user() returns null when nobody is logged in.',
            'check' => static function (): void {
                $session = new Session();
                $guard = new Guard($session);
                [$id, $token] = [$session->id(), $guard->token()];
                expect(null, $guard->user(), 'The user before the login');
                $guard->login('ada');
                expect('ada', (new Guard($session))->user(), 'The user in the next request');
                expect(false, $session->id() === $id, 'The session id must change; it is still the old one');
                expect(false, $guard->allows('POST', ['_token' => $token]), 'POST with the token from before the login');
                expect(true, $guard->allows('POST', ['_token' => $guard->token()]), 'POST with the new token');
            },
        ],
        [
            'title' => 'Leave nothing behind',
            'task' => 'logout() removes everything in $session->data, not only the name: the next person at this computer must not find a shopping cart. It replaces the id as well.',
            'hint' => 'Assign an empty array and call renew().',
            'check' => static function (): void {
                $session = new Session();
                $guard = new Guard($session);
                $guard->login('ada');
                $session->data['cart'] = ['book'];
                $id = $session->id();
                $guard->logout();
                expect(null, $guard->user(), 'The user after the logout');
                expect([], $session->data, 'The data after the logout');
                expect(false, $session->id() === $id, 'The session id must change; it is still the old one');
            },
        ],
    ],
];
