<?php

/** The reference solutions must pass, the starting files must fail at the first step, and bad code must be explained. */

require __DIR__ . '/bootstrap.php';

/** Starts all checks first and reads the answers afterwards, so they run side by side. */
function workshopChecks(array $jobs): array {
    $running = [];
    foreach ($jobs as $name => $job) {
        [$lesson, $file] = $job;
        $command = [PHP_BINARY, '-d', 'memory_limit=-1', dirname(__DIR__) . '/workshop/check.php', $lesson, $file, $job[2] ?? 'en'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        $running[$name] = [$process, $pipes[1]];
    }
    return array_map(static function (array $job): array {
        $output = (string) stream_get_contents($job[1]);
        fclose($job[1]);
        proc_close($job[0]);
        return json_decode($output, true) ?? throw new RuntimeException("Not JSON: {$output}");
    }, $running);
}

$root = dirname(__DIR__) . '/workshop';
$scratch = sys_get_temp_dir() . '/structural-workshop-' . bin2hex(random_bytes(4));
mkdir($scratch);
$write = static function (string $name, string $code) use ($scratch): string {
    file_put_contents("{$scratch}/{$name}.php", $code);
    return "{$scratch}/{$name}.php";
};
$pipeline = static fn (string $body): string => "<?php\nnamespace Workshop;\nclass Pipeline { function run(array \$layers, callable \$handler, string \$request): string {\n{$body}\n} }";

$jobs = [
    'broken syntax' => ['2-pipeline', $write('syntax', "<?php\nclass {")],
    'endless recursion' => ['2-pipeline', $write('recursion', $pipeline('return $this->run($layers, $handler, $request);'))],
    'endless loop' => ['2-pipeline', $write('loop', $pipeline('while (true) {}'))],
    'exit' => ['2-pipeline', $write('exit', $pipeline('exit;'))],
    'korean exit' => ['2-pipeline', "{$scratch}/exit.php", 'ko'],
    'printing' => ['2-pipeline', $write('printing', $pipeline("echo 'debug'; return \$handler(\$request);"))],
    // Walks through a shared list, so calling $next twice skips a layer.
    'shared position' => ['2-pipeline', $write('shared', $pipeline('$i = 0; $next = function ($r) use (&$next, &$i, $layers, $handler) {
        return isset($layers[$i]) ? $layers[$i++]($r, $next) : $handler($r); }; return $next($request);'))],
];
$lessons = array_map('basename', glob("{$root}/*-*", GLOB_ONLYDIR));
foreach ($lessons as $lesson) {
    $jobs["solution {$lesson}"] = [$lesson, "{$root}/{$lesson}/solution.php"];
    $jobs["start {$lesson}"] = [$lesson, "{$root}/{$lesson}/start.php"];
    $jobs["korean {$lesson}"] = [$lesson, "{$root}/{$lesson}/solution.php", 'ko'];
}
$results = workshopChecks($jobs);
array_map('unlink', glob("{$scratch}/*.php"));
rmdir($scratch);

$tests = [];
foreach ($lessons as $lesson) {
    $tests["{$lesson}: the solution passes and the start does not"] = static function () use ($results, $lesson): void {
        $solution = $results["solution {$lesson}"];
        testSame(null, $solution['error']);
        testTrue($solution['total'] >= 5 && $solution['passed'] === $solution['total']);
        $start = $results["start {$lesson}"];
        testSame(0, $start['passed']);
        testTrue(str_contains($start['error'], 'is not written yet.') && $start['step']['hint'] !== '');
    };
}
foreach ($lessons as $lesson) {
    // A passing solution reaches every check, so every text that a check can show was looked up.
    $tests["{$lesson}: the Korean texts are complete"] = static function () use ($results, $root, $lesson): void {
        testSame([], $results["korean {$lesson}"]['untranslated']);
        testSame(null, $results["korean {$lesson}"]['error']);
        $korean = require "{$root}/{$lesson}/ko.php";
        testSame($results["solution {$lesson}"]['total'], count($korean['steps']));
        foreach ([$korean['title'], $korean['goal'], ...array_column($korean['steps'], 0), ...array_column($korean['steps'], 1)] as $text) {
            testTrue(preg_match('/\p{Hangul}/u', $text) === 1, $text);
        }
    };
}
$tests['mistakes are explained instead of crashing the tool'] = static function () use ($results): void {
    testTrue(str_contains($results['broken syntax']['error'], 'syntax error') && str_contains($results['broken syntax']['error'], '(line 2)'));
    testTrue($results['endless recursion']['error'] !== null && $results['endless recursion']['step'] !== null);
    testTrue(str_contains($results['endless loop']['error'], 'Maximum execution time'));
    testTrue(str_contains($results['exit']['error'], 'stopped early'));
    testTrue(str_contains($results['korean exit']['error'], '중간에 멈췄습니다'));
    testSame([1, 'debugdebug'], [$results['printing']['passed'], $results['printing']['output']]);
    testSame(4, $results['shared position']['passed'], 'The last step catches a shared position.');
};
exit(testRun($tests));
