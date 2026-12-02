@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Fiado')
@section('tema', 'tema-fiado')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ filemtime(public_path('css/panel.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fiados.css') }}?v={{ filemtime(public_path('css/fiados.css')) }}">
@endpush

@use('Carbon\Carbon')

@php
    $hoy = Carbon::today();
    $dias = fn ($f) => (int) round($hoy->diffInDays(Carbon::parse($f->fecha_vencimiento), false));
    $moneda = fn ($v) => '$' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2, ',', '.');
    $plural = fn ($n, $uno, $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);

    // "Venció hace 3 días", "Vence hoy", "Vence en 5 días"
    $cuando = function ($d) {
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

    // Un cliente por tarjeta: primero los vencidos, luego los que más deben
    $clientes = $fiados->groupBy('id_cliente')->map(function ($creditos) use ($dias) {
        $minimo = $creditos->map($dias)->min();
        $original = $creditos->sum(fn ($f) => (float) $f->monto_original);
        $debe = $creditos->sum(fn ($f) => (float) $f->saldo_pendiente);
        return (object) [
            'id' => $creditos->first()->id_cliente,
            'nombre' => $creditos->first()->nombre_completo,
            'telefono' => $creditos->first()->telefono,
            'creditos' => $creditos->sortBy('fecha_vencimiento')->values(),
            'debe' => $debe,
            'pct' => $original > 0 ? (int) round(($original - $debe) / $original * 100) : 0,
            'vencidos' => $creditos->filter(fn ($f) => $dias($f) < 0)->count(),
            'pronto' => $creditos->filter(fn ($f) => $dias($f) >= 0 && $dias($f) <= 3)->count(),
            'estado' => $minimo < 0 ? 'vencido' : ($minimo <= 3 ? 'pronto' : 'aldia'),
            'proximo' => $minimo,
        ];
    })->sortBy([['vencidos', 'desc'], ['debe', 'desc']])->values();

    $vencidos = $fiados->filter(fn ($f) => $dias($f) < 0);
    $pronto = $fiados->filter(fn ($f) => $dias($f) >= 0 && $dias($f) <= 3);
    $etiqueta = ['vencido' => 'Vencido', 'pronto' => 'Vence pronto', 'aldia' => 'Al día'];
@endphp

@section('operativo-contenido')
<div class="pnl fia">
    <header class="pnl__cab">
        <div>
            <p class="pnl__miga"><a href="{{ route('dashboard') }}"><i class="fas fa-arrow-left"></i> Inicio</a></p>
            <h1>Fiado</h1>
            <p class="pnl__sub">Lo que te deben tus clientes. Toca un cliente para ver sus fiados y recibir un abono.</p>
        </div>
        <a class="pnl__accion" href="{{ route('ventas.index') }}"><i class="fas fa-plus"></i> Vender fiado</a>
    </header>

    <p class="fia__aviso" id="notificacionAbono" role="status" hidden>
        <i class="fas fa-circle-check"></i> <strong>Abono registrado.</strong> La deuda ya quedó actualizada.
    </p>

    {{-- ============ Resumen: cada tarjeta filtra la lista ============ --}}
    <section class="pnl__kpis" aria-label="Resumen del fiado">
        <button type="button" class="kpi" data-filtro="todos">
            <span class="kpi__icono"><i class="fas fa-hand-holding-dollar"></i></span>
            <span class="kpi__titulo">Te deben</span>
            <span class="kpi__valor">{{ $moneda($fiados->sum('saldo_pendiente')) }}</span>
            <span class="kpi__pie">{{ $plural($fiados->count(), 'fiado pendiente', 'fiados pendientes') }}</span>
        </button>
        <button type="button" class="kpi {{ $vencidos->count() ? 'kpi--mal' : '' }}" data-filtro="vencido">
            <span class="kpi__icono"><i class="fas fa-triangle-exclamation"></i></span>
            <span class="kpi__titulo">Ya se vencieron</span>
            <span class="kpi__valor">{{ $moneda($vencidos->sum('saldo_pendiente')) }}</span>
            <span class="kpi__pie">{{ $vencidos->count() ? $plural($vencidos->groupBy('id_cliente')->count(), 'cliente por cobrar', 'clientes por cobrar') : 'Todos están dentro del plazo' }}</span>
        </button>
        <button type="button" class="kpi {{ $pronto->count() ? 'kpi--alerta' : '' }}" data-filtro="pronto">
            <span class="kpi__icono"><i class="fas fa-clock"></i></span>
            <span class="kpi__titulo">Vencen en 3 días</span>
            <span class="kpi__valor">{{ $moneda($pronto->sum('saldo_pendiente')) }}</span>
            <span class="kpi__pie">{{ $plural($pronto->count(), 'fiado', 'fiados') }}</span>
        </button>
        <button type="button" class="kpi" data-filtro="todos">
            <span class="kpi__icono"><i class="fas fa-users"></i></span>
            <span class="kpi__titulo">Clientes que deben</span>
            <span class="kpi__valor">{{ $clientes->count() }}</span>
            <span class="kpi__pie">{{ $clientes->where('estado', 'vencido')->count() }} con algo vencido</span>
        </button>
    </section>

    @if ($clientes->isEmpty())
        <div class="fia__vacio">
            <h2>Nadie te debe</h2>
            <p>Cuando vendas fiado, aquí aparece cada cliente con lo que debe.</p>
            <a class="pnl__accion" href="{{ route('ventas.index') }}">Ir a Ventas</a>
        </div>
    @else
        {{-- ============ Filtros ============ --}}
        <section class="pnl__barra">
            <div class="pnl__atajos" id="atajos" role="group" aria-label="Mostrar">
                <button type="button" data-filtro="todos" class="activo">Todos <span>{{ $clientes->count() }}</span></button>
                <button type="button" data-filtro="vencido">Vencidos <span>{{ $clientes->where('estado', 'vencido')->count() }}</span></button>
                <button type="button" data-filtro="pronto">Vencen pronto <span>{{ $clientes->where('pronto', '>', 0)->count() }}</span></button>
                <button type="button" data-filtro="aldia">Al día <span>{{ $clientes->where('estado', 'aldia')->count() }}</span></button>
            </div>
            <label class="pnl__campo fia__buscar">Buscar cliente
                <input type="search" id="buscarCliente" placeholder="Nombre o teléfono" autocomplete="off">
            </label>
        </section>

        {{-- ============ Un cliente por tarjeta ============ --}}
        <section class="exp__grid fia__grid" id="listaClientes" aria-label="Clientes que deben">
            @foreach ($clientes as $c)
                <article class="fia__card fia__card--{{ $c->estado }}" data-cliente="{{ $c->id }}" data-estado="{{ $c->estado }}"
                         data-vencido="{{ $c->vencidos ? 1 : 0 }}" data-pronto="{{ $c->pronto ? 1 : 0 }}"
                         data-nombre="{{ $c->nombre }}" data-telefono="{{ $c->telefono }}">
                    <div class="fia__card-top">
                        <span class="exp__icono fia__ini" aria-hidden="true">{{ $iniciales($c->nombre) }}</span>
                        <span class="fia__chip fia__chip--{{ $c->estado }}">{{ $etiqueta[$c->estado] }}</span>
                    </div>
                    <h2>{{ $c->nombre }}</h2>
                    <p>
                        {{ $plural($c->creditos->count(), 'fiado', 'fiados') }}
                        @if ($c->vencidos) · {{ $c->vencidos }} vencido{{ $c->vencidos > 1 ? 's' : '' }} @endif
                        <br>{{ $cuando($c->proximo) }}
                    </p>
                    <div class="fia__debe">
                        <small>Debe</small>
                        <strong>{{ $moneda($c->debe) }}</strong>
                    </div>
                    @if ($c->pct > 0)
                        <span class="fia__barra" title="Ya pagó el {{ $c->pct }} %"><i style="width: {{ $c->pct }}%"></i></span>
                        <small class="fia__pagado">Ya pagó el {{ $c->pct }} %</small>
                    @endif
                    <button type="button" class="exp__btn fia__ver" data-ver="{{ $c->id }}">Ver fiados y abonar</button>
                </article>
            @endforeach
        </section>
        <p class="fia__nada" id="sinResultados" hidden>No hay clientes con ese filtro o esa búsqueda.</p>
    @endif

    {{-- ============ Abonos recibidos ============ --}}
    <section class="fia__historial" id="historialAbonos">
        <div class="fia__historial-cab">
            <div>
                <h2>Abonos recibidos</h2>
                <p>Lo último que te han pagado, del más reciente al más antiguo.</p>
            </div>
            <form method="GET" action="{{ route('fiados.index') }}#historialAbonos" class="fia__historial-buscar">
                <input type="search" name="cliente_historial" value="{{ $busquedaHistorial }}" placeholder="Nombre del cliente" aria-label="Buscar abonos de un cliente">
                <button type="submit">Buscar</button>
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
                @if ($historial->previousPageUrl())<a href="{{ $historial->previousPageUrl() }}">Más recientes</a>@else<span></span>@endif
                <span>Página {{ $historial->currentPage() }}</span>
                @if ($historial->nextPageUrl())<a href="{{ $historial->nextPageUrl() }}">Más antiguos</a>@else<span></span>@endif
            </nav>
        @endif
    </section>

    <p class="pnl__nota"><i class="fas fa-shield-halved"></i> Los datos de tus clientes son privados (Ley 1581). Úsalos solo para cobrar lo que te deben.</p>

    {{-- ============ Panel lateral: los fiados de un cliente ============ --}}
    <dialog id="hojaCliente" class="fia__panel" aria-labelledby="hojaTitulo">
        @foreach ($clientes as $c)
            <div class="fia__hoja" data-hoja="{{ $c->id }}" hidden>
                <header class="fia__hoja-cab">
                    <div>
                        <span class="fia__chip fia__chip--{{ $c->estado }}">{{ $etiqueta[$c->estado] }}</span>
                        <h2 id="{{ $loop->first ? 'hojaTitulo' : '' }}">{{ $c->nombre }}</h2>
                        @if ($c->telefono)
                            <a class="fia__tel" href="tel:{{ $c->telefono }}"><i class="fas fa-phone"></i> Llamar al {{ $c->telefono }}</a>
                        @endif
                    </div>
                    <button type="button" class="fia__cerrar" data-cerrar-hoja aria-label="Cerrar" autofocus>✕</button>
                </header>

                <div class="fia__hoja-total">
                    <span>Debe en total</span>
                    <strong>{{ $moneda($c->debe) }}</strong>
                </div>

                <ul class="fia__renglones">
                    @foreach ($c->creditos as $f)
                        @php
                            $d = $dias($f);
                            $pagado = (float) $f->monto_original - (float) $f->saldo_pendiente;
                            $pct = $f->monto_original > 0 ? round($pagado / $f->monto_original * 100) : 0;
                            $vence = Carbon::parse($f->fecha_vencimiento);
                            $fechaVenta = $f->plazo_dias ? $vence->copy()->subDays($f->plazo_dias) : null;
                        @endphp
                        <li class="fia__renglon {{ $d < 0 ? 'fia__renglon--mal' : '' }}">
                            <div class="fia__renglon-info">
                                <small>Venta N.º {{ $f->id_venta }}{{ $fechaVenta ? ' · ' . $fechaVenta->format('d/m/Y') : '' }}</small>
                                <span>Fió {{ $moneda($f->monto_original) }}@if ($pagado > 0) · ya abonó {{ $moneda($pagado) }}@endif</span>
                                @if ($pagado > 0)
                                    <span class="fia__barra"><i style="width: {{ $pct }}%"></i></span>
                                @endif
                                <span class="fia__plazo {{ $d < 0 ? 'fia--mal' : ($d <= 3 ? 'fia--ojo' : '') }}">{{ $cuando($d) }} · {{ $vence->format('d/m/Y') }}</span>
                            </div>
                            <div class="fia__renglon-saldo">
                                <small>Debe</small>
                                <strong>{{ $moneda($f->saldo_pendiente) }}</strong>
                                <button type="button" class="fia__btn fia-abonar"
                                        data-url="{{ route('fiados.abonos.store', ['credito' => $f->id_credito], false) }}"
                                        data-cliente="{{ $c->nombre }}"
                                        data-saldo="{{ $f->saldo_pendiente }}">Abonar</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </dialog>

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
                <button type="button" id="pagarCompleto">Todo: <span id="montoPagoCompleto"></span></button>
                <button type="button" id="pagarMitad">La mitad: <span id="montoMitad"></span></button>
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
</div>
@endsection

@push('scripts')
    <script>window.cajaAbiertaFiado = @json($cajaAbierta);</script>
    <script src="{{ asset('js/fiados.js') }}?v={{ filemtime(public_path('js/fiados.js')) }}"></script>
@endpush
