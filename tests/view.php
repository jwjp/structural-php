<?php

use App\system\View\Compiler;
use App\system\View\TemplateException;
use App\system\View\View;

/** A temporary directory that is deleted when the test run ends. */
function viewTempDir(): string {
    $root = sys_get_temp_dir() . '/structural-view-' . bin2hex(random_bytes(4));
    register_shutdown_function(static function () use ($root): void {
        if (!is_dir($root)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($root);
    });
    return $root;
}

/** Creates a throwaway views directory with the given templates. */
function viewWith(array $templates): View {
    $root = viewTempDir();
    foreach ($templates as $name => $source) {
        $path = "{$root}/views/{$name}.tpl";
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $source);
    }
    return new View("{$root}/views", "{$root}/cache");
}

return [
    'escapes {{ }} and leaves {!! !!} raw' => static function (): void {
        $view = viewWith(['page' => '{{ $name }}|{!! $html !!}|{{ $flag }}|{{-- hidden --}}|@{{ $name }}']);
        testSame(
            '&lt;b&gt;&quot;Ada&quot;&#039;|<i>ok</i>|1||{{ $name }}',
            $view->renderToString('page', ['name' => '<b>"Ada"\'', 'html' => '<i>ok</i>', 'flag' => true])
        );
    },
    'compiles control structures with nested parentheses and strings' => static function (): void {
        // A directive must not follow a letter or digit, so "mail@example.com" and "x@if" stay text.
        $view = viewWith(['list' => "@foreach(array_filter(\$items, fn (\$i) => \$i !== ')') as \$item)[{{ \$item }}]@endforeach"
            . " @if(count(\$items) > 2) many @elseif(count(\$items) === 2) two @else few @endif mail@example.com x@if(1)"]);
        testSame('[a][b]  many  mail@example.com x@if(1)', $view->renderToString('list', ['items' => ['a', ')', 'b']]));
        testSame('[a][b]  two  mail@example.com x@if(1)', $view->renderToString('list', ['items' => ['a', 'b']]));
    },
    'layouts receive sections, defaults and nested layouts' => static function (): void {
        $view = viewWith([
            'base' => '<title>@yield(\'title\', \'Default & co\')</title><main>@yield(\'content\')</main>',
            'two-column' => "@extends('base')@section('content')<aside>@yield('side', 'none')</aside>@yield('body')@endsection",
            'page' => "@extends('two-column')@section('body')<p>{{ \$text }}</p>@endsection ignored outside sections",
        ]);
        testSame(
            '<title>Default &amp; co</title><main><aside>none</aside><p>&lt;hi&gt;</p></main>',
            $view->renderToString('page', ['text' => '<hi>'])
        );
    },
    'includes share variables and accept extras' => static function (): void {
        $view = viewWith([
            'row' => '<li>{{ $prefix }}{{ $item }}</li>',
            'list' => "@foreach(\$items as \$item)@include('row', ['prefix' => '#'])@endforeach",
        ]);
        testSame('<li>#1</li><li>#2</li>', $view->renderToString('list', ['items' => [1, 2]]));
    },
    'recompiles changed templates and rejects bad names' => static function (): void {
        $root = viewTempDir();
        mkdir("{$root}/views", 0775, true);
        file_put_contents("{$root}/views/page.tpl", 'one');
        $view = new View("{$root}/views", "{$root}/cache");
        testSame('one', $view->renderToString('page'));
        file_put_contents("{$root}/views/page.tpl", 'two');
        touch("{$root}/views/page.tpl", time() + 5);
        clearstatcache();
        testSame('two', $view->renderToString('page'));
        testThrows(fn () => $view->renderToString('../page'), TemplateException::class);
        testThrows(fn () => $view->renderToString('missing'), TemplateException::class);
    },
    'several processes may create the cache at the same time' => static function (): void {
        $root = viewTempDir();
        mkdir("{$root}/views", 0775, true);
        file_put_contents("{$root}/views/page.tpl", 'one');
        file_put_contents("{$root}/render.php", '<?php require $argv[1];
            while (microtime(true) < (float) $argv[4]);
            echo (new App\\system\\View\\View($argv[2], $argv[3]))->renderToString("page");');
        for ($round = 0; $round < 3; $round++) {
            $start = (string) (microtime(true) + 0.3);
            $running = [];
            for ($i = 0; $i < 6; $i++) {
                $command = [PHP_BINARY, "{$root}/render.php", __DIR__ . '/bootstrap.php', "{$root}/views", "{$root}/cache{$round}/views", $start];
                $running[] = [proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes), $pipes[1]];
            }
            foreach ($running as [$process, $output]) {
                $text = (string) stream_get_contents($output);
                fclose($output);
                proc_close($process);
                testSame('one', $text);
            }
        }
    },
    'reports syntax mistakes and cleans up output buffers' => static function (): void {
        testThrows(fn () => (new Compiler())->compile('@if'), TemplateException::class);
        $level = ob_get_level();
        $view = viewWith(['open' => "@section('a')never closed", 'boom' => "@section('a'){{ throw new RuntimeException('x') }}@endsection"]);
        testThrows(fn () => $view->renderToString('open'), TemplateException::class);
        testThrows(fn () => $view->renderToString('boom'), RuntimeException::class);
        testSame($level, ob_get_level());
    },
    'output is scanned once and directives without arguments leave the text alone' => static function (): void {
        testSame('use @if(x) here', viewWith(['a' => "{{ 'use @if(x) here' }}"])->renderToString('a'));
        testSame(' (none) ', viewWith(['a' => '@if(false)x @else (none) @endif'])->renderToString('a'));
        testSame('}} @if(1) {!! $x !!}', viewWith(['a' => "{{ '}}' }} @@if(1) @{!! \$x !!}"])->renderToString('a'));
    },
    'closing directives may directly follow text' => static function (): void {
        testSame('yes', viewWith(['a' => '@if(true)yes@endif'])->renderToString('a'));
        testSame('me@else.example x@@endif', viewWith(['a' => 'me@else.example x@@@endif'])->renderToString('a'));
    },
    'line breaks after output tags are kept' => static function (): void {
        testSame("a\nb\nc", viewWith(['a' => "{{ 'a' }}\n{!! 'b' !!}\nc"])->renderToString('a'));
    },
    'compiled files keep the line numbers of the template' => static function (): void {
        $view = viewWith(['a' => "{{-- two\nlines --}}\n@if(true)\n{{ 'ok' }}\n{{ throw new LogicException('here') }}\n@endif"]);
        testThrows(fn () => $view->renderToString('a'), LogicException::class, static function (LogicException $e): void {
            testSame(5, $e->getLine());
            testTrue(str_ends_with((string) View::sourceOf($e->getFile()), '/views/a.tpl'));
        });
        testSame(null, View::sourceOf(__FILE__));
    },
    'unbalanced blocks name the line' => static function (): void {
        foreach ([
            "\n@if(1)\nx" => '@if on line 2 is missing @endif.',
            "x\n\n@endforeach" => '@endforeach on line 3 has no matching @foreach.',
            '@if(1) @foreach([] as $a) @endif' => '@endif on line 1 has no matching @if.',
            '@elseif(1)' => '@elseif on line 1 has no matching @if.',
            "a\n{{ \$x" => "'{{' is never closed (line 2). Write @{{ to print it.",
            '{{ }}' => 'Empty output tag on line 1.',
        ] as $template => $message) {
            testThrows(fn () => (new Compiler())->compile($template), TemplateException::class, fn ($e) => testSame($message, $e->getMessage()));
        }
    },
];
