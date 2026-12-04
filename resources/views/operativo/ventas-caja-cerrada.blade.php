@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Ventas')
@section('tema', 'tema-egresos')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/usuarios.css') }}?v={{ filemtime(public_path('css/usuarios.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/egresos.css') }}?v={{ filemtime(public_path('css/egresos.css')) }}">
@endpush

@section('operativo-contenido')
    <main class="app-main egr">
        <x-caja-cerrada mensaje="¡Ábrela desde el inicio para no perder ninguna venta!" />
    </main>
@endsection
