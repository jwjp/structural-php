<?php

namespace Workshop\Shelf;

use Workshop\Query;
use function Workshop\{expect, expectException};

$is = static function (string $sql, array $values, Query $query, string $what): void {
    expect($sql, $query->sql(), "{$what}: the SQL");
    expect($values, $query->values(), "{$what}: the values");
};

return [
    'title' => 'Query builder',
    'goal' => 'Write SQL from method calls without ever putting a value into the text.',
    'compare' => 'system/QueryBuilder.php',
    'steps' => [
        [
            'title' => 'Everything from one table',
            'task' => '(new Query("books"))->sql() returns "SELECT * FROM books", and values() returns [].',
            'hint' => 'Keep the table name in a property.',
            'check' => static fn () => $is('SELECT * FROM books', [], new Query('books'), 'A plain query'),
        ],
        [
            'title' => 'One condition',
            'task' => 'where("id", "=", 7) adds " WHERE id = ?". The 7 goes to values(), never into the SQL.',
            'hint' => 'Collect the conditions in one array and the values in another. Return the query from where(), so calls can be chained.',
            'check' => static fn () => $is('SELECT * FROM books WHERE id = ?', [7], (new Query('books'))->where('id', '=', 7), 'One condition'),
        ],
        [
            'title' => 'Several conditions',
            'task' => 'Further where() calls are joined with AND, in order.',
            'hint' => 'implode(" AND ", $conditions).',
            'check' => static fn () => $is(
                'SELECT * FROM books WHERE author = ? AND year > ?',
                ["'; DROP TABLE books; --", 1999],
                (new Query('books'))->where('author', '=', "'; DROP TABLE books; --")->where('year', '>', 1999),
                'Two conditions'
            ),
        ],
        [
            'title' => 'Names cannot be placeholders',
            'task' => 'A ? works only for values. Table and column names and operators become part of the text, so throw an exception unless they are harmless.',
            'hint' => 'Names: /^[A-Za-z_][A-Za-z0-9_]*$/D. Operators: compare with a fixed list of =, !=, <, <=, > and >=.',
            'check' => static function (): void {
                expectException(static fn () => (new Query('books; DROP TABLE books'))->sql(), 'A dangerous table name');
                expectException(static fn () => (new Query('books'))->where('1=1 OR id', '=', 1)->sql(), 'A dangerous column name');
                expectException(static fn () => (new Query('books'))->where("id\n", '=', 1)->sql(), 'A column name that ends with a line break');
                expectException(static fn () => (new Query('books'))->where('id', '= 1 OR 1 =', 1)->sql(), 'A dangerous operator');
            },
        ],
        [
            'title' => 'Lists',
            'task' => 'whereIn("id", [1, 2, 3]) adds "id IN (?, ?, ?)". "IN ()" is a syntax error, so an empty list adds "1 = 0": nothing is in an empty list.',
            'hint' => 'implode(", ", array_fill(0, count($values), "?")).',
            'check' => static function () use ($is): void {
                $is('SELECT * FROM books WHERE id IN (?, ?, ?)', [1, 2, 3], (new Query('books'))->whereIn('id', [1, 2, 3]), 'A list');
                $is('SELECT * FROM books WHERE id IN (?, ?) AND year = ?', [4, 5, 2000], (new Query('books'))->whereIn('id', [3 => 4, 9 => 5])->where('year', '=', 2000), 'A list with other keys');
                $is('SELECT * FROM books WHERE 1 = 0', [], (new Query('books'))->whereIn('id', []), 'An empty list');
            },
        ],
        [
            'title' => 'Reuse a query',
            'task' => 'Two queries made from the same start must not affect each other. where() must return a changed copy.',
            'hint' => '$copy = clone $this; change the copy and return it.',
            'check' => static function () use ($is): void {
                $new = (new Query('books'))->where('year', '>', 2020);
                $ada = $new->where('author', '=', 'Ada');
                $new->whereIn('id', [1]);
                $is('SELECT * FROM books WHERE year > ?', [2020], $new, 'The first query');
                $is('SELECT * FROM books WHERE year > ? AND author = ?', [2020, 'Ada'], $ada, 'The second query');
            },
        ],
    ],
];
