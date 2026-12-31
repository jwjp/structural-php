<?php

namespace Workshop;

class Compiler {
    private const PATTERN = '/
          \{\{ (?<echo> .+? ) \}\}
        | (?<!\w)@(?<open> if | foreach ) \s* (?<args> \( (?: [^()] | (?&args) )* \) )
        | @(?<close> endif | endforeach ) \b
        | (?<!\w)@(?<else> else ) \b
        /xs';

    /** Turns a template into PHP source code. */
    public function compile(string $template): string {
        return preg_replace_callback(self::PATTERN, static fn (array $match): string => match (true) {
            $match['echo'] !== null => "<?= htmlspecialchars((string) ({$match['echo']}), ENT_QUOTES) ?>",
            $match['open'] !== null => "<?php {$match['open']} {$match['args']}: ?>",
            $match['close'] !== null => "<?php {$match['close']}; ?>",
            default => '<?php else: ?>',
        }, $template, flags: PREG_UNMATCHED_AS_NULL);
    }
}
