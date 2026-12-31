<?php

namespace Workshop\Ledger;

use Workshop\Migrator;
use function Workshop\{expect, expectException};

/** Remembers which migrations ran, like the `migrations` table of a real database. */
class History {
    /** @var array<string, int> */
    private array $batches = [];

    /** @return array<string, int> The batch number of each migration that ran. */
    public function all(): array {
        return $this->batches;
    }

    public function add(string $name, int $batch): void {
        $this->batches[$name] = $batch;
    }

    public function remove(string $name): void {
        unset($this->batches[$name]);
    }
}

/** Migrations that only write down what they did. */
function migrations(array &$log, string ...$names): array {
    $migrations = [];
    foreach ($names as $name) {
        $migrations[$name] = [
            'up' => static function () use (&$log, $name): void {
                $log[] = "+{$name}";
            },
            'down' => static function () use (&$log, $name): void {
                $log[] = "-{$name}";
            },
        ];
    }
    return $migrations;
}

return [
    'title' => 'Migrations',
    'goal' => 'Bring every database to the same state, one recorded change at a time.',
    'compare' => 'system/Database/Migrator.php',
    'steps' => [
        [
            'title' => 'Run everything',
            'task' => '$migrations is a list such as ["01_users" => ["up" => function, "down" => function]]. migrate() calls every "up" and returns the names that ran.',
            'hint' => 'foreach ($this->migrations as $name => $migration), then ($migration["up"])().',
            'check' => static function (): void {
                $log = [];
                expect(['01_users', '02_posts'], (new Migrator(migrations($log, '01_users', '02_posts'), new History()))->migrate(), 'The names returned');
                expect(['+01_users', '+02_posts'], $log, 'What ran');
            },
        ],
        [
            'title' => 'Order by name',
            'task' => 'Files may be found in any order, but posts can only refer to users when users exist. Run the migrations in the order of their names. That is why real names start with a date.',
            'hint' => 'ksort($migrations, SORT_STRING) in the constructor.',
            'check' => static function (): void {
                $log = [];
                expect(['01_users', '02_posts', '10_tags'], (new Migrator(migrations($log, '10_tags', '02_posts', '01_users'), new History()))->migrate(), 'The names returned');
                expect(['+01_users', '+02_posts', '+10_tags'], $log, 'What ran');
            },
        ],
        [
            'title' => 'Run each one once',
            'task' => 'Write down in $history what ran, and skip it the next time. A migration that a colleague adds later must still run, even when its name comes first.',
            'hint' => '$this->history->add($name, 1) records a name, and isset($this->history->all()[$name]) tells whether it ran.',
            'check' => static function (): void {
                $log = [];
                $history = new History();
                (new Migrator(migrations($log, '02_posts'), $history))->migrate();
                expect([], (new Migrator(migrations($log, '02_posts'), $history))->migrate(), 'The second run has nothing to do');
                expect(['01_users'], (new Migrator(migrations($log, '01_users', '02_posts'), $history))->migrate(), 'Only the added migration is new');
                expect(['+02_posts', '+01_users'], $log, 'What ran');
            },
        ],
        [
            'title' => 'Stop at a failure',
            'task' => 'When an "up" throws, let the exception through. What ran before it stays recorded, the failed one is not recorded, and nothing after it runs. After a repair, migrate() continues there.',
            'hint' => 'Record each migration right after it ran, not all of them at the end.',
            'check' => static function (): void {
                $log = [];
                $history = new History();
                $broken = migrations($log, '01_users', '02_posts', '03_tags');
                $broken['02_posts']['up'] = static fn () => throw new \RuntimeException('no such table');
                expectException(static fn () => (new Migrator($broken, $history))->migrate(), 'The failure must not be hidden');
                expect(['01_users'], array_keys($history->all()), 'What is recorded after the failure');
                expect(['+01_users'], $log, 'What ran');
                expect(['02_posts', '03_tags'], (new Migrator(migrations($log, '01_users', '02_posts', '03_tags'), $history))->migrate(), 'After the repair');
            },
        ],
        [
            'title' => 'Undo the last batch',
            'task' => 'All migrations of one migrate() call are a batch: the first call is batch 1, the next one that runs something is batch 2. rollback() calls "down" for the latest batch, newest first, removes the records and returns the names.',
            'hint' => 'The next number is max([0, ...array_values($all)]) + 1. array_keys($all, $batch, true) finds the names of a batch; sort them and use array_reverse().',
            'check' => static function (): void {
                $log = [];
                $history = new History();
                (new Migrator(migrations($log, '02_posts'), $history))->migrate();
                $migrator = new Migrator(migrations($log, '01_users', '02_posts', '03_tags'), $history);
                $migrator->migrate();
                expect(['02_posts' => 1, '01_users' => 2, '03_tags' => 2], $history->all(), 'The batch numbers');
                $log = [];
                expect(['03_tags', '01_users'], $migrator->rollback(), 'The first rollback');
                expect(['-03_tags', '-01_users'], $log, 'What ran');
                expect(['02_posts'], $migrator->rollback(), 'The second rollback');
                expect([], $migrator->rollback(), 'Nothing is left to undo');
                expect([], $history->all(), 'What is recorded at the end');
            },
        ],
        [
            'title' => 'Notice a missing file',
            'task' => 'The history names a migration that is not in the list, for example because you switched branches. migrate() and rollback() must throw an exception that contains its name, before they change anything.',
            'hint' => 'array_diff_key($this->history->all(), $this->migrations) is what is recorded but missing.',
            'check' => static function (): void {
                $log = [];
                $history = new History();
                $history->add('01_users', 1);
                $history->add('02_posts', 1);
                $migrator = new Migrator(migrations($log, '02_posts', '03_tags'), $history);
                foreach (['migrate', 'rollback'] as $method) {
                    $message = expectException($migrator->{$method}(...), "{$method}(): 01_users is missing")->getMessage();
                    expect(true, str_contains($message, '01_users'), "The message must name the missing migration. It was: {$message}");
                    expect([], $log, 'What ran');
                }
            },
        ],
    ],
];
