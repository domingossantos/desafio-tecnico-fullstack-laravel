<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Reembolsos' }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <header>
        <a href="{{ url('/') }}"><strong>Reembolsos</strong></a>
        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <span>{{ auth()->user()->name }}</span>
                <button class="secondary">Sair</button>
            </form>
        @endauth
    </header>
    <main>{{ $slot }}</main>
</body>
</html>
