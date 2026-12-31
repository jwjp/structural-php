<?php

return [
    'title' => '쿼리 빌더',
    'goal' => '값을 SQL 문장에 직접 넣지 않고, 메서드 호출로 SQL을 만듭니다.',
    'steps' => [
        [
            '테이블 하나의 모든 것',
            '(new Query("books"))->sql()은 "SELECT * FROM books"를, values()는 []를 돌려줍니다.',
            '테이블 이름을 속성에 보관하세요.',
        ],
        [
            '조건 하나',
            'where("id", "=", 7)은 " WHERE id = ?"를 덧붙입니다. 7은 values()로 가야 하며 SQL에 들어가면 안 됩니다.',
            '조건과 값을 서로 다른 배열에 모으세요. 호출을 이어 쓸 수 있도록 where()에서 쿼리를 돌려주세요.',
        ],
        [
            '여러 조건',
            'where()를 더 부르면 순서대로 AND로 이어집니다.',
            'implode(" AND ", $conditions)',
        ],
        [
            '이름에는 물음표를 쓸 수 없다',
            '?는 값에만 쓸 수 있습니다. 테이블과 열의 이름, 연산자는 문장의 일부가 되므로, 안전하지 않으면 예외를 던지세요.',
            '이름은 /^[A-Za-z_][A-Za-z0-9_]*$/D로 확인하세요. 연산자는 =, !=, <, <=, >, >= 목록과 비교하세요.',
        ],
        [
            '목록',
            'whereIn("id", [1, 2, 3])은 "id IN (?, ?, ?)"를 덧붙입니다. "IN ()"은 문법 오류이므로 빈 목록이면 "1 = 0"을 덧붙이세요. 빈 목록에는 아무것도 들어 있지 않으니까요.',
            'implode(", ", array_fill(0, count($values), "?"))',
        ],
        [
            '쿼리 다시 쓰기',
            '같은 쿼리에서 갈라져 나온 두 쿼리가 서로 영향을 주면 안 됩니다. where()는 바뀐 복사본을 돌려줘야 합니다.',
            '$copy = clone $this;로 복사하고, 복사본을 바꿔서 돌려주세요.',
        ],
    ],
    'messages' => [
        'the SQL' => 'SQL',
        'the values' => '값',
        'A plain query' => '조건 없는 쿼리',
        'One condition' => '조건 하나',
        'Two conditions' => '조건 두 개',
        'A dangerous table name' => '위험한 테이블 이름',
        'A dangerous column name' => '위험한 열 이름',
        'A column name that ends with a line break' => '줄바꿈으로 끝나는 열 이름',
        'A dangerous operator' => '위험한 연산자',
        'A list' => '목록',
        'A list with other keys' => '키가 다른 목록',
        'An empty list' => '빈 목록',
        'The first query' => '첫 번째 쿼리',
        'The second query' => '두 번째 쿼리',
    ],
];
