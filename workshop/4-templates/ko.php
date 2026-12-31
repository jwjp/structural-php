<?php

return [
    'title' => '템플릿 컴파일러',
    'goal' => '쓰기 편한 템플릿 문법을 평범한 PHP로 옮깁니다.',
    'steps' => [
        [
            '글은 글 그대로',
            'compile($template)은 PHP 소스 코드를 돌려줍니다. 특별한 문법이 없는 HTML은 그 자체로 올바른 PHP입니다.',
            '템플릿을 그대로 돌려주세요.',
        ],
        [
            '값을 안전하게 출력하기',
            '{{ $name }}은 값을 htmlspecialchars()로 출력합니다. 두 종류의 따옴표도 모두 바꿔야 합니다.',
            'preg_replace(\'/\{\{\s*(.+?)\s*\}\}/s\', ...)로 "<?= htmlspecialchars((string) ($1), ENT_QUOTES) ?>"를 만들 수 있습니다.',
        ],
        [
            '조건과 반복',
            '@if(...), @else, @endif, @foreach(...), @endforeach를 지원하세요.',
            'PHP에는 중괄호가 없는 형태가 있습니다. <?php if (...): ?> ... <?php else: ?> ... <?php endif; ?>',
        ],
        [
            '짝이 맞는 괄호',
            '@if(count($items) > 1)에는 괄호가 또 들어 있습니다. 같은 줄에 다른 괄호가 이어지더라도, 지시문을 실제로 닫는 괄호를 찾으세요.',
            '정규식은 자기 자신을 부를 수 있습니다. \((?:[^()]|(?R))*\)는 짝이 맞는 괄호를 찾습니다. 더 큰 정규식 안에서는 그룹에 이름을 붙여 부르세요. (?<args>\((?:[^()]|(?&args))*\))',
        ],
        [
            '다른 글은 건드리지 않기',
            '이메일 주소에도 @가 있지만 지시문이 아닙니다. ada@if.example은 그대로 남아야 합니다.',
            '(?<!\w)@if 같은 후방 탐색은 "글자나 숫자 뒤가 아닐 때"라는 뜻입니다. 닫는 지시문은 글자 바로 뒤에 와도 됩니다.',
        ],
        [
            '한 번만 훑기',
            '{{ \'write @if(true) here\' }}는 지시문처럼 보이는 문자열을 출력합니다. 문자열은 문자열로 남아야 합니다.',
            '문법마다 preg_replace를 한 번씩 쓰면 앞에서 만든 결과를 다시 보게 됩니다. preg_replace_callback() 하나에 \'/ 출력 | 지시문 /x\'처럼 여러 갈래를 넣고, 어느 쪽이 맞았는지는 콜백에서 정하세요.',
        ],
    ],
    'messages' => [
        'The printed page' => '출력된 페이지',
        'Escaped text' => '이스케이프된 글',
        'Two values on one line' => '한 줄에 값 두 개',
        'With a user' => '사용자가 있을 때',
        'Without a user' => '사용자가 없을 때',
        'A loop' => '반복문',
        'Nested parentheses' => '겹친 괄호',
        'Two levels' => '두 단계로 겹친 괄호',
        'An email address' => '이메일 주소',
        'A string that looks like a directive' => '지시문처럼 보이는 문자열',
        'A directive that contains braces' => '중괄호가 들어 있는 지시문',
    ],
];
