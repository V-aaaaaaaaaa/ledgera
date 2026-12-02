@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Actividad del negocio')
@section('tema', 'tema-auditoria')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ filemtime(public_path('css/panel.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/actividad.css') }}?v={{ filemtime(public_path('css/actividad.css')) }}">
@endpush

@section('operativo-contenido')
<div class="pnl">
    <header class="pnl__cab">
        <div>
            <p class="pnl__miga"><a href="{{ route('dashboard') }}"><i class="fas fa-arrow-left"></i> Inicio</a></p>
            <h1>Actividad del negocio</h1>
            <p class="pnl__sub">Todo lo que pasó en tu puesto: ventas, abonos, gastos, mercancía, caja y cambios. Solo consulta, no se modifica nada.</p>
        </div>
        <a class="pnl__accion" id="btnExportar" href="{{ route('exportaciones.descargar', 'actividad') }}">
            <i class="fas fa-file-excel"></i> Exportar a Excel
        </a>
    </header>

    {{-- Periodo --}}
    <section class="pnl__barra">
        <div class="pnl__atajos" id="atajos">
            <button type="button" data-dias="0" class="activo">Hoy</button>
            <button type="button" data-dias="1">Ayer</button>
            <button type="button" data-dias="7">7 días</button>
            <button type="button" data-dias="30">30 días</button>
        </div>
        <div class="pnl__fechas">
            <label>Desde <input type="date" id="desde"></label>
            <label>Hasta <input type="date" id="hasta"></label>
        </div>
    </section>

    {{-- Indicadores (se llenan con JS) --}}
    <section class="pnl__kpis" id="kpis">
        @for ($i = 0; $i < 5; $i++)<div class="pnl__esqueleto" style="height:110px"></div>@endfor
    </section>

    <div class="act__cuerpo">
        {{-- Línea de tiempo --}}
        <section class="act__linea">
            <div class="act__busqueda">
                <label class="pnl__campo">Buscar
                    <input type="search" id="buscar" placeholder="Cliente, proveedor, producto, nota…" maxlength="100">
                </label>
            </div>

            <div class="act__filtrando" id="avisoAlertas">
                <i class="fas fa-triangle-exclamation"></i> Mostrando solo lo que hay que revisar
                <button type="button" id="quitarAlertas">Ver todo</button>
            </div>

            <p class="act__msg" id="msg" role="alert" hidden></p>
            <div id="lista"></div>
            <div class="act__vacio" id="vacio" hidden><i class="fas fa-mug-hot"></i>No hay movimientos con estos filtros.</div>
            <button type="button" class="act__mas" id="btnMas" hidden>Ver más movimientos</button>
        </section>

        {{-- Panel lateral --}}
        <aside class="act__lado">
            <div class="act__caja">
                <h3><i class="fas fa-chart-column"></i> Ventas y egresos por día</h3>
                <div class="graf" id="grafica"></div>
                <div class="graf__leyenda"><span><i style="background:#16A34A"></i>Ventas</span><span><i style="background:#BE185D"></i>Egresos</span></div>
            </div>

            <div class="act__caja">
                <h3><i class="fas fa-user"></i> ¿Quién?</h3>
                <label class="pnl__campo"><select id="usuario"><option value="">Todo el equipo</option></select></label>
            </div>

            <div class="act__caja">
                <h3><i class="fas fa-filter"></i> Tipo de movimiento</h3>
                <div class="act__tipos" id="tipos">
                    @foreach ($tipos as $t)
                        <label class="t-{{ \Illuminate\Support\Str::slug($t) }}">
                            <input type="checkbox" value="{{ $t }}">
                            <span class="punto"></span> {{ $t }}
                            <span class="cuenta" data-cuenta="{{ $t }}"></span>
                        </label>
                    @endforeach
                </div>
            </div>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/actividad.js') }}?v={{ filemtime(public_path('js/actividad.js')) }}"></script>
@endpush
