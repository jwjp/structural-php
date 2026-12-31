@extends('layout')

@section('title')Error@endsection

@section('content')
<p><code>{{ $request->method }} {{ $request->path() }}</code> failed. Only debug mode shows this page.</p>
@foreach($errors as $index => $error)
    @if($index > 0)<p class="note">Caused by:</p>@endif
    <h1 class="error">{{ $error['message'] }}</h1>
    <p><code>{{ $error['class'] }}</code> at <code>{{ $error['file'] }}:{{ $error['line'] }}</code></p>
    @if($error['code'] !== [])
        <ol class="code">
        @foreach($error['code'] as $number => $text)
            <li class="{{ $number + 1 === $error['line'] ? 'here' : '' }}"><span>{{ $number + 1 }}</span><code>{{ $text }}</code></li>
        @endforeach
        </ol>
    @endif
    <details>
        <summary>{{ count($error['calls']) }} calls led here</summary>
        <ol class="calls">
        @foreach($error['calls'] as $call)
            <li><code>{{ $call['call'] }}</code><br><small>{{ $call['at'] }}</small></li>
        @endforeach
        </ol>
    </details>
@endforeach
@endsection
