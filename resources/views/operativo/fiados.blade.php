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
        $esVencido = fn ($f) => Carbon::parse($f->fecha_vencimiento)->lt($hoy);
        $vencidos = $fiados->filter($esVencido);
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
        $plural = fn ($n, $uno, $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);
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

        <p class="fia__aviso" id="notificacionAbono" role="status" hidden>
            <strong>Abono registrado.</strong> La deuda ya quedó actualizada.
        </p>

        {{-- ============ Cuánto te deben ============ --}}
        <section class="fia__resumen" aria-label="Resumen del fiado">
            <div class="fia__cifra fia__cifra--total">
                <span>Te deben</span>
                <strong>{{ $moneda($fiados->sum('saldo_pendiente')) }}</strong>
                <small>{{ $plural($fiados->count(), 'fiado pendiente', 'fiados pendientes') }}</small>
            </div>
            @if ($vencidos->count())
                <button type="button" class="fia__cifra fia__cifra--vencido" data-filtro="vencidos">
                    <span>Ya se vencieron</span>
                    <strong>{{ $moneda($vencidos->sum('saldo_pendiente')) }}</strong>
                    <small>{{ $plural($vencidos->count(), 'fiado', 'fiados') }} de {{ $plural($vencidos->groupBy('id_cliente')->count(), 'cliente', 'clientes') }} · Ver a quién cobrar</small>
                </button>
            @else
                <div class="fia__cifra fia__cifra--ok">
                    <span>Ya se vencieron</span>
                    <strong>$0</strong>
                    <small>Todos están dentro del plazo</small>
                </div>
            @endif
            <div class="fia__cifra">
                <span>Clientes que deben</span>
                <strong>{{ $porCliente->count() }}</strong>
                <small>{{ $porCliente->filter(fn ($c) => $c->contains($esVencido))->count() }} con algo vencido</small>
            </div>
        </section>

        @if ($porCliente->isEmpty())
            <div class="fia__vacio">
                <h2>Nadie te debe</h2>
                <p>Cuando vendas fiado, aquí aparece cada cliente con lo que debe.</p>
            </div>
        @else
        {{-- ============ Lista de clientes | hoja del cuaderno ============ --}}
        <div class="fia__trabajo">
            <section class="fia__lista" aria-label="Clientes que deben">
                <label class="fia__buscar">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" id="buscarCliente" placeholder="Buscar por nombre o teléfono" autocomplete="off" aria-label="Buscar cliente">
                </label>
                <div class="fia__segmento" role="group" aria-label="Mostrar">
                    <button type="button" class="fia-filtro" data-filtro="todos" aria-pressed="true">Todos</button>
                    <button type="button" class="fia-filtro" data-filtro="vencidos" aria-pressed="false">Solo vencidos</button>
                </div>

                <ul class="fia__clientes" id="listaClientes">
                    @foreach ($porCliente as $idCliente => $creditos)
                        @php
                            $c = $creditos->first();
                            $venc = $creditos->filter($esVencido);
                        @endphp
                        <li>
                            <button type="button" class="fia__cliente" data-cliente="{{ $idCliente }}"
                                    data-nombre="{{ $c->nombre_completo }}" data-telefono="{{ $c->telefono }}"
                                    data-vencido="{{ $venc->count() ? '1' : '0' }}" aria-pressed="false">
                                <span class="fia__iniciales {{ $venc->count() ? 'fia__iniciales--vencido' : '' }}" aria-hidden="true">{{ $iniciales($c->nombre_completo) }}</span>
                                <span class="fia__cliente-info">
                                    <strong>{{ $c->nombre_completo }}</strong>
                                    <small>{{ $plural($creditos->count(), 'fiado', 'fiados') }}@if ($venc->count()) · <em>{{ $venc->count() }} vencido{{ $venc->count() > 1 ? 's' : '' }}</em>@endif</small>
                                </span>
                                <strong class="fia__cliente-debe">{{ $moneda($creditos->sum('saldo_pendiente')) }}</strong>
                            </button>
                        </li>
                    @endforeach
                </ul>
                <p class="fia__nada" id="sinResultados" hidden>No encontramos a nadie con ese nombre o teléfono.</p>
            </section>

            <section class="fia__detalle" id="detalle" aria-live="polite">
                <button type="button" class="fia__volver-lista" id="volverLista">← Ver todos los clientes</button>
                @foreach ($porCliente as $idCliente => $creditos)
                    @php $c = $creditos->first(); @endphp
                    <article class="fia__hoja" data-hoja="{{ $idCliente }}" hidden>
                        <header class="fia__hoja-cab">
                            <div>
                                <h2>{{ $c->nombre_completo }}</h2>
                                @if ($c->telefono)
                                    <a class="fia__tel" href="tel:{{ $c->telefono }}">Llamar al {{ $c->telefono }}</a>
                                @endif
                            </div>
                            <div class="fia__hoja-total">
                                <span>Debe en total</span>
                                <strong>{{ $moneda($creditos->sum('saldo_pendiente')) }}</strong>
                            </div>
                        </header>

                        <ul class="fia__renglones">
                            @foreach ($creditos as $f)
                                @php
                                    $vence = Carbon::parse($f->fecha_vencimiento);
                                    $vencido = $vence->lt($hoy);
                                    $pagado = (float) $f->monto_original - (float) $f->saldo_pendiente;
                                    $pct = $f->monto_original > 0 ? round($pagado / $f->monto_original * 100) : 0;
                                    $fechaVenta = $f->plazo_dias ? $vence->copy()->subDays($f->plazo_dias) : null;
                                    $dias = (int) round($hoy->diffInDays($vence, false));
                                @endphp
                                <li class="fia__renglon fia-credito" data-vencido="{{ $vencido ? '1' : '0' }}">
                                    <div class="fia__renglon-fecha">
                                        <strong>{{ $fechaVenta ? $fechaVenta->format('d/m') : '—' }}</strong>
                                        <small>Venta N.º {{ $f->id_venta }}</small>
                                    </div>
                                    <div class="fia__renglon-info">
                                        <span>Fió {{ $moneda($f->monto_original) }}@if ($pagado > 0) · ya abonó {{ $moneda($pagado) }}@endif</span>
                                        @if ($pagado > 0)
                                            <span class="fia__barra" title="Ya pagó {{ $pct }} %"><i style="width: {{ $pct }}%"></i></span>
                                        @endif
                                        <span class="fia__plazo {{ $vencido ? 'fia--mal' : ($dias <= 2 ? 'fia--ojo' : '') }}">
                                            {{ $cuando($f->fecha_vencimiento) }} · {{ $vence->format('d/m/Y') }}
                                        </span>
                                    </div>
                                    <div class="fia__renglon-saldo">
                                        <small>Debe</small>
                                        <strong>{{ $moneda($f->saldo_pendiente) }}</strong>
                                    </div>
                                    <button type="button" class="fia__btn fia-abonar"
                                            data-url="{{ route('fiados.abonos.store', ['credito' => $f->id_credito], false) }}"
                                            data-cliente="{{ $c->nombre_completo }}"
                                            data-saldo="{{ $f->saldo_pendiente }}">
                                        Abonar
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </section>
        </div>
        @endif

        {{-- ============ Abonos recibidos ============ --}}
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

            <div class="fia__abonos" role="list">
                @forelse ($historial as $abono)
                    <div class="fia__abono {{ $abono->corregido ? 'fia__abono--corregido' : '' }}" role="listitem">
                        <span class="fia__abono-fecha">{{ Carbon::parse($abono->fecha_abono)->format('d/m/Y') }}<small>{{ Carbon::parse($abono->fecha_abono)->format('g:i a') }}</small></span>
                        <strong class="fia__abono-cliente">{{ $abono->cliente }}</strong>
                        <span class="fia__abono-medio">{{ $abono->medio_pago }}</span>
                        <span class="fia__abono-quien">Recibió {{ $abono->responsable }}</span>
                        <span class="fia__abono-monto">
                            <strong>{{ $moneda($abono->monto_recibido) }}</strong>
                            @if ($abono->corregido)<small>Corregido</small>@endif
                        </span>
                    </div>
                @empty
                    <p class="fia__nada">{{ $busquedaHistorial !== '' ? 'Ese cliente no tiene abonos.' : 'Todavía no hay abonos registrados.' }}</p>
                @endforelse
            </div>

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
                        <strong>Primero abre tu caja</strong>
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
                    <button type="button" data-medio="Efectivo" aria-pressed="true">Efectivo</button>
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
