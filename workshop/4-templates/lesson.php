<?php

namespace Workshop\Page;

use Workshop\Compiler;
use Workshop\Failed;
use function Workshop\expect;

/** Compiles a template, runs the PHP it became, and returns what that printed. */
function render(string $__template, array $__values = []): string {
    $__php = (new Compiler())->compile($__template);
    extract($__values);
    ob_start();
    try {
        eval('?>' . $__php);
        return (string) ob_get_contents();
    } catch (\Throwable $exception) {
        throw new Failed($exception->getMessage() . "\n  template: {$__template}\n  compiled: {$__php}");
    } finally {
        ob_end_clean();
    }
}

return [
    'title' => 'Template compiler',
    'goal' => 'Translate a friendlier template syntax into plain PHP.',
    'compare' => 'system/View/Compiler.php',
    'steps' => [
        [
            'title' => 'Text stays text',
            'task' => 'compile($template) returns PHP source code. HTML without special syntax is already valid PHP.',
            'hint' => 'Return the template unchanged.',
            'check' => static fn () => expect('<p>Hello</p>', render('<p>Hello</p>'), 'The printed page'),
        ],
        [
            'title' => 'Print values safely',
            'task' => '{{ $name }} prints the value with htmlspecialchars(), including both kinds of quotes.',
            'hint' => 'preg_replace(\'/\{\{\s*(.+?)\s*\}\}/s\', ...) can produce "<?= htmlspecialchars((string) ($1), ENT_QUOTES) ?>".',
            'check' => static function (): void {
                expect('<p>Ada</p>', render('<p>{{ $name }}</p>', ['name' => 'Ada']), 'The printed page');
                expect('&lt;b&gt; &quot;x&quot; &#039;y&#039;', render('{{ $text }}', ['text' => '<b> "x" \'y\'']), 'Escaped text');
                expect('1-2', render('{{ $a }}-{{ $b }}', ['a' => 1, 'b' => 2]), 'Two values on one line');
            },
        ],
        [
            'title' => 'Conditions and loops',
            'task' => 'Support @if(...), @else, @endif, @foreach(...) and @endforeach.',
            'hint' => 'PHP has a form without braces: <?php if (...): ?> ... <?php else: ?> ... <?php endif; ?>.',
            'check' => static function (): void {
                $template = '@if($user) Hi {{ $user }} @else Hi stranger @endif';
                expect(' Hi Ada ', render($template, ['user' => 'Ada']), 'With a user');
                expect(' Hi stranger ', render($template, ['user' => null]), 'Without a user');
                expect('[1][2]', render('@foreach($items as $item)[{{ $item }}]@endforeach', ['items' => [1, 2]]), 'A loop');
            },
        ],
        [
            'title' => 'Balanced parentheses',
            'task' => '@if(count($items) > 1) contains parentheses itself. Find the one that really closes the directive, also when other parentheses follow on the same line.',
            'hint' => 'Regular expressions can call themselves: \((?:[^()]|(?R))*\) matches balanced parentheses. As part of a larger expression, name the group and call it: (?<args>\((?:[^()]|(?&args))*\)).',
            'check' => static function (): void {
                expect('many (2)', render('@if(count($items) > 1)many ({{ count($items) }})@endif', ['items' => [1, 2]]), 'Nested parentheses');
                expect('yes', render('@if(max(1, min(2, 3)) === 2)yes@endif'), 'Two levels');
            },
        ],
        [
            'title' => 'Leave other text alone',
            'task' => 'An email address contains @ but is not a directive: ada@if.example stays as it is.',
            'hint' => 'A lookbehind such as (?<!\w)@if says "not after a letter or digit". Closing directives may still follow text.',
            'check' => static fn () => expect('ada@if.example (ok)', render('ada@if.example (ok)'), 'An email address'),
        ],
        [
            'title' => 'Scan once',
            'task' => '{{ \'write @if(true) here\' }} prints a string that happens to look like a directive. It must stay a string.',
            'hint' => 'One preg_replace per syntax looks at the output of the previous one again. Use a single preg_replace_callback() with alternatives, \'/ echo | directive /x\', and decide in the callback which one matched.',
            'check' => static function (): void {
                expect('write @if(true) here', render("{{ 'write @if(true) here' }}"), 'A string that looks like a directive');
                expect('1', render('@if("{{ x }}" !== "")1@endif'), 'A directive that contains braces');
            },
        ],
    ],
];
