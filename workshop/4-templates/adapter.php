<?php

namespace App\system\View;

/**
 * The framework's template compiler on top of yours.
 *
 * Layouts, sections, partials, comments and @elseif are not part of the lesson.
 * They are replaced by marks before your compiler sees the template, and the marks by
 * PHP afterwards.
 */
class Compiler {
    /** Part of the cache key. plugIn() makes it a hash of your file. */
    public const VERSION = \WORKSHOP_COMPILER;

    private const REST = '~
          (?<comment> \{\{-- .*? --\}\} )
        | \{!! (?<raw> .+? ) !!\}
        | @endsection \b (?<end> )
        | (?<![\w@]) @(?<directive> elseif | extends | section | yield | include ) \s*
            (?<args> \( (?: [^()\'"] | \'[^\']*\' | "[^"]*" | (?&args) )* \) )
        ~xs';

    public function compile(string $template): string {
        $marks = [];
        $template = preg_replace_callback(self::REST, static function (array $match) use (&$marks): string {
            $mark = "\x02" . count($marks) . "\x03";
            $args = substr($match['args'] ?? '', 1, -1);
            $marks[$mark] = match (true) {
                $match['comment'] !== null => '',
                $match['raw'] !== null => "<?= {$match['raw']} ?>",
                $match['directive'] === null => '<?php $__view->stopSection(); ?>',
                $match['directive'] === 'elseif' => "<?php elseif ({$args}): ?>",
                $match['directive'] === 'extends' => "<?php \$__view->extend({$args}); ?>",
                $match['directive'] === 'section' => "<?php \$__view->startSection({$args}); ?>",
                $match['directive'] === 'yield' => "<?= \$__view->yieldSection({$args}) ?>",
                default => "<?= \$__view->include(\$__view->scope(get_defined_vars()), {$args}) ?>",
            };
            // Keep the line breaks, so errors still name the right line.
            return $mark . str_repeat("\n", substr_count($match[0], "\n"));
        }, $template, flags: PREG_UNMATCHED_AS_NULL);
        return strtr((new \Workshop\Compiler())->compile($template), $marks);
    }
}
