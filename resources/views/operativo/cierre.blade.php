@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Cierre de caja')
@section('tema', 'tema-cierre')

@push('estilos')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/usuarios.css') }}?v={{ filemtime(public_path('css/usuarios.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/cierre.css') }}?v={{ filemtime(public_path('css/cierre.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('css/cierre-puesto.css') }}?v={{ filemtime(public_path('css/cierre-puesto.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('css/cierre-resumen.css') }}?v={{ filemtime(public_path('css/cierre-resumen.css')) }}">
@endpush

@section('operativo-contenido')
    <header class="app-header">
        <button class="btn-back" id="btnBack" title="Volver al inicio">
            <i class="fas fa-arrow-left"></i>
        </button>
        <h1 class="header-title">Cierre de caja</h1>
        <div class="header-user">
            <span id="headerUserName"></span>
            <i class="fas fa-user-circle"></i>
        </div>
    </header>

    <main class="app-main cierre">
        @if (auth()->user()->rol === 'Dueno')
            <section class="control-panel" aria-labelledby="controlTitulo">
                <p class="control-etiqueta">Solo dueño · Consulta administrativa</p>
                <h2 id="controlTitulo">Mi negocio</h2>
                <p class="control-ayuda">Consulta las jornadas de tu equipo. Los filtros no cambian las cajas que entran al
                    cierre definitivo del puesto.</p>
                <form id="controlFiltros" class="control-filtros">
                    <label for="controlFecha">Fecha operativa
                        <input type="date" id="controlFecha" value="{{ now()->toDateString() }}" required>
                    </label>
                    <label for="controlResponsable">Responsable de caja
                        <select id="controlResponsable">
                            <option value="">Todos</option>
                        </select>
                    </label>
                    <button class="cierre__btn" type="submit">Consultar</button>
                </form>
                <p id="controlMensaje" role="status">Consultando jornadas…</p>
                <div id="controlResultados" hidden>
                    <div class="control-total"><span>Ventas confirmadas · selección</span><strong
                            id="controlVentas">—</strong></div>
                    <div class="control-medios">
                        <div><span>Efectivo</span><strong id="controlEfectivo">—</strong></div>
                        <div><span>Digital</span><strong id="controlDigital">—</strong></div>
                        <div><span>Fiado</span><strong id="controlFiado">—</strong></div>
                    </div>
                    <div class="control-lista-cab"><strong>Jornadas del equipo</strong><small id="controlCantidad"></small>
                    </div>
                    <div id="controlJornadas" class="control-jornadas"></div>
                </div>
            </section>

            <section class="cierre__tarjeta cpu" id="cierrePuesto" hidden>
                <h2><i class="fas fa-store"></i> Cierre definitivo del puesto</h2>
                <p class="cpu__ayuda">Solo el dueño puede consolidar los cierres pendientes de todas las cajas del puesto
                    cuando ninguna esté abierta. Esta acción es independiente de los filtros anteriores.</p>
                <div class="cpu__aviso" id="cpuAbiertas" hidden></div>
                <ul class="cpu__lista" id="cpuLista"></ul>
                <div class="cpu__total" id="cpuTotal" hidden></div>
                <p class="cierre__msg" id="cpuMsg" role="alert" hidden></p>
                <button type="button" class="cierre__btn" id="btnCierrePuesto" hidden>Hacer cierre del puesto</button>
                <p class="cpu__ultimo" id="cpuUltimo" hidden></p>
            </section>
        @endif

        <p class="cierre__cargando" id="cargando">Cargando…</p>
        <p class="cierre__msg" id="msgResumen" role="alert" hidden></p>
        <button type="button" class="cierre__btn" id="reintentarResumen" hidden>Reintentar</button>

        <section class="control-panel" id="resumenMiCaja" hidden>
            <p class="control-etiqueta">Mi caja individual</p>
            <h2>Resumen de mi jornada</h2>
            <p class="control-ayuda">Ventas confirmadas, por forma de pago. Los abonos y la base inicial no son ventas
                nuevas.</p>
            <div class="control-total"><span>Total de ventas</span><strong id="miTotalVentas">—</strong></div>
            <div class="control-medios">
                <div><span>Efectivo</span><strong id="miVentasEfectivo">—</strong></div>
                <div><span>Digital</span><strong id="miVentasDigital">—</strong></div>
                <div><span>Fiado</span><strong id="miVentasFiado">—</strong></div>
            </div>
        </section>

        <section class="cierre__vacio" id="sinCaja" hidden>
            <i class="fas fa-lock"></i>
            <h2>La caja está cerrada</h2>
            <p>Ábrela desde el inicio para empezar la jornada.</p>
            <button type="button" class="cierre__btn" data-volver>Ir al inicio</button>
        </section>

        <section id="conCaja" hidden>
            <p class="cierre__jornada" id="infoJornada"></p>
            <div class="cierre__tarjeta">
                <h2>Efectivo que debería haber</h2>
                <dl class="cierre__lista">
                    <div>
                        <dt>Base inicial</dt>
                        <dd id="cInicial"></dd>
                    </div>
                    <div>
                        <dt>+ Ventas en efectivo</dt>
                        <dd id="cVentas"></dd>
                    </div>
                    <div>
                        <dt>+ Abonos de fiado en efectivo</dt>
                        <dd id="cAbonos"></dd>
                    </div>
                    <div id="filaReversiones">
                        <dt>− Abonos corregidos</dt>
                        <dd id="cReversiones"></dd>
                    </div>
                    <div>
                        <dt>− Gastos y pagos en efectivo</dt>
                        <dd id="cEgresos"></dd>
                    </div>
                </dl>
                <div class="cierre__total">
                    <span>Efectivo esperado</span>
                    <strong id="cEsperado"></strong>
                </div>
            </div>

            <details class="cierre__tarjeta cierre__digital" open>
                <summary>Pagos digitales y fiado <small>(no están en el cajón)</small></summary>
                <dl class="cierre__lista">
                    <div>
                        <dt>Ventas por Nequi, Daviplata o Bre-B</dt>
                        <dd id="dVentas"></dd>
                    </div>
                    <div>
                        <dt>Abonos digitales (brutos)</dt>
                        <dd id="dAbonos"></dd>
                    </div>
                    <div>
                        <dt>Gastos pagados digital</dt>
                        <dd id="dEgresos"></dd>
                    </div>
                    <div>
                        <dt>Vendido a fiado</dt>
                        <dd id="dCredito"></dd>
                    </div>
                </dl>
            </details>

            <div class="cierre__tarjeta">
                <label for="contado">
                    <h2>¿Cuánto efectivo contaste?</h2>
                </label>
                <div class="cierre__monto">
                    <span>$</span>
                    <input type="text" id="contado" inputmode="decimal" autocomplete="off" placeholder="0">
                </div>
                <p class="cierre__dif" id="diferencia" hidden></p>
                <div id="bloqueExplicacion" hidden>
                    <label for="explicacion">¿Qué pasó? <small>(obligatorio: la diferencia supera el
                            límite)</small></label>
                    <textarea id="explicacion" rows="3" maxlength="500" placeholder="Ej: le di vueltas de más a un cliente"></textarea>
                </div>
                <p class="cierre__limite">
                    Límite de descuadre del puesto: <strong id="umbral"></strong>
                    <button type="button" class="cierre__link" id="btnUmbral" hidden>Cambiar</button>
                </p>
                <p class="cierre__msg" id="msg" role="alert" hidden></p>
                <button type="button" class="cierre__btn" id="btnCerrar" disabled>Cerrar caja</button>
            </div>
        </section>

        <section class="cierre__vacio cierre__listo" id="listo" hidden>
            <i class="fas fa-circle-check"></i>
            <h2>Caja cerrada</h2>
            <p id="resultado"></p>
            <button type="button" class="cierre__btn" data-volver>Volver al inicio</button>
        </section>

        {{-- RF-016: ajustes posteriores al cierre --}}
        <a class="cierre__ajustes" href="{{ route('cierre.ajustes.index') }}">
            <span>
                <strong>¿Te equivocaste en un cierre anterior?</strong>
                <small>Corrige el conteo o un gasto sin tocar el cierre original.</small>
            </span>
            <i class="fas fa-chevron-right"></i>
        </a>
    </main>

    <div class="cierre-modal" id="modalConfirmar" hidden>
        <div class="cierre-modal__caja" role="dialog" aria-modal="true">
            <h2>¿Cerrar la caja?</h2>
            <p id="textoConfirmar"></p>
            <p><strong>Después de cerrar no se puede modificar.</strong></p>
            <div class="cierre-modal__botones">
                <button type="button" class="cierre__btn cierre__btn--sec" id="noConfirmar">Revisar</button>
                <button type="button" class="cierre__btn" id="siConfirmar">Sí, cerrar</button>
            </div>
        </div>
    </div>

    <div class="cierre-modal" id="modalUmbral" hidden>
        <div class="cierre-modal__caja" role="dialog" aria-modal="true">
            <h2>Límite de descuadre</h2>
            <p>Si la diferencia del cierre es mayor a este valor, se pedirá una explicación.</p>
            <div class="cierre__monto">
                <span>$</span>
                <input type="text" id="nuevoUmbral" inputmode="numeric" autocomplete="off">
            </div>
            <p class="cierre__msg" id="msgUmbral" role="alert" hidden></p>
            <div class="cierre-modal__botones">
                <button type="button" class="cierre__btn cierre__btn--sec" id="cancelarUmbral">Cancelar</button>
                <button type="button" class="cierre__btn" id="guardarUmbral">Guardar</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/cierre.js') }}?v={{ filemtime(public_path('js/cierre.js')) }}"></script>
    @if (auth()->user()->rol === 'Dueno')
        <script src="{{ asset('js/cierre-puesto.js') }}?v={{ filemtime(public_path('js/cierre-puesto.js')) }}"></script>
        <script src="{{ asset('js/cierre-resumen.js') }}?v={{ filemtime(public_path('js/cierre-resumen.js')) }}"></script>
    @endif
@endpush
