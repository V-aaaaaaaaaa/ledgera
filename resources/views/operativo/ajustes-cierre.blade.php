@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Ajustes de cierres')
@section('tema', 'tema-cierre')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ filemtime(public_path('css/panel.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/ajustes-cierre.css') }}?v={{ filemtime(public_path('css/ajustes-cierre.css')) }}">
@endpush

@section('operativo-contenido')
<div class="pnl">
    <header class="pnl__cab">
        <div>
            <p class="pnl__miga"><a href="{{ route('cierre.index') }}"><i class="fas fa-arrow-left"></i> Mi caja</a></p>
            <h1>Ajustes de cierres</h1>
            <p class="pnl__sub">¿Contaste mal o se te olvidó registrar un gasto? Corrígelo aquí. El cierre original no se modifica: el ajuste queda aparte y con tu nombre.</p>
        </div>
    </header>

    <p class="aju__msg" id="msg" role="alert" hidden></p>

    {{-- Solo Dueño o encargado --}}
    <section class="aju__bloque" id="bloquePendientes" hidden>
        <h2><i class="fas fa-hourglass-half"></i> Por aprobar <span class="aju__contador" id="numPendientes"></span></h2>
        <div id="pendientes" class="aju__tarjetas"></div>
    </section>

    <section class="aju__bloque">
        <h2><i class="fas fa-cash-register"></i> Cierres de los últimos 45 días</h2>
        <div id="cierres" class="aju__tarjetas"><div class="pnl__esqueleto"></div><div class="pnl__esqueleto"></div></div>
    </section>

    <section class="aju__bloque">
        <h2><i class="fas fa-clock-rotate-left"></i> Historial de ajustes</h2>
        <div id="historial" class="aju__tarjetas"></div>
    </section>
</div>

{{-- Ventana: solicitar o registrar un ajuste --}}
<div class="aju-modal" id="modalAjuste" hidden>
    <div class="aju-modal__caja" role="dialog" aria-modal="true" aria-labelledby="ajTitulo">
        <h2 id="ajTitulo">Corregir cierre</h2>
        <p class="aju-modal__sub" id="ajCierre"></p>

        <div class="aju__tipos" id="ajTipos">
            <button type="button" data-tipo="Correccion_conteo" class="activo"><i class="fas fa-calculator"></i><strong>Conté mal</strong><span>El efectivo contado era otro</span></button>
            <button type="button" data-tipo="Egreso_omitido"><i class="fas fa-receipt"></i><strong>Gasto sin registrar</strong><span>Salió plata y no se anotó</span></button>
            <button type="button" data-tipo="Correccion_egreso" id="optCorrEgreso"><i class="fas fa-pen-to-square"></i><strong>Gasto con monto mal</strong><span>Se registró otro valor</span></button>
        </div>

        <div id="campoEgreso" hidden>
            <label for="ajEgreso">¿Cuál gasto?</label>
            <select id="ajEgreso"></select>
        </div>

        <label for="ajValor" id="ajEtqValor">¿Cuánto efectivo había de verdad?</label>
        <div class="aju__monto"><span>$</span><input type="text" id="ajValor" inputmode="numeric" autocomplete="off"></div>

        <div id="camposGasto" hidden>
            <label>¿Cómo se pagó?</label>
            <div class="aju__medios" id="ajMedios">
                <button type="button" data-medio="Efectivo" class="activo">Efectivo</button>
                <button type="button" data-medio="Nequi">Nequi</button>
                <button type="button" data-medio="Daviplata">Daviplata</button>
                <button type="button" data-medio="Bre-B">Bre-B</button>
            </div>
            <label for="ajDetalle">¿En qué se gastó?</label>
            <input type="text" id="ajDetalle" maxlength="255" data-filtro="texto" placeholder="Ej: descargue del camión">
        </div>

        <label for="ajMotivo">¿Por qué se necesita el ajuste? *</label>
        <input type="text" id="ajMotivo" maxlength="255" data-filtro="texto" placeholder="Ej: conté dos veces el mismo fajo">

        <p class="aju__efecto" id="ajEfecto"></p>

        {{-- Dueño o encargado: puede aplicarlo de una vez, confirmando con su contraseña --}}
        <div id="campoDirecto" hidden>
            <label class="aju__check"><input type="checkbox" id="ajDirecto" checked> Aplicarlo de una vez (sin esperar aprobación)</label>
            <div id="campoClaveDirecto">
                <label for="ajClave">Confirma con tu contraseña</label>
                <input type="password" id="ajClave" autocomplete="current-password">
            </div>
        </div>

        <p class="aju__error" id="ajError" hidden></p>
        <div class="aju-modal__botones">
            <button type="button" class="aju__btn aju__btn--sec" data-cerrar>Cancelar</button>
            <button type="button" class="aju__btn" id="ajGuardar">Enviar solicitud</button>
        </div>
    </div>
</div>

{{-- Ventana: aprobar o rechazar --}}
<div class="aju-modal" id="modalResolver" hidden>
    <div class="aju-modal__caja" role="dialog" aria-modal="true" aria-labelledby="resTitulo">
        <h2 id="resTitulo">Aprobar ajuste</h2>
        <p class="aju-modal__sub" id="resTexto"></p>
        <div id="resAprobar">
            <label for="resClave">Confirma con tu contraseña</label>
            <input type="password" id="resClave" autocomplete="current-password">
        </div>
        <div id="resRechazar" hidden>
            <label for="resMotivo">¿Por qué se rechaza? *</label>
            <input type="text" id="resMotivo" maxlength="255" data-filtro="texto" placeholder="Ej: el conteo del cierre sí estaba bien">
        </div>
        <p class="aju__error" id="resError" hidden></p>
        <div class="aju-modal__botones">
            <button type="button" class="aju__btn aju__btn--sec" data-cerrar>Cancelar</button>
            <button type="button" class="aju__btn" id="resConfirmar">Aprobar</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/ajustes-cierre.js') }}?v={{ filemtime(public_path('js/ajustes-cierre.js')) }}"></script>
@endpush
