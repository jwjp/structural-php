<li>
    <details>
        <summary>
            <span class="type type-{{ $span['type'] }}">{{ $span['type'] }}</span>
            <code class="label">{{ $span['label'] }}</code>
            @if($span['failed'])<span class="failed">threw</span>@endif
            <span class="time">{{ number_format($span['time'], 2) }} ms</span>
            <svg class="bar" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect x="{{ round($span['start'] / $total * 100, 2) }}" width="{{ max(0.6, round($span['time'] / $total * 100, 2)) }}" height="8"/></svg>
        </summary>
        <dl>
        @foreach($span['detail'] as $key => $value)
            <dt>{{ $key }}</dt>
            <dd>@include('partials/value', ['value' => $value])</dd>
        @endforeach
        @if($span['detail'] === [])<dt>No details</dt>@endif
        </dl>
    </details>
    @if(isset($children[$span['id']]))
        <ol>
        @foreach($children[$span['id']] as $child)
            @include('partials/span', ['span' => $child])
        @endforeach
        </ol>
    @endif
</li>
