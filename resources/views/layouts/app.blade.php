<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'LedgerLens') · LedgerLens</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="{{ route('dashboard') }}">LedgerLens</a>
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Overview</a>
                <a href="{{ route('invoices.index') }}" @class(['active' => request()->routeIs('invoices.*')])>Invoices</a>
                <a href="{{ route('documents.index') }}" @class(['active' => request()->routeIs('documents.*')])>Documents</a>
                <a href="{{ route('questions.index') }}" @class(['active' => request()->routeIs('questions.*')])>Ask</a>
                <a href="{{ route('usage') }}" @class(['active' => request()->routeIs('usage')])>AI usage</a>
            </nav>
            <div class="user">
                <span>{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn-link" type="submit">Sign out</button>
                </form>
            </div>
        </div>
    </header>
@endauth

<main class="container">
    @if (session('status'))
        <div class="alert alert-ok" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-bad" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

@stack('scripts')
</body>
</html>
