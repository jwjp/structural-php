<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') · structural-php</title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="stylesheet" href="/assets/css/debug.css">
</head>
<body>
<main class="page wide">
    <nav><a href="/">Home</a> <a href="/_trace">Requests</a></nav>
    @yield('content')
</main>
</body>
</html>
