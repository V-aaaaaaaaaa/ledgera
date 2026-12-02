@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Fiados')
@section('tema', 'tema-operativo')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/fiados.css') }}">
@endpush

@section('operativo-contenido')

    @php
        $clientes = $fiados->groupBy('id_cliente');
        $hoy = now()->toDateString();

        $vencidos = $fiados->filter(fn($f) => $f->fecha_vencimiento < $hoy);

        $moneda = fn($valor) => '$' . number_format($valor, (float) $valor == floor((float) $valor) ? 0 : 2, ',', '.');
    @endphp

    <main class="fia">

        <header class="fia-header">
            <a href="{{ route('dashboard') }}" class="fia-volver" aria-label="Volver al inicio">
                <i class="fas fa-arrow-left"></i>
            </a>

            <div>
                <h1>Fiados</h1>
                <p>Consulta y gestiona las deudas de tus clientes.</p>
            </div>
        </header>
        <div id="notificacionAbono" class="fia-notificacion" role="status" hidden>

            <i class="fas fa-check-circle"></i>

            <div>
                <strong>¡Abono registrado correctamente!</strong>
                <p>El saldo del fiado ha sido actualizado.</p>
            </div>

        </div>

        <!-- Indicadores de cartera -->
        <section class="fia-resumen">

            <article class="fia-kpi fia-kpi-principal">
                <span>Total por cobrar</span>
                <strong>{{ $moneda($fiados->sum('saldo_pendiente')) }}</strong>
                <small>{{ $fiados->count() }} fiados pendientes</small>
            </article>

            <article class="fia-kpi fia-kpi-mora">
                <span>Cartera vencida</span>
                <strong>{{ $moneda($vencidos->sum('saldo_pendiente')) }}</strong>
                <small>{{ $vencidos->count() }} fiados vencidos</small>
            </article>

            <article class="fia-kpi">
                <span>Clientes con deuda</span>
                <strong>{{ $clientes->count() }}</strong>
                <small>Clientes pendientes de pago</small>
            </article>

        </section>

        <!-- Búsqueda y filtros -->
        <section class="fia-herramientas">

            <div class="fia-buscador">
                <i class="fas fa-search"></i>

                <input type="search" id="buscarCliente" aria-label="Buscar cliente"
                    placeholder="Buscar por nombre o teléfono..." autocomplete="off">
            </div>

            <div class="fia-filtros">
                <button type="button" class="fia-filtro activo" data-filtro="todos" aria-pressed="true">
                    Pendientes
                </button>

                <button type="button" class="fia-filtro" data-filtro="vencidos" aria-pressed="false">
                    Vencidos
                </button>
            </div>

        </section>

        <!-- Cartera agrupada por cliente -->
        <section class="fia-clientes">

            @forelse ($clientes as $creditos)

                @php
                    $cliente = $creditos->first();
                @endphp

                <details class="fia-cliente" data-nombre="{{ $cliente->nombre_completo }}"
                    data-telefono="{{ $cliente->telefono }}" @if ($loop->first) open @endif>

                    <summary class="fia-cliente-header">

                        <div class="fia-avatar">
                            <i class="fas fa-user"></i>
                        </div>

                        <div class="fia-cliente-info">
                            <h3>{{ $cliente->nombre_completo }}</h3>
                            <small>
                                {{ $creditos->count() }} fiado(s)
                                · {{ $cliente->telefono }}
                            </small>
                        </div>

                        <div class="fia-cliente-saldo">
                            <small>Saldo total</small>
                            <strong>
                                {{ $moneda($creditos->sum('saldo_pendiente')) }}
                            </strong>
                        </div>

                        <i class="fas fa-chevron-down fia-chevron"></i>

                    </summary>

                    <div class="fia-creditos">

                        @foreach ($creditos as $fiado)
                            @php
                                $vencido = $fiado->fecha_vencimiento < $hoy;
                            @endphp

                            <article class="fia-credito" data-vencido="{{ $vencido ? '1' : '0' }}">

                                <div class="fia-credito-info">

                                    <small>Fiado #{{ $fiado->id_credito }}</small>

                                    <strong>
                                        {{ $moneda($fiado->saldo_pendiente) }}
                                    </strong>

                                    <span>
                                        Original:
                                        {{ $moneda($fiado->monto_original) }}
                                    </span>

                                    <span>
                                        Abonado:
                                        {{ $moneda($fiado->monto_original - $fiado->saldo_pendiente) }}
                                    </span>

                                </div>

                                <div class="fia-credito-estado">

                                    <span class="fia-estado {{ $vencido ? 'vencido' : 'pendiente' }}">
                                        {{ $vencido ? 'Vencido' : 'Pendiente' }}
                                    </span>

                                    <small>
                                        Vence: {{ $fiado->fecha_vencimiento }}
                                    </small>

                                </div>

                                <button type="button" class="fia-abonar"
                                    data-url="{{ route('fiados.abonos.store', ['credito' => $fiado->id_credito], false) }}"
                                    data-cliente="{{ $cliente->nombre_completo }}"
                                    data-saldo="{{ $fiado->saldo_pendiente }}">

                                    <i class="fas fa-plus"></i>
                                    Abonar

                                </button>

                            </article>
                        @endforeach

                    </div>

                </details>

            @empty

                <div class="fia-vacio">
                    <i class="fas fa-check-circle"></i>
                    <h3>Estás al día</h3>
                    <p>No tienes fiados pendientes.</p>
                </div>

            @endforelse

            <div class="fia-vacio" id="sinResultados" hidden>
                <i class="fas fa-search"></i>
                <h3>No encontramos resultados</h3>
                <p>Intenta con otro nombre, teléfono o filtro.</p>
            </div>

        </section>

        <!-- Historial de abonos -->

        <section class="fia-historial" id="historialAbonos">

            <header class="fia-historial-header">

                <h2>
                    <i class="fas fa-history"></i>
                    Historial de abonos
                </h2>

                <p>Consulta los pagos registrados en tu negocio.</p>

            </header>

            <form method="GET" action="{{ route('fiados.index') }}#historialAbonos" class="fia-historial-busqueda">

                <input type="search" name="cliente_historial" value="{{ $busquedaHistorial }}"
                    placeholder="Buscar por nombre del cliente..." aria-label="Buscar cliente en el historial">

                <button type="submit" class="fia-abonar">
                    <i class="fas fa-search"></i>
                    Buscar
                </button>

                @if ($busquedaHistorial !== '')
                    <a href="{{ route('fiados.index') }}#historialAbonos">
                        Limpiar
                    </a>
                @endif

            </form>

            <div class="fia-historial-lista">

                @forelse ($historial as $abono)
                    <article class="fia-movimiento">

                        <div class="fia-movimiento-icono">
                            <i class="fas fa-wallet"></i>
                        </div>

                        <div class="fia-movimiento-info">

                            <strong>{{ $abono->cliente }}</strong>

                            <span>
                                Abono #{{ $abono->id_abono }}
                                · Fiado #{{ $abono->id_credito }}
                            </span>

                            <span>
                                {{ $abono->medio_pago }}
                                · {{ \Carbon\Carbon::parse($abono->fecha_abono)->format('d/m/Y H:i') }}
                            </span>

                            <small>
                                Recibido por: {{ $abono->responsable }}
                            </small>

                        </div>

                        <div class="fia-movimiento-monto">

                            <strong class="{{ $abono->corregido ? 'corregido' : '' }}">
                                {{ $moneda($abono->monto_recibido) }}
                            </strong>

                            @if ($abono->corregido)
                                <span class="fia-estado vencido">
                                    Corregido
                                </span>
                            @else
                                <span class="fia-estado pendiente">
                                    Registrado
                                </span>
                            @endif

                        </div>

                    </article>

                @empty

                    <div class="fia-vacio">
                        <i class="fas fa-history"></i>
                        <h3>No hay abonos para mostrar</h3>
                        <p>No se encontraron pagos registrados.</p>
                    </div>
                @endforelse

            </div>

            <nav class="fia-paginacion" aria-label="Páginas del historial">

                @if ($historial->previousPageUrl())
                    <a href="{{ $historial->previousPageUrl() }}">
                        <i class="fas fa-chevron-left"></i>
                        Anterior
                    </a>
                @endif

                <span>Página {{ $historial->currentPage() }}</span>

                @if ($historial->nextPageUrl())
                    <a href="{{ $historial->nextPageUrl() }}">
                        Siguiente
                        <i class="fas fa-chevron-right"></i>
                    </a>
                @endif

            </nav>

        </section>



        <!-- Modal de abonos -->

        <dialog id="modalAbono" class="fia-modal" aria-labelledby="tituloAbono">

            <form id="formAbono">

                @csrf

                <header class="fia-modal-header">
                    <div>
                        <h2 id="tituloAbono">Registrar abono</h2>
                        <p id="abonoCliente"></p>
                    </div>

                    <button type="button" id="cerrarAbono" class="fia-modal-cerrar" aria-label="Cerrar">
                        <i class="fas fa-times"></i>
                    </button>
                </header>

                <div class="fia-modal-saldo">
                    <small>Saldo pendiente</small>
                    <strong id="abonoSaldo">$0</strong>
                </div>

                <label for="montoAbono">Monto del abono ($)</label>

                <input type="text" id="montoAbono" inputmode="decimal" autocomplete="off"
                    placeholder="Ej: 150.000,00" required>

                <button type="button" id="pagarCompleto" class="fia-pagar-completo">

                    <i class="fas fa-check-circle"></i>

                    <span>Pagar deuda completa</span>

                    <strong id="montoPagoCompleto"></strong>

                </button>

                <label for="medioAbono">Medio de pago</label>

                <select id="medioAbono" required>
                    <option value="Efectivo">Efectivo</option>
                    <option value="Nequi">Nequi</option>
                    <option value="Daviplata">Daviplata</option>
                    <option value="Bre-B">Bre-B</option>
                </select>

                <div class="fia-modal-total">
                    <span>Nuevo saldo</span>
                    <strong id="abonoNuevoSaldo">$0</strong>
                </div>

                <p id="mensajeAbono" role="status" hidden></p>

                <button type="submit" id="confirmarAbono" class="fia-abonar fia-confirmar" disabled>
                    Confirmar abono
                </button>

            </form>

        </dialog>


    </main>

    <script src="{{ asset('js/fiados.js') }}" defer></script>

@endsection
