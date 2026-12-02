@extends('layouts.app')

@section('tema', 'tema-operativo')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/legal.css') }}?v={{ filemtime(public_path('css/legal.css')) }}">
@endpush

@section('contenido')
    <main class="legal">
        <a class="legal__volver" href="{{ auth()->check() ? url('/dashboard') : route('login') }}">← Volver a LEDGERA</a>
        @yield('legal')
        <p class="legal__nota">
            Versión {{ config('ledgera.politica_version') }} · vigente desde el {{ config('ledgera.politica_fecha') }}.
            @hasSection('otro')
                @yield('otro')
            @endif
        </p>
    </main>
@endsection
