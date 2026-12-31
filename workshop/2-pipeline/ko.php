<?php

return [
    'title' => '미들웨어 파이프라인',
    'goal' => '핸들러를 여러 겹으로 감싸서, 그 앞이나 뒤에서 또는 그 대신 일하게 합니다.',
    'steps' => [
        [
            '겹이 없을 때',
            'run($layers, $handler, $request)는 $layers가 비어 있으면 $handler($request)를 호출하고 그 답을 돌려줍니다. 여기서는 요청과 답이 모두 평범한 문자열입니다.',
            '지금은 한 줄이면 됩니다.',
        ],
        [
            '한 겹',
            '겹 하나는 함수 ($request, $next)입니다. $next는 요청을 받아 그보다 안쪽에 있는 것을 모두 실행하는 함수입니다.',
            '한 겹일 때 $next는 핸들러 그 자체입니다.',
        ],
        [
            '여러 겹, 첫 번째가 가장 바깥',
            '[A, B, C]라면 A가 B를, B가 C를, C가 핸들러를 감쌉니다.',
            '안쪽부터 만들어 나가세요. $next = $handler로 시작해서 array_reverse($layers)를 돌며, 이전 $next를 넘겨 그 겹을 호출하는 함수로 $next를 바꿉니다.',
        ],
        [
            '바뀐 요청 넘기기',
            '겹은 다른 요청으로 $next를 호출할 수 있습니다. 그 안쪽에서는 모두 새 요청을 받아야 합니다.',
            '$next로 만드는 함수에 요청을 받을 매개변수가 필요합니다. 그 안에서 처음의 $request를 쓰지 마세요.',
        ],
        [
            '일찍 멈추기, 다시 시도하기',
            '$next를 호출하지 않는 겹은 스스로 답하며, 그 안쪽은 아무것도 실행되면 안 됩니다. 재시도처럼 $next를 두 번 호출할 수도 있습니다.',
            '함수를 겹겹이 만들었다면 이미 됩니다. 카운터나 array_shift()로 목록을 따라가면 $next를 두 번 호출할 때 겹을 건너뜁니다.',
        ],
    ],
    'messages' => [
        'The answer of the handler' => '핸들러의 답',
        'The layer must be able to change the answer' => '겹이 답을 바꿀 수 있어야 합니다',
        'The order of the layers' => '겹의 순서',
        'The changed request must reach the handler' => '바뀐 요청이 핸들러까지 가야 합니다',
        'The first layer answers by itself' => '첫 번째 겹이 스스로 답합니다',
        'Number of times the handler ran' => '핸들러가 실행된 횟수',
        'Calling $next twice must run everything inside twice' => '$next를 두 번 호출하면 안쪽도 모두 두 번 실행되어야 합니다',
    ],
];
