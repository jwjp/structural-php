<?php

namespace App\system\Debug;

use App\system\View\View;

/** Shows templates, layouts and partials, and when a template had to be compiled. */
class TracingView extends View {
    public function __construct(string $viewsPath, string $cachePath, private readonly Tracer $tracer) {
        parent::__construct($viewsPath, $cachePath);
    }

    protected function evaluate(string $name, array $data): string {
        return $this->tracer->span(
            'template',
            $name,
            fn (): string => parent::evaluate($name, $data),
            ['variables' => array_map(get_debug_type(...), $data)]
        );
    }

    protected function compile(string $name, string $source): string {
        return $this->tracer->span('compile', $name, fn (): string => parent::compile($name, $source));
    }
}
