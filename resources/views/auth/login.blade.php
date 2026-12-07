@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <div class="login-wrap">
        <h1>LedgerLens</h1>
        <p class="lead">Invoice checking and document Q&amp;A on your own server.</p>

        <form class="card" method="POST" action="{{ url('/login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary" type="submit">Sign in</button>
        </form>
    </div>
@endsection
