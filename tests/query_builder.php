<?php

use App\system\QueryBuilder;

function testPdo(): PDO {
    return new class extends PDO {
        public function __construct() {
        }
    };
}

return [
    'builds deterministic parameterized select queries' => static function (): void {
        $debug = (new QueryBuilder(testPdo()))
            ->table('foo f')
            ->select('f.id', 'COUNT(*) AS total')
            ->join('bar b', 'LEFT', 'b.foo_id', '=', 'f.id')
            ->where('f.id', '=', 7)
            ->where('f.deleted_at', 'IS', null)
            ->groupBy('f.id')
            ->having('COUNT(*)', '>', 0)
            ->orderBy('f.id', 'DESC')
            ->limit(10)
            ->offset(5)
            ->debug();

        testSame(
            'SELECT f.id, COUNT(*) AS total FROM foo f LEFT JOIN bar b ON b.foo_id = f.id WHERE f.id = :p1 AND f.deleted_at IS NULL GROUP BY f.id HAVING COUNT(*) > :p2 ORDER BY f.id DESC LIMIT 10 OFFSET 5',
            $debug['query']
        );
        testSame([':p1' => 7, ':p2' => 0], $debug['params']);
    },
    'resets query state when a new table is selected' => static function (): void {
        $qb = new QueryBuilder(testPdo());
        $qb->table('foo')->select('id')->where('id', '=', 1)->debug();
        $debug = $qb->table('bar')->select('id')->debug();
        testSame('SELECT id FROM bar', $debug['query']);
        testSame([], $debug['params']);
    },
    'rejects unsafe identifiers and IS values' => static function (): void {
        testThrows(fn () => (new QueryBuilder(testPdo()))->table('foo; DROP TABLE foo')->select('id')->debug(), InvalidArgumentException::class);
        testThrows(fn () => (new QueryBuilder(testPdo()))->table('foo')->select('id')->where('deleted_at', 'IS', 'NULL')->debug(), InvalidArgumentException::class);
        testThrows(fn () => (new QueryBuilder(testPdo()))->table('foo')->select('id')->orderBy('id', 'RAND()'), InvalidArgumentException::class);
    },
    'requires where clauses for writes' => static function (): void {
        testThrows(fn () => (new QueryBuilder(testPdo()))->table('foo')->delete()->debug(), InvalidArgumentException::class);
        testThrows(fn () => (new QueryBuilder(testPdo()))->table('foo')->delete()->where('password', '=', ['secret', 'PASSWORD'])->debug(), InvalidArgumentException::class);
    },
    'accepts booleans in IS conditions' => static function (): void {
        testSame('SELECT id FROM foo WHERE a IS TRUE AND b IS NOT FALSE',
            (new QueryBuilder(testPdo()))->table('foo')->select('id')->where('a', 'IS', true)->where('b', 'IS NOT', false)->debug()['query']);
    },
    'list conditions never treat a value as an option name' => static function (): void {
        $debug = (new QueryBuilder(testPdo()))->table('foo')->select('id')->where('kind', 'IN', ['email', 'password'])->debug();
        testSame('SELECT id FROM foo WHERE kind IN (:p1, :p2)', $debug['query']);
        testSame([':p1' => 'email', ':p2' => 'password'], $debug['params']);
    },
    'an offset without a limit is valid SQL' => static function (): void {
        testSame('SELECT id FROM foo LIMIT ' . PHP_INT_MAX . ' OFFSET 5',
            (new QueryBuilder(testPdo()))->table('foo')->select('id')->offset(5)->debug()['query']);
    },
    'refuses conditions and clauses it would otherwise ignore' => static function (): void {
        $qb = static fn (): QueryBuilder => (new QueryBuilder(testPdo()))->table('foo');
        testThrows(fn () => $qb()->delete()->where('id', '>', 1)->limit(1)->debug(), InvalidArgumentException::class);
        testThrows(fn () => $qb()->update(['a' => 1])->where('id', '>', 1)->orderBy('id', 'ASC')->debug(), InvalidArgumentException::class);
        testThrows(fn () => $qb()->select('id')->where('a', '=', null), InvalidArgumentException::class);
        testThrows(fn () => $qb()->select('id')->where('a', '=', [1, 2, 3]), InvalidArgumentException::class);
        testThrows(fn () => $qb()->select('id')->having('a', '=', ['x', 'PASSWORD']), InvalidArgumentException::class);
        testThrows(fn () => $qb()->insert(['a' => [1, 2, 3]]), InvalidArgumentException::class);
    },
];
