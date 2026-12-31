@extends('layout')

@section('title')Requests@endsection

@section('content')
<h1>Requests</h1>
@if($traces === [])
    <p>Nothing yet. Open <a href="/">the home page</a> or send a request, then reload this page.</p>
@else
    <table>
        <thead><tr><th>Request</th><th>Status</th><th>Time</th><th>SQL</th><th>At (UTC)</th></tr></thead>
        <tbody>
        @foreach($traces as $id => $trace)
            <tr>
                <td><a href="/_trace/{{ $id }}"><code>{{ $trace['method'] }} {{ $trace['path'] }}</code></a></td>
                <td class="status-{{ intdiv($trace['status'], 100) }}">{{ $trace['status'] }}</td>
                <td>{{ number_format($trace['time'], 1) }} ms</td>
                <td>{{ $trace['sql'] }}</td>
                <td>{{ gmdate('H:i:s', $trace['at']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
@endsection
