@if($value === [])
<em>none</em>
@elseif(is_array($value))
<ul>
@foreach($value as $name => $item)
    <li><code>{{ $name }}</code> → @if(is_array($item)) @include('partials/value', ['value' => $item]) @else <code>{{ $item === null ? 'null' : $item }}</code> @endif</li>
@endforeach
</ul>
@else
<code>{{ $value === null ? 'null' : $value }}</code>
@endif
