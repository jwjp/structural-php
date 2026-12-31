{{-- A page that extends the layout and fills its sections. --}}
@extends('layouts/app')

@section('title')structural-php@endsection

@section('content')
<h1>structural-php</h1>
<p>A small PHP framework to take apart. This page went through the container, the middleware pipeline, the router and the template engine.</p>

@if($debug)
    <p><a href="/_trace"><strong>See what happened inside each request</strong></a></p>
@else
    <p class="note">Debug mode is off. Set <code>DEBUG = "true"</code> under <code>[APP]</code> to record requests.</p>
@endif

<h2>Send a write request</h2>
<form method="post" action="/foobar">
    <input name="fooMessage" value="Hello" maxlength="150" required aria-label="foo message">
    <input name="barComment" value="World" maxlength="150" required aria-label="bar comment">
    <button>POST /foobar</button>
</form>
<p class="note">It creates two rows in one transaction. Read them at <a href="/foo">/foo</a> and <a href="/bar">/bar</a>.</p>

<h2>Sample API</h2>
<table>
    <thead><tr><th>Method</th><th>Path</th><th>Route name</th></tr></thead>
    <tbody>
    @foreach($endpoints as $endpoint)
        @include('partials/endpoint', ['readOnly' => $readOnly])
    @endforeach
    </tbody>
</table>

@if($readOnly)
    <p class="note">Read-only mode is on: write requests return 503.</p>
@else
    <p class="note">Write requests are accepted. Set <code>READ_ONLY = "true"</code> under <code>[APP]</code> to block them.</p>
@endif
@endsection
