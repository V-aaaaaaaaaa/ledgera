@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Exportaciones')
@section('tema', 'tema-exportaciones')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ filemtime(public_path('css/panel.css')) }}">
@endpush

@php
    $reportes = [
        ['cierres', 'fa-cash-register', 'Historial de cierres', 'Cierres del puesto y el detalle de la caja de cada persona: base, esperado, contado y diferencia.', true],
        ['ventas', 'fa-cart-shopping', 'Ventas', 'Cada venta con vendedor, cliente, cómo pagó (efectivo, digital o fiado) y su estado.', true],
        ['egresos', 'fa-money-bill-transfer', 'Egresos', 'Gastos de urgencia, otros y pagos a proveedores, con su medio de pago.', true],
        ['entradas', 'fa-truck-ramp-box', 'Entradas de mercancía', 'Facturas de compra por proveedor: valor, lo pagado y lo que se debe.', true],
        ['inventario', 'fa-boxes-stacked', 'Inventario actual', 'Existencias de hoy por producto, tipo y presentación, con alertas de stock bajo.', false],
        ['actividad', 'fa-list-check', 'Actividad del negocio', 'Todo lo que pasó en el puesto, con las alertas para revisar.', true],
    ];
@endphp

@section('operativo-contenido')
<div class="pnl">
    <header class="pnl__cab">
        <div>
            <p class="pnl__miga"><a href="{{ route('dashboard') }}"><i class="fas fa-arrow-left"></i> Inicio</a></p>
            <h1>Exportaciones</h1>
            <p class="pnl__sub">Descarga reportes de tu negocio en Excel para revisarlos o compartirlos por WhatsApp.</p>
        </div>
    </header>

    <section class="pnl__barra">
        <div class="pnl__atajos" id="atajos">
            <button type="button" data-rango="mes" class="activo">Este mes</button>
            <button type="button" data-rango="anterior">Mes pasado</button>
            <button type="button" data-rango="30">Últimos 30 días</button>
            <button type="button" data-rango="anio">Este año</button>
        </div>
        <div class="pnl__fechas">
            <label>Desde <input type="date" id="desde"></label>
            <label>Hasta <input type="date" id="hasta"></label>
        </div>
    </section>

    <section class="exp__grid">
        @foreach ($reportes as [$clave, $icono, $titulo, $texto, $usaFechas])
            <article class="exp__card">
                <div class="exp__icono"><i class="fas {{ $icono }}"></i></div>
                <h2>{{ $titulo }}</h2>
                <p>{{ $texto }}</p>
                <small class="exp__periodo" data-periodo="{{ $usaFechas ? '1' : '0' }}">{{ $usaFechas ? '' : 'Al día de hoy' }}</small>
                <a class="exp__btn" data-reporte="{{ $clave }}" data-fechas="{{ $usaFechas ? '1' : '0' }}"
                   href="{{ route('exportaciones.descargar', $clave) }}">
                    <i class="fas fa-file-excel"></i> Descargar Excel
                </a>
            </article>
        @endforeach
    </section>

    <p class="pnl__nota"><i class="fas fa-shield-halved"></i> Cada descarga queda registrada en la Actividad del negocio. Comparte estos archivos solo con personas de confianza: tienen datos de tus clientes y proveedores (Ley 1581).</p>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const bonito = (s) => s.split('-').reverse().join('/');

    function rango(tipo) {
        const hoy = new Date();
        let d = new Date(hoy.getFullYear(), hoy.getMonth(), 1), h = hoy;
        if (tipo === 'anterior') { d = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1); h = new Date(hoy.getFullYear(), hoy.getMonth(), 0); }
        if (tipo === '30') { d = new Date(hoy); d.setDate(d.getDate() - 29); }
        if (tipo === 'anio') { d = new Date(hoy.getFullYear(), 0, 1); }
        $('desde').value = iso(d); $('hasta').value = iso(h);
        actualizar();
    }

    // Pone las fechas en cada enlace de descarga
    function actualizar() {
        document.querySelectorAll('.exp__btn').forEach((a) => {
            const url = new URL(a.href, location.origin);
            if (a.dataset.fechas === '1') { url.searchParams.set('desde', $('desde').value); url.searchParams.set('hasta', $('hasta').value); }
            a.href = url.toString();
        });
        document.querySelectorAll('[data-periodo="1"]').forEach((s) => {
            s.textContent = `Del ${bonito($('desde').value)} al ${bonito($('hasta').value)}`;
        });
    }

    $('atajos').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-rango]');
        if (!b) return;
        document.querySelectorAll('#atajos button').forEach((x) => x.classList.toggle('activo', x === b));
        rango(b.dataset.rango);
    });
    ['desde', 'hasta'].forEach((id) => $(id).addEventListener('change', () => {
        document.querySelectorAll('#atajos button').forEach((x) => x.classList.remove('activo'));
        if ($('desde').value > $('hasta').value) $('hasta').value = $('desde').value;
        actualizar();
    }));

    // Aviso mientras se genera el archivo (en celulares puede tardar un poco)
    document.querySelectorAll('.exp__btn').forEach((a) => a.addEventListener('click', () => {
        a.classList.add('cargando');
        setTimeout(() => a.classList.remove('cargando'), 2500);
    }));

    rango('mes');
})();
</script>
@endpush
