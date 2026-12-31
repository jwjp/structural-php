@extends('layout')

@section('title'){{ $trace['method'] }} {{ $trace['path'] }}@endsection

@section('content')
<h1><code>{{ $trace['method'] }} {{ $trace['path'] }}</code></h1>
<p>Answered <strong class="status-{{ intdiv($trace['status'], 100) }}">{{ $trace['status'] }}</strong> in {{ number_format($total, 1) }} ms.
Each row runs inside the row it is indented under. Open a row for details.</p>

<ul class="legend">
@foreach($counts as $type => $count)
    <li><span class="type type-{{ $type }}">{{ $type }}</span> {{ $count }} × {{ $types[$type][0] }}.
        <a href="https://github.com/jwjp/structural-php/blob/main/docs/{{ $types[$type][1] }}.md">Read more</a></li>
@endforeach
</ul>

<ol class="spans">
@foreach($children[-1] as $span)
    @include('partials/span')
@endforeach
</ol>
@endsection
