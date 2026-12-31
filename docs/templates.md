# Template engine

[한국어](ko/templates.md) · Code: [`system/View/`](../system/View/) · Tests: [`tests/view.php`](../tests/view.php) · Example: [`views/`](../views/)

## Why not plain PHP views

Plain PHP views work, but every output needs `htmlspecialchars(...)`, and forgetting it once is an XSS bug. Layouts need manual header and footer includes. The previous views also lived in `public/`, so the web server could request them directly.

The engine makes the safe choice the short one, and moves templates out of the web root to `views/`.

## Syntax

```text
{{ $title }}                     escaped output
{!! $trustedHtml !!}             raw output, only for HTML you built yourself
{{-- comment --}}                removed from the output
@{{ $title }}                    printed literally as {{ $title }}
@@if                             printed literally as @if

@if($a) ... @elseif($b) ... @else ... @endif
@foreach($items as $item) ... @endforeach

@extends('layouts/app')
@section('content') ... @endsection
@yield('title', 'Default title')
@include('partials/row', ['extra' => 1])
```

A directive is recognised only when it does not follow a letter, digit or `@`, so `mail@example.com` stays text. Put a space or line break before a directive that follows text. The closing directives (`@endif`, `@endforeach`, `@endsection`) may follow text directly.

## Compiling

`Compiler::compile()` scans the template once with one regular expression that has an alternative for each kind of tag. Whatever matches first at a position is replaced:

| Template | PHP |
| --- | --- |
| `{{-- x --}}` | nothing |
| `@{{ x }}` | `{{ x }}` |
| `{!! x !!}` | `<?= x ?>` |
| `{{ x }}` | `<?= $__view->e(x) ?>` |
| `@if($a)` | `<?php if ($a): ?>` |

An earlier version made one pass per tag. Each pass also saw the output of the previous ones, so `{{ 'use @if(x)' }}` was compiled twice and came out broken. Scanning once removes that whole class of bugs.

The other directives work like `@if`. The argument pattern matches balanced parentheses and skips parentheses inside quoted strings, so `@foreach(array_filter($xs, fn ($x) => $x !== ')') as $x)` works.

Two details matter more than they look:

- **Line breaks.** PHP swallows a line break directly after `?>`. That is welcome after `@if(...)` but not after `{{ $name }}`, so output tags print the line break themselves.
- **Line numbers.** The compiled file has exactly as many lines as the template, and its last comment names the template. An exception on line 12 of the compiled file is therefore on line 12 of the template (`View::sourceOf()`).

The compiler also keeps a stack of open blocks, so a missing `@endif` is reported with the line of its `@if`.

The result is written to `.runtime/views/<sha1>.php` and reused until the template file changes. A temporary file plus `rename()` means a concurrent request never includes half a file.

## Layouts and sections

Rendering `sample/index`, which starts with `@extends('layouts/app')`:

1. The child runs first. `@section('content')` starts an output buffer and `@endsection` stores what was captured. Text outside sections is discarded.
2. `@extends` only records the layout name; the layout runs after the child finishes.
3. The layout's `@yield('content')` prints the stored section. Sections were escaped when they were rendered, so `@yield` does not escape again; a default value is escaped.
4. If the layout itself extends another layout, the loop continues. The first definition of a section wins, so a child overrides its parents.

## Trust boundary

Expressions inside `{{ }}` and directive parentheses are PHP code. Templates must come from your repository, never from users or the database.

## What a production engine adds

A real tokenizer and parser instead of a regular expression, template inheritance with `parent()` blocks, filters (`{{ name|upper }}`), automatic context-aware escaping for attributes, JavaScript and URLs, and sandboxing for untrusted templates.
