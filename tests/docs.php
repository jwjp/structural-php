<?php

/** Every walkthrough exists in Korean with the same structure, and links inside the repository lead somewhere. */
return (static function (): array {
    $root = dirname(__DIR__);
    $pages = array_map(basename(...), glob("{$root}/docs/*.md"));
    $tests = [];
    foreach ($pages as $page) {
        $tests["{$page} and its Korean version have the same structure"] = static function () use ($root, $page): void {
            $structure = static function (string $file): array {
                $text = str_replace("\r\n", "\n", (string) file_get_contents($file));
                $code = preg_match_all('/^```(\w+)$/m', $text, $match);
                $prose = preg_replace('/^```.*?^```$/ms', '', $text);
                return ['code' => $code ? $match[1] : [], 'headings' => preg_match_all('/^#+ /m', $prose),
                    'items' => preg_match_all('/^(?:- |\d+\. )/m', $prose), 'rows' => preg_match_all('/^\|/m', $prose)];
            };
            testSame($structure("{$root}/docs/{$page}"), $structure("{$root}/docs/ko/{$page}"));
        };
    }
    $tests['links between files work'] = static function () use ($root): void {
        foreach ([...glob("{$root}/*.md"), ...glob("{$root}/docs/*.md"), ...glob("{$root}/docs/ko/*.md"), "{$root}/workshop/README.md"] as $file) {
            $prose = preg_replace('/^```.*?^```$/ms', '', str_replace("\r\n", "\n", (string) file_get_contents($file)));
            preg_match_all('/\]\((?!https?:|#)([^)#\s]+)/', $prose, $match);
            foreach ($match[1] as $link) {
                testTrue(file_exists(dirname($file) . '/' . $link), basename($file) . " links to {$link}, which does not exist.");
            }
        }
    };
    return $tests;
})();
