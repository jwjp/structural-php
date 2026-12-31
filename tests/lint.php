<?php

$root = dirname(__DIR__);
$files = [];
foreach (['system', 'src', 'public', 'tests', 'database', 'workshop', 'playground/php'] as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        "{$root}/{$directory}", FilesystemIterator::SKIP_DOTS
    ));
    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
array_push($files, "{$root}/bin/migrate", "{$root}/bin/console", "{$root}/bin/workshop");
sort($files);

// Each check is its own PHP process, so run a few of them side by side.
$failed = false;
foreach (array_chunk($files, 8) as $chunk) {
    $running = [];
    foreach ($chunk as $file) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, '-l', $file], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to launch PHP lint.');
        }
        $running[] = [$process, $pipes[1]];
    }
    foreach ($running as [$process, $output]) {
        $text = stream_get_contents($output);
        fclose($output);
        if (proc_close($process) !== 0) {
            fwrite(STDERR, $text);
            $failed = true;
        }
    }
}
if ($failed) {
    exit(1);
}
echo count($files) . " PHP files passed syntax checks.\n";
