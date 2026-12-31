<?php

$requests = [];
foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
    $requests["{$method} without a token"] = "토큰 없는 {$method}";
}
foreach (['POST', 'PUT', 'DELETE'] as $method) {
    $requests["{$method} with the right token"] = "맞는 토큰을 보낸 {$method}";
    $requests["{$method} with a wrong token"] = "틀린 토큰을 보낸 {$method}";
}
foreach (['a missing token' => '토큰이 없는', 'an empty token' => '빈 토큰을 보낸', 'a list' => '목록을 보낸', 'null' => 'null을 보낸'] as $what => $korean) {
    $requests["POST with {$what}"] = "{$korean} POST";
    $requests["POST with {$what}, new session"] = "{$korean} POST, 새 세션";
}

return [
    'title' => '로그인 세션과 CSRF',
    'goal' => '내 폼에서 온 변경만 받아들이고, 로그인을 본인만 쓰게 지킵니다.',
    'steps' => [
        [
            '세션마다 다른 비밀',
            '다른 사이트가 내 사이트로 폼을 보내도 브라우저는 쿠키를 함께 보냅니다. 내 페이지만 아는 비밀이 있으면 둘을 구분할 수 있습니다. token()은 무작위 글자나 숫자를 32자 이상 돌려주고, 세션이 다르면 값도 달라야 합니다.',
            'bin2hex(random_bytes(32)). rand(), uniqid(), md5(time())은 공격자가 짐작할 수 있으므로 쓰지 마세요.',
        ],
        [
            '모든 페이지에서 같은 비밀',
            '방문자는 폼을 여러 개 열어 둘 수 있습니다. 다음 요청에서 새로 만든 Guard도 같은 값을 돌려주도록 토큰을 $session->data에 보관하세요.',
            'return $this->session->data["token"] ??= bin2hex(random_bytes(32));',
        ],
        [
            '방문이 아니라 변경을 검사하기',
            'allows($method, $fields)가 요청을 허락할지 정합니다. GET, HEAD, OPTIONS는 읽기만 하므로 언제나 통과합니다. 나머지는 $fields["_token"]에 맞는 토큰이 있어야 합니다.',
            'hash_equals($known, $given)로 비교하세요. ===와 달리 어떤 틀린 토큰이든 걸리는 시간이 같아서, 시간으로 알아낼 수 있는 것이 없습니다.',
        ],
        [
            '엉뚱한 값에 대비하기',
            '공격자는 폼을 얌전히 채우지 않습니다. 토큰이 없거나, 비어 있거나, 글 대신 목록이 와도 오류 없이 거절해야 합니다. 세션에 아직 토큰이 없을 때도 마찬가지입니다.',
            '$given = $fields["_token"] ?? null;로 읽고, hash_equals()를 부르기 전에 is_string($given)을 확인하세요. 비교 대상은 절대 비어 있지 않은 $this->token()입니다.',
        ],
        [
            '로그인하면 새 id로',
            '공격자는 자기가 아는 세션 id를 방문자에게 심어 놓고 로그인하기를 기다릴 수 있습니다. login($user)은 user()가 돌려줄 이름을 저장하고 세션 id와 토큰을 모두 바꿔서, 예전 값을 쓸모없게 만듭니다.',
            '$this->session->renew()가 id를 바꿉니다. 토큰은 unset()으로 지우면 token()이 새로 만듭니다. 로그인한 사람이 없으면 user()는 null을 돌려줍니다.',
        ],
        [
            '아무것도 남기지 않기',
            'logout()은 이름뿐 아니라 $session->data에 있는 것을 모두 지웁니다. 이 컴퓨터를 다음에 쓰는 사람이 장바구니를 보면 안 되니까요. id도 바꿉니다.',
            '빈 배열을 넣고 renew()를 부르세요.',
        ],
    ],
    'messages' => $requests + [
        'The token must be at least 32 letters or digits. It was' => '토큰은 32자 이상의 글자나 숫자여야 합니다. 받은 토큰',
        'Two sessions must not share a token; both have the same one' => '두 세션의 토큰이 같으면 안 됩니다. 지금은 같습니다',
        'The token in the next request' => '다음 요청의 토큰',
        'The user before the login' => '로그인하기 전의 사용자',
        'The user in the next request' => '다음 요청의 사용자',
        'The session id must change; it is still the old one' => '세션 id가 바뀌어야 합니다. 아직 예전 id입니다',
        'POST with the token from before the login' => '로그인하기 전의 토큰을 보낸 POST',
        'POST with the new token' => '새 토큰을 보낸 POST',
        'The user after the logout' => '로그아웃한 뒤의 사용자',
        'The data after the logout' => '로그아웃한 뒤의 데이터',
    ],
];
