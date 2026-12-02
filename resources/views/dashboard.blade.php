@extends('layouts.operativo')

@section('titulo', 'Ledgera · Dashboard')
@section('tema', 'tema-operativo')

@push('estilos')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
@endpush

@section('operativo-contenido')
    <main class="main experience-home">

        <header class="experience-header">
            <span class="experience-eyebrow">
                TU ESPACIO DE TRABAJO
            </span>

            <h1 class="saludo" id="saludo"></h1>

            <p>
                Tu negocio, tus decisiones.
                Todo en un solo lugar.
            </p>
        </header>

        {{-- Caja --}}
        <section class="experience-caja">

            <div class="experience-caja-info">
                <div class="experience-caja-icon">
                    <i class="fas fa-wallet"></i>
                </div>

                <div>
                    <h2>Mi caja</h2>
                    <p>El control de tu jornada.</p>
                </div>
            </div>

            <div class="caja-estado" id="cajaEstado" hidden></div>

            <button type="button" class="btn-cierre" id="btnCierre" disabled>
                <span id="btnCajaTexto">Cargando caja…</span>
                <i class="fas fa-arrow-right"></i>
            </button>

        </section>

        {{-- Operaciones principales --}}
        <section class="experience-section">

            <div class="experience-section-heading">
                <h2>Empieza a trabajar</h2>
                <p>Las operaciones de tu día a día.</p>
            </div>

            <div class="experience-primary">

                <button type="button" class="card experience-venta" data-modulo="ventas">

                    <div class="experience-card-top">
                        <div class="card__icono">
                            <i class="fas fa-bag-shopping"></i>
                        </div>
                        <i class="fas fa-arrow-up-right-from-square"></i>
                    </div>

                    <div class="experience-card-copy">
                        <span class="experience-kicker">COMERCIAL</span>
                        <span class="card__texto">Nueva venta</span>
                        <span class="experience-description">
                            Registra productos, cobra y continúa.
                        </span>
                    </div>

                    <span class="experience-card-action">
                        Empezar venta
                        <i class="fas fa-arrow-right"></i>
                    </span>

                </button>

                <button type="button" class="card experience-fiado" data-modulo="fiado">

                    <div class="experience-card-top">
                        <div class="card__icono">
                            <i class="fas fa-hand-holding-dollar"></i>
                        </div>
                        <i class="fas fa-arrow-up-right-from-square"></i>
                    </div>

                    <div class="experience-card-copy">
                        <span class="experience-kicker">CARTERA</span>
                        <span class="card__texto">Fiados</span>
                        <span class="experience-description">
                            Consulta deudas y registra abonos.
                        </span>
                    </div>

                    <span class="experience-card-action">
                        Gestionar fiados
                        <i class="fas fa-arrow-right"></i>
                    </span>

                </button>

            </div>
        </section>

        {{-- Operaciones complementarias --}}
        <section class="experience-section">

            <div class="experience-section-heading">
                <h2>Gestiona tu negocio</h2>
                <p>Mantén todo bajo control.</p>
            </div>

            <div class="experience-secondary">

                @foreach ([['inventario', 'Inventario', 'Gestiona tus productos', 'fa-boxes-stacked'], ['egresos', 'Egresos', 'Controla tus salidas', 'fa-arrow-trend-up'], ['exportaciones', 'Exportaciones', 'Consulta disponibilidad', 'fa-file-export']] as [$modulo, $nombre, $descripcion, $icono])
                    <button type="button" class="card" data-modulo="{{ $modulo }}"
                        @if ($modulo === 'exportaciones') data-solo="Dueno" @endif>

                        <div class="experience-card-top">
                            <div class="card__icono">
                                <i class="fas {{ $icono }}"></i>
                            </div>
                            <i class="fas fa-chevron-right"></i>
                        </div>

                        <span class="card__texto">
                            {{ $nombre }}
                        </span>

                        <span class="experience-description">
                            {{ $descripcion }}
                        </span>

                    </button>
                @endforeach

            </div>

        </section>

    </main>

    <footer class="footer">
        <div>
            © 2026 <strong>LEDGERA</strong>
            · Diseñado para tu jornada.
        </div>

        <div class="footer__links">
            <a href="{{ route('terminos') }}">Términos y condiciones</a>
            <a href="{{ route('privacidad') }}">Política de privacidad</a>
            <a href="#" data-reportar>Soporte</a>
        </div>
    </footer>

    <!-- ============ VENTANA: ABRIR CAJA / CORREGIR MONTO (RF-020) ============ -->
    <div class="modal-caja" id="modalCaja" hidden>
        <div class="modal-caja__caja" role="dialog" aria-modal="true" aria-labelledby="cajaTitulo">
            <h2 id="cajaTitulo">Abrir caja</h2>
            <p class="modal-caja__ayuda" id="cajaAyuda">¿Con cuánto efectivo empiezas?</p>

            <div class="modal-caja__monto">
                <span>$</span>
                <input type="text" id="cajaMonto" inputmode="numeric" autocomplete="off" aria-label="Efectivo inicial">
            </div>
            <small class="modal-caja__nota" id="cajaNota"></small>

            <p class="modal-caja__msg" id="cajaMsg" role="alert" hidden></p>

            <div class="modal-caja__botones">
                <button type="button" class="modal-caja__cancelar" id="cajaCancelar">Cancelar</button>
                <button type="button" class="modal-caja__confirmar" id="cajaConfirmar">Confirmar</button>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    <script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
    <script src="{{ asset('js/caja.js') }}?v={{ filemtime(public_path('js/caja.js')) }}"></script>
@endpush

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/caja.css') }}?v={{ filemtime(public_path('css/caja.css')) }}">
@endpush
