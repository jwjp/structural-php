<?php

return [
    'title' => '마이그레이션',
    'goal' => '변경을 하나씩 기록하며 모든 데이터베이스를 같은 상태로 맞춥니다.',
    'steps' => [
        [
            '모두 실행하기',
            '$migrations는 ["01_users" => ["up" => 함수, "down" => 함수]] 같은 목록입니다. migrate()는 "up"을 모두 호출하고, 실행한 이름을 돌려줍니다.',
            'foreach ($this->migrations as $name => $migration)로 돌면서 ($migration["up"])()을 호출하세요.',
        ],
        [
            '이름 순서로',
            '파일은 어떤 순서로든 발견될 수 있지만, 글은 사용자가 있어야 사용자를 가리킬 수 있습니다. 이름 순서대로 실행하세요. 실제 이름이 날짜로 시작하는 이유입니다.',
            '생성자에서 ksort($migrations, SORT_STRING)',
        ],
        [
            '한 번씩만 실행하기',
            '실행한 것을 $history에 적어 두고 다음에는 건너뛰세요. 동료가 나중에 추가한 것은 이름이 더 앞이더라도 실행되어야 합니다.',
            '$this->history->add($name, 1)이 이름을 기록하고, isset($this->history->all()[$name])으로 실행했는지 알 수 있습니다.',
        ],
        [
            '실패하면 멈추기',
            '"up"이 예외를 던지면 그대로 내보내세요. 그 전에 실행한 것은 기록에 남고, 실패한 것은 기록하지 않으며, 그 뒤는 실행하지 않습니다. 고친 다음 migrate()를 부르면 거기서 이어집니다.',
            '마지막에 한꺼번에 기록하지 말고, 하나가 끝날 때마다 바로 기록하세요.',
        ],
        [
            '마지막 묶음 되돌리기',
            'migrate() 한 번에 실행한 것들이 한 묶음(batch)입니다. 첫 호출이 1번, 다음에 무언가 실행한 호출이 2번입니다. rollback()은 마지막 묶음의 "down"을 최신 것부터 호출하고, 기록을 지우고, 이름을 돌려줍니다.',
            '다음 번호는 max([0, ...array_values($all)]) + 1입니다. array_keys($all, $batch, true)로 한 묶음의 이름을 찾아, 정렬한 뒤 array_reverse()를 쓰세요.',
        ],
        [
            '없어진 파일 알아채기',
            '브랜치를 바꿨을 때처럼, 기록에는 있는데 목록에는 없는 마이그레이션이 있을 수 있습니다. migrate()와 rollback()은 아무것도 바꾸기 전에 그 이름이 들어 있는 예외를 던져야 합니다.',
            'array_diff_key($this->history->all(), $this->migrations)가 기록에만 있는 것들입니다.',
        ],
    ],
    'messages' => [
        'The names returned' => '돌려준 이름',
        'What ran' => '실행된 것',
        'The second run has nothing to do' => '두 번째에는 할 일이 없어야 합니다',
        'Only the added migration is new' => '추가한 것만 새로 실행되어야 합니다',
        'The failure must not be hidden' => '실패를 숨기면 안 됩니다',
        'What is recorded after the failure' => '실패한 뒤의 기록',
        'After the repair' => '고친 뒤',
        'The batch numbers' => '묶음 번호',
        'The first rollback' => '첫 번째 되돌리기',
        'The second rollback' => '두 번째 되돌리기',
        'Nothing is left to undo' => '더 되돌릴 것이 없어야 합니다',
        'What is recorded at the end' => '마지막에 남은 기록',
        '01_users is missing' => '01_users가 없습니다',
        'The message must name the missing migration. It was' => '메시지에 없어진 마이그레이션의 이름이 있어야 합니다. 받은 메시지',
    ],
];
