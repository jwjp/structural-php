<?php

namespace App\Models\Sample;

use App\system\Database;
use App\system\QueryBuilder;
use PDO;

/**
 * Reads and writes the sample tables. The foo queries are written by hand with
 * PDO; the bar queries do the same kind of work with the query builder.
 *
 * Rows are soft-deleted: a row with a deleted_at value counts as missing.
 */
class SampleModel extends Database {
    public const PAGE_SIZE = 50;

    public function foos(int $page): array {
        $statement = $this->pdo->prepare('SELECT * FROM foo WHERE deleted_at IS NULL ORDER BY id DESC LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function foo(int $id): ?array {
        $statement = $this->pdo->prepare('SELECT * FROM foo WHERE id = :id AND deleted_at IS NULL');
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetch() ?: null;
    }

    public function createFoo(string $message): int {
        $this->pdo->prepare('INSERT INTO foo (message) VALUES (:message)')->execute([':message' => $message]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateFoo(int $id, string $message): void {
        $this->pdo->prepare('UPDATE foo SET message = :message, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL')
            ->execute([':message' => $message, ':id' => $id]);
    }

    public function deleteFoo(int $id): bool {
        $statement = $this->pdo->prepare('UPDATE foo SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL');
        $statement->execute([':id' => $id]);
        return $statement->rowCount() > 0;
    }

    public function bars(int $page): array {
        return $this->queryBuilder()->table('bar')->select('*')
            ->where('deleted_at', 'IS', null)
            ->orderBy('id', 'DESC')
            ->limit(self::PAGE_SIZE)
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->exec();
    }

    /** The bars of one foo, newest first. */
    public function barsOf(int $fooId): array {
        return $this->queryBuilder()->table('foo f')->select('b.*')
            ->join('bar b', 'INNER', 'b.foo_id', '=', 'f.id')
            ->where('f.id', '=', $fooId)
            ->where('f.deleted_at', 'IS', null)
            ->where('b.deleted_at', 'IS', null)
            ->orderBy('b.id', 'DESC')
            ->exec();
    }

    public function bar(int $id): ?array {
        return $this->queryBuilder()->table('bar')->select('*')
            ->where('id', '=', $id)
            ->where('deleted_at', 'IS', null)
            ->exec()[0] ?? null;
    }

    public function createBar(int $fooId, string $comment): int {
        return (int) $this->queryBuilder()->table('bar')->insert(['foo_id' => $fooId, 'comment' => $comment])->exec();
    }

    public function updateBar(int $id, string $comment): void {
        $this->queryBuilder()->table('bar')
            ->update(['comment' => $comment, 'updated_at' => gmdate('Y-m-d H:i:s')])
            ->where('id', '=', $id)
            ->where('deleted_at', 'IS', null)
            ->exec();
    }

    public function deleteBar(int $id): bool {
        return $this->queryBuilder()->table('bar')
            ->update(['deleted_at' => gmdate('Y-m-d H:i:s')])
            ->where('id', '=', $id)
            ->where('deleted_at', 'IS', null)
            ->exec() > 0;
    }

    /**
     * Creates both rows or neither.
     *
     * @return array{fooId: int, barId: int}
     */
    public function createFooWithBar(string $message, string $comment): array {
        return $this->queryBuilder()->transaction(static function (QueryBuilder $query) use ($message, $comment): array {
            $fooId = (int) $query->table('foo')->insert(['message' => $message])->exec();
            $barId = (int) $query->table('bar')->insert(['foo_id' => $fooId, 'comment' => $comment])->exec();
            return ['fooId' => $fooId, 'barId' => $barId];
        });
    }
}
