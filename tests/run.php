<?php

require __DIR__ . '/bootstrap.php';

$tests = [];
foreach (['config', 'container', 'router', 'view', 'query_builder', 'sample', 'debug', 'docs'] as $suite) {
    $cases = require __DIR__ . "/{$suite}.php";
    foreach ($cases as $name => $test) {
        $tests["{$suite}: {$name}"] = $test;
    }
}
exit(testRun($tests));
