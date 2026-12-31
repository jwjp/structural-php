<?php

use App\Application;
use App\system\Database\Migrator;
use App\system\Request;

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/workshop/parts.php';

/**
 * The framework must answer the same with the workshop's solutions in place of its own classes.
 *
 * PHP cannot load a class twice, so every combination runs in its own process:
 * "php tests/parts.php <lesson,lesson>" prints what the application answered.
 */
$combination = $argv[1] ?? null;
if ($combination !== null) {
    $files = [];
    foreach (array_filter(explode(',', $combination)) as $lesson) {
        $files[$lesson] = dirname(__DIR__) . "/workshop/{$lesson}/solution.php";
    }
    Workshop\plugIn($files);
    // Expected failures are logged; one of this script itself must be seen.
    ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    ini_set('display_errors', '1');

    $kernel = Application::create(debug: true);
    (new Migrator($kernel->container()->get(PDO::class), dirname(__DIR__) . '/database/migrations'))->migrate();
    $answers = [];
    foreach ([
        ['GET', '/'], ['POST', '/foobar', ['fooMessage' => '<a>', 'barComment' => 'b']], ['GET', '/foo'], ['HEAD', '/foo'], ['GET', '/foobar/1'],
        ['PUT', '/foo/1', ['message' => 'x']], ['POST', '/foo', ['message' => '']], ['DELETE', '/bar/1'], ['GET', '/foo/abc'],
        ['PATCH', '/foo'], ['OPTIONS', '/foo'], ['GET', '/missing'],
    ] as $request) {
        [$method, $path, $body] = [...$request, []];
        foreach (['text/html', '*/*'] as $accept) {
            $response = $kernel->handle(new Request($method, $path, [], $body, ['accept' => $accept]));
            // "compile" depends on what is cached already.
            $recorded = $kernel->tracer()->spans();
            $spans = array_map(static fn (array $span): string => "{$span['type']} {$span['label']} in " . ($span['parent'] === null ? 'nothing' : $recorded[$span['parent']]['label']),
                array_values(array_filter($recorded, static fn (array $span): bool => $span['type'] !== 'compile')));
            $trace = $kernel->handle(new Request('GET', (string) $response->header('X-Trace')));
            $headers = array_diff_key($response->headers, ['X-Trace' => 0]);
            ksort($headers);
            $answers["{$method} {$path} {$accept}"] = [
                'status' => $response->status,
                'headers' => $headers,
                'body' => preg_replace(['/\d{4}-\d\d-\d\d \d\d:\d\d:\d\d/', '/\s+/'], '', $response->body),
                'spans' => $spans,
                'trace' => $trace->status,
            ];
        }
    }
    echo json_encode($answers, JSON_THROW_ON_ERROR);
    exit;
}

if (!extension_loaded('pdo_sqlite')) {
    echo "SKIP parts: enable pdo_sqlite.\n";
    exit(0);
}

// An extension enabled with "php -d" must be passed on; one from php.ini must not be loaded twice.
exec(escapeshellarg(PHP_BINARY) . ' -m', $modules);
$command = [PHP_BINARY, ...(in_array('pdo_sqlite', $modules, true) ? [] : ['-d', 'extension=pdo_sqlite']), __FILE__];
$environment = ['DB_DRIVER' => 'sqlite', 'DB_PATH' => ':memory:'] + getenv();

$lessons = array_keys(Workshop\PARTS);
$running = [];
foreach (['', ...$lessons, implode(',', $lessons)] as $combination) {
    $process = proc_open([...$command, $combination], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $environment);
    $running[$combination] = [$process, $pipes[1]];
}
$answers = array_map(static function (array $job): array {
    $output = (string) stream_get_contents($job[1]);
    fclose($job[1]);
    proc_close($job[0]);
    return json_decode($output, true) ?? ['output' => "Not JSON: {$output}"];
}, $running);

$original = array_shift($answers);
$tests = ['the framework itself answers' => static function () use ($original): void {
    testSame(24, count($original), $original['output'] ?? 'Answers');
    testSame([200, 201, 204, 400, 404, 405], array_values(array_unique((static function (array $statuses): array {
        sort($statuses);
        return $statuses;
    })(array_column($original, 'status')))));
    foreach ($original as $request => $answer) {
        testSame(200, $answer['trace'], "The X-ray of {$request}");
    }
}];
foreach ($answers as $combination => $given) {
    $tests["same answers with {$combination}"] = static function () use ($original, $given): void {
        testTrue(!isset($given['output']), $given['output'] ?? '');
        foreach ($original as $request => $answer) {
            testSame($answer, $given[$request] ?? $given, $request);
        }
    };
}
exit(testRun($tests));
