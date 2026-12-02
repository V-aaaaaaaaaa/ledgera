@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Fiado')
@section('tema', 'tema-fiado')

@push('estilos')
    {{-- Encabezado compartido con las demás pantallas --}}
    <link rel="stylesheet" href="{{ asset('css/usuarios.css') }}?v={{ filemtime(public_path('css/usuarios.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fiados.css') }}?v={{ filemtime(public_path('css/fiados.css')) }}">
@endpush

@use('Carbon\Carbon')

@section('operativo-contenido')
    @php
        $porCliente = $fiados->groupBy('id_cliente');
        $hoy = Carbon::today();
        $vencidos = $fiados->filter(fn ($f) => Carbon::parse($f->fecha_vencimiento)->lt($hoy));
        $moneda = fn ($v) => '$' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2, ',', '.');

        // "Venció hace 3 días", "Vence hoy", "Vence en 5 días"
        $cuando = function ($fecha) use ($hoy) {
            $d = (int) round($hoy->diffInDays(Carbon::parse($fecha), false));
            return match (true) {
                $d < -1 => 'Venció hace ' . abs($d) . ' días',
                $d === -1 => 'Venció ayer',
                $d === 0 => 'Vence hoy',
                $d === 1 => 'Vence mañana',
                default => 'Vence en ' . $d . ' días',
            };
        };
        $iniciales = fn ($n) => collect(preg_split('/\s+/', trim(preg_replace('/\(.*\)/', '', $n))))
            ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    @endphp

    <header class="app-header">
        <button class="btn-back" id="btnBack" title="Volver al inicio">
            <i class="fas fa-arrow-left"></i>
        </button>
        <h1 class="header-title">Fiado</h1>
        <div class="header-user">
            <span id="headerUserName"></span>
            <i class="fas fa-user-circle"></i>
        </div>
    </header>

    <main class="app-main fia">

        <div class="fia__aviso" id="notificacionAbono" role="status" hidden>
            <span aria-hidden="true">✓</span>
            <div><strong>Abono registrado</strong><p>La deuda ya quedó actualizada.</p></div>
        </div>

        {{-- ============ Cuánto te deben ============ --}}
        <section class="fia__resumen" aria-label="Resumen del fiado">
            <div class="fia__total">
                <span>Te deben</span>
                <strong>{{ $moneda($fiados->sum('saldo_pendiente')) }}</strong>
                <small>{{ $porCliente->count() }} {{ $porCliente->count() === 1 ? 'cliente' : 'clientes' }} · {{ $fiados->count() }} {{ $fiados->count() === 1 ? 'fiado' : 'fiados' }}</small>
            </div>
            @if ($vencidos->count())
                <button type="button" class="fia__vencido" data-filtro="vencidos">
                    <span aria-hidden="true">⏰</span>
                    <span><strong>{{ $moneda($vencidos->sum('saldo_pendiente')) }} ya se vencieron</strong>
                        <small>{{ $vencidos->count() }} {{ $vencidos->count() === 1 ? 'fiado' : 'fiados' }} de {{ $vencidos->groupBy('id_cliente')->count() }} {{ $vencidos->groupBy('id_cliente')->count() === 1 ? 'cliente' : 'clientes' }} · Ver a quién cobrar</small></span>
                </button>
            @else
                <div class="fia__vencido fia__vencido--ok">
                    <span aria-hidden="true">👍</span>
                    <span><strong>Nada vencido</strong><small>Todos los fiados están dentro del plazo.</small></span>
                </div>
            @endif
        </section>

        {{-- ============ Buscar y filtrar ============ --}}
        <section class="fia__herramientas">
            <label class="fia__buscar">
                <i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" id="buscarCliente" placeholder="Buscar por nombre o teléfono" autocomplete="off" aria-label="Buscar cliente">
            </label>
            <div class="fia__segmento" role="group" aria-label="Mostrar">
                <button type="button" class="fia-filtro" data-filtro="todos" aria-pressed="true">Todos</button>
                <button type="button" class="fia-filtro" data-filtro="vencidos" aria-pressed="false">Vencidos</button>
            </div>
        </section>

        {{-- ============ El cuaderno: una hoja por cliente ============ --}}
        <section class="fia__cuaderno" aria-label="Clientes que deben">
            @forelse ($porCliente as $creditos)
                @php
                    $cliente = $creditos->first();
                    $debeVencido = $creditos->contains(fn ($f) => Carbon::parse($f->fecha_vencimiento)->lt($hoy));
                @endphp
                <details class="fia__hoja fia-cliente {{ $debeVencido ? 'fia__hoja--vencida' : '' }}"
                         data-nombre="{{ $cliente->nombre_completo }}" data-telefono="{{ $cliente->telefono }}">
                    <summary>
                        <span class="fia__iniciales" aria-hidden="true">{{ $iniciales($cliente->nombre_completo) }}</span>
                        <span class="fia__quien">
                            <strong>{{ $cliente->nombre_completo }}</strong>
                            <small>{{ $creditos->count() }} {{ $creditos->count() === 1 ? 'fiado' : 'fiados' }}@if ($cliente->telefono) · {{ $cliente->telefono }}@endif</small>
                        </span>
                        <span class="fia__debe">
                            @if ($debeVencido)<em>Vencido</em>@endif
                            <strong>{{ $moneda($creditos->sum('saldo_pendiente')) }}</strong>
                        </span>
                        <span class="fia__flecha" aria-hidden="true"></span>
                    </summary>

                    <ul class="fia__renglones">
                        @foreach ($creditos as $f)
                            @php
                                $vence = Carbon::parse($f->fecha_vencimiento);
                                $vencido = $vence->lt($hoy);
                                $pagado = (float) $f->monto_original - (float) $f->saldo_pendiente;
                                $pct = $f->monto_original > 0 ? round($pagado / $f->monto_original * 100) : 0;
                                $fechaVenta = $f->plazo_dias ? $vence->copy()->subDays($f->plazo_dias) : null;
                            @endphp
                            <li class="fia__renglon fia-credito" data-vencido="{{ $vencido ? '1' : '0' }}">
                                <div class="fia__renglon-info">
                                    <strong>{{ $moneda($f->saldo_pendiente) }}</strong>
                                    <span>
                                        @if ($fechaVenta)Fiado el {{ $fechaVenta->format('d/m') }} por {{ $moneda($f->monto_original) }}@else Fiado por {{ $moneda($f->monto_original) }}@endif
                                    </span>
                                    <span class="fia__plazo {{ $vencido ? 'fia--mal' : ($hoy->diffInDays($vence, false) <= 2 ? 'fia--ojo' : '') }}">
                                        {{ $cuando($f->fecha_vencimiento) }} ({{ $vence->format('d/m/Y') }})
                                    </span>
                                    @if ($pagado > 0)
                                        <span class="fia__barra" title="Ya pagó {{ $pct }} %"><i style="width: {{ $pct }}%"></i></span>
                                        <small>Ya abonó {{ $moneda($pagado) }}</small>
                                    @endif
                                </div>
                                <button type="button" class="fia__btn fia-abonar"
                                        data-url="{{ route('fiados.abonos.store', ['credito' => $f->id_credito], false) }}"
                                        data-cliente="{{ $cliente->nombre_completo }}"
                                        data-saldo="{{ $f->saldo_pendiente }}">
                                    Abonar
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @empty
                <div class="fia__vacio">
                    <span aria-hidden="true">🎉</span>
                    <h2>Nadie te debe</h2>
                    <p>Cuando vendas fiado, aquí aparece cada cliente con lo que debe.</p>
                </div>
            @endforelse

            <div class="fia__vacio" id="sinResultados" hidden>
                <span aria-hidden="true">🔎</span>
                <h2>No encontramos a nadie</h2>
                <p>Prueba con otro nombre o número de teléfono.</p>
            </div>
        </section>

        {{-- ============ Historial de abonos ============ --}}
        <section class="fia__historial" id="historialAbonos">
            <div class="fia__historial-cab">
                <h2>Abonos recibidos</h2>
                <form method="GET" action="{{ route('fiados.index') }}#historialAbonos" class="fia__historial-buscar">
                    <input type="search" name="cliente_historial" value="{{ $busquedaHistorial }}" placeholder="Nombre del cliente" aria-label="Buscar abonos de un cliente">
                    <button type="submit" class="fia__btn fia__btn--sec">Buscar</button>
                    @if ($busquedaHistorial !== '')
                        <a href="{{ route('fiados.index') }}#historialAbonos">Quitar filtro</a>
                    @endif
                </form>
            </div>

            <ul class="fia__abonos">
                @forelse ($historial as $abono)
                    <li class="{{ $abono->corregido ? 'fia__abono--corregido' : '' }}">
                        <span class="fia__abono-medio" aria-hidden="true">{{ $abono->medio_pago === 'Efectivo' ? '💵' : '📱' }}</span>
                        <span class="fia__abono-info">
                            <strong>{{ $abono->cliente }}</strong>
                            <small>{{ Carbon::parse($abono->fecha_abono)->format('d/m/Y g:i a') }} · {{ $abono->medio_pago }} · recibió {{ $abono->responsable }}</small>
                        </span>
                        <span class="fia__abono-monto">
                            <strong>{{ $moneda($abono->monto_recibido) }}</strong>
                            @if ($abono->corregido)<small>Corregido</small>@endif
                        </span>
                    </li>
                @empty
                    <li class="fia__abonos-vacio">{{ $busquedaHistorial !== '' ? 'Ese cliente no tiene abonos.' : 'Todavía no hay abonos registrados.' }}</li>
                @endforelse
            </ul>

            @if ($historial->previousPageUrl() || $historial->nextPageUrl())
                <nav class="fia__paginas" aria-label="Páginas del historial">
                    @if ($historial->previousPageUrl())<a href="{{ $historial->previousPageUrl() }}">← Más recientes</a>@else<span></span>@endif
                    <span>Página {{ $historial->currentPage() }}</span>
                    @if ($historial->nextPageUrl())<a href="{{ $historial->nextPageUrl() }}">Más antiguos →</a>@else<span></span>@endif
                </nav>
            @endif
        </section>

        {{-- ============ Ventana para abonar ============ --}}
        <dialog id="modalAbono" class="fia__modal" aria-labelledby="tituloAbono">
            <form id="formAbono">
                @csrf
                <header class="fia__modal-cab">
                    <div>
                        <h2 id="tituloAbono">Abono de <span id="abonoCliente"></span></h2>
                        <p>Debe en este fiado: <strong id="abonoSaldo">$0</strong></p>
                    </div>
                    <button type="button" id="cerrarAbono" class="fia__cerrar" aria-label="Cerrar">✕</button>
                </header>

                @if (!$cajaAbierta)
                    <div class="fia__sin-caja">
                        <strong>🔒 Primero abre tu caja</strong>
                        <p>El abono entra a tu caja, así que debe estar abierta. <a href="{{ url('/dashboard') }}">Ir a abrirla</a></p>
                    </div>
                @endif

                <label for="montoAbono" class="fia__etiqueta">¿Cuánto paga?</label>
                <div class="fia__dinero"><span>$</span><input type="text" id="montoAbono" inputmode="decimal" autocomplete="off" required></div>
                <div class="fia__rapidos">
                    <button type="button" id="pagarCompleto">Todo · <span id="montoPagoCompleto"></span></button>
                    <button type="button" id="pagarMitad">La mitad · <span id="montoMitad"></span></button>
                </div>

                <span class="fia__etiqueta">¿Cómo paga?</span>
                <input type="hidden" id="medioAbono" value="Efectivo">
                <div class="fia__medios" role="group" aria-label="Medio de pago">
                    <button type="button" data-medio="Efectivo" aria-pressed="true">💵 Efectivo</button>
                    <button type="button" data-medio="Nequi" aria-pressed="false">Nequi</button>
                    <button type="button" data-medio="Daviplata" aria-pressed="false">Daviplata</button>
                    <button type="button" data-medio="Bre-B" aria-pressed="false">Bre-B</button>
                </div>

                <div class="fia__queda">
                    <span>Le queda debiendo</span>
                    <strong id="abonoNuevoSaldo">$0</strong>
                </div>

                <p id="mensajeAbono" class="fia__mensaje" role="status" hidden></p>

                <button type="submit" id="confirmarAbono" class="fia__btn fia__btn--grande" disabled @disabled(!$cajaAbierta)>Registrar abono</button>
            </form>
        </dialog>
    </main>
@endsection

@push('scripts')
    <script>window.cajaAbiertaFiado = @json($cajaAbierta);</script>
    <script src="{{ asset('js/fiados.js') }}?v={{ filemtime(public_path('js/fiados.js')) }}"></script>
@endpush
