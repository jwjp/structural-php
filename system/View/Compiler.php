<?php

namespace App\system\View;

/**
 * Compiles template syntax into plain PHP.
 *
 *     {{ $value }}             escaped output
 *     {!! $html !!}            raw output (only for HTML you built yourself)
 *     {{-- note --}}           comment, removed from the output
 *     @{{ literal }}           prints "{{ literal }}" unchanged; @@if prints "@if"
 *     @if(...) @elseif(...) @else @endif
 *     @foreach(...) @endforeach
 *     @extends('layout')  @section('name') ... @endsection  @yield('name', 'default')
 *     @include('partial', ['extra' => 1])
 *
 * The template is scanned once, from start to end, and every match is replaced
 * where it stands. Replacements are never scanned again, so "@if" inside a
 * string stays a string. The compiled file keeps the template's line numbers,
 * which is why a PHP error on line 12 can be shown as line 12 of the template.
 *
 * Expressions inside {{ }} and directive parentheses are PHP, so templates are
 * trusted code. Never compile a template string that came from a user.
 */
class Compiler {
    /** Part of the cache key: raise it when the generated PHP changes. */
    public const VERSION = 2;

    private const STRING = '\'(?:\\\\.|[^\'\\\\])*+\'|"(?:\\\\.|[^"\\\\])*+"';

    private const PATTERN = '~
          (?<comment> \{\{-- .*? --\}\} )
        | @(?<literal> \{\{ .*? \}\} | \{!! .*? !!\} | @(?=[a-z]) )
        | \{!! (?<raw>  (?: [^\'"!] | ' . self::STRING . ' | !(?!!\}) )*+ ) !!\} (?<rawEnd>  \r?\n )?
        | \{\{ (?<echo> (?: [^\'"}] | ' . self::STRING . ' | \}(?!\}) )*+ ) \}\} (?<echoEnd> \r?\n )?
        | (?: (?<![\w@]) @(?=else) | (?<!@) @(?=end) ) (?<block> else | endif | endforeach | endsection ) \b
        | (?<![\w@]) @(?<directive> if | elseif | foreach | extends | section | yield | include ) \b
            (?: [ \t]* (?<args> \( (?: [^()\'"] | ' . self::STRING . ' | (?&args) )*+ \) ) )? (?<directiveEnd> \r?\n )?
        | (?<unclosed> \{\{ | \{!! )
        ~xs';

    /** Closing directive => the directive it closes. */
    private const CLOSES = ['endif' => 'if', 'endforeach' => 'foreach', 'endsection' => 'section'];

    public function compile(string $template): string {
        /** @var list<array{0: string, 1: int}> $open Blocks waiting for their closing directive, with their line. */
        $open = [];
        $php = preg_replace_callback(self::PATTERN, function (array $match) use ($template, &$open): string {
            $line = substr_count($template, "\n", 0, $match[0][1]) + 1;
            $part = array_map(static fn (array $group): ?string => $group[0], $match);
            return match (true) {
                // Keep the line breaks inside PHP tags: no output, same line numbers.
                $part['comment'] !== null => str_contains($part['comment'], "\n")
                    ? '<?php ' . str_repeat("\n", substr_count($part['comment'], "\n")) . '?>' : '',
                $part['literal'] !== null => $part['literal'],
                $part['raw'] !== null => $this->output($this->expression($part['raw'], $line), $part['rawEnd']),
                $part['echo'] !== null => $this->output('$__view->e(' . $this->expression($part['echo'], $line) . ')', $part['echoEnd']),
                $part['block'] !== null => $this->block($part['block'], $line, $open),
                $part['directive'] !== null => $this->directive($part['directive'], $part['args'], $part['directiveEnd'], $line, $open),
                default => throw new TemplateException("'{$part['unclosed']}' is never closed (line {$line}). Write @{$part['unclosed']} to print it."),
            };
        }, $template, flags: PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        if ($php === null) {
            throw new TemplateException('The template could not be scanned: ' . preg_last_error_msg() . '.');
        }
        if ($open !== []) {
            [$name, $line] = array_pop($open);
            throw new TemplateException("@{$name} on line {$line} is missing @end{$name}.");
        }
        return $php;
    }

    /**
     * An echo tag. PHP swallows a line break directly after "?>", so when one
     * follows the tag it is printed explicitly.
     */
    private function output(string $expression, ?string $lineBreak): string {
        return $lineBreak === null ? "<?= {$expression} ?>" : "<?= {$expression}, \"\\n\" ?>\n";
    }

    private function expression(string $expression, int $line): string {
        if (trim($expression) === '') {
            throw new TemplateException("Empty output tag on line {$line}.");
        }
        return $expression;
    }

    /** Directives without arguments. */
    private function block(string $name, int $line, array &$open): string {
        $expected = self::CLOSES[$name] ?? 'if';
        if (($open[array_key_last($open) ?? 0][0] ?? null) !== $expected) {
            throw new TemplateException("@{$name} on line {$line} has no matching @{$expected}.");
        }
        if ($name === 'else') {
            return '<?php else: ?>';
        }
        array_pop($open);
        return $name === 'endsection' ? '<?php $__view->stopSection(); ?>' : "<?php {$name}; ?>";
    }

    private function directive(string $name, ?string $args, ?string $lineBreak, int $line, array &$open): string {
        $args = $args === null ? '' : substr($args, 1, -1);
        if (trim($args) === '') {
            throw new TemplateException("@{$name} on line {$line} needs arguments in parentheses.");
        }
        if ($name === 'elseif' && ($open[array_key_last($open) ?? 0][0] ?? null) !== 'if') {
            throw new TemplateException("@elseif on line {$line} has no matching @if.");
        }
        if (in_array($name, self::CLOSES, true)) {
            $open[] = [$name, $line];
        }
        return match ($name) {
            'yield' => $this->output("\$__view->yieldSection({$args})", $lineBreak),
            // Passes the current variables (minus internal ones) plus any extras to the partial.
            'include' => $this->output("\$__view->include(\$__view->scope(get_defined_vars()), {$args})", $lineBreak),
            'extends' => "<?php \$__view->extend({$args}); ?>{$lineBreak}",
            'section' => "<?php \$__view->startSection({$args}); ?>{$lineBreak}",
            default => "<?php {$name} ({$args}): ?>{$lineBreak}",
        };
    }
}
