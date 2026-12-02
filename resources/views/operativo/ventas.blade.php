@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Ventas')
@section('tema', 'tema-ventas')

@push('estilos')
    {{-- Encabezado compartido con las demás pantallas --}}
    <link rel="stylesheet" href="{{ asset('css/usuarios.css') }}?v={{ filemtime(public_path('css/usuarios.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/ventas.css') }}?v={{ filemtime(public_path('css/ventas.css')) }}">
@endpush

@section('operativo-contenido')
    <header class="app-header">
        <button class="btn-back" id="btnBack" title="Volver al inicio">
            <i class="fas fa-arrow-left"></i>
        </button>
        <h1 class="header-title">Ventas</h1>
        <div class="header-user">
            <span id="headerUserName"></span>
            <i class="fas fa-user-circle"></i>
        </div>
    </header>

    <main class="app-main vta" id="ventas" data-etapa="elegir">

        @if (!$cajaAbierta)
            {{-- Sin caja abierta no se puede vender: se avisa antes de empezar --}}
            <section class="vta__aviso">
                <span class="vta__aviso-icono" aria-hidden="true">🔒</span>
                <h2>Primero abre tu caja</h2>
                <p>Cada persona vende con su propia caja. Ábrela en el inicio y vuelve aquí.</p>
                <a class="vta__btn" href="{{ url('/dashboard') }}">Ir a abrir mi caja</a>
            </section>
        @else

        <div class="vta__mesa">

            {{-- ============ 1. ELEGIR LO QUE SE VENDE ============ --}}
            <section class="vta__panel" id="panelElegir" aria-labelledby="tituloElegir">
                <div class="vta__panel-cab">
                    <h2 id="tituloElegir">¿Qué vas a vender?</h2>
                    <label class="vta__buscar" id="cajaBuscar" hidden>
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" id="buscar" placeholder="Buscar producto" autocomplete="off" aria-label="Buscar producto">
                    </label>
                </div>

                <div class="vta__productos" id="productos" role="group" aria-label="Productos"></div>
                <p class="vta__nada" id="sinProductos" hidden>No hay productos para vender. Regístralos en Inventario.</p>

                <div class="vta__paso" id="pasoTipo" hidden>
                    <h3>¿Cuál <span id="nombreProducto"></span>?</h3>
                    <div class="vta__chips" id="tipos" role="group" aria-label="Tipo"></div>
                </div>

                <div class="vta__paso" id="pasoUnidad" hidden>
                    <h3>¿En qué presentación?</h3>
                    <div class="vta__presentaciones" id="unidades" role="group" aria-label="Presentación"></div>
                </div>

                <div class="vta__paso vta__detalle" id="pasoCantidad" hidden>
                    <div class="vta__cantidad">
                        <span class="vta__etiqueta" id="etqCantidad">¿Cuántos?</span>
                        <div class="vta__stepper">
                            <button type="button" id="menos" aria-label="Uno menos">−</button>
                            <input type="text" id="cantidad" inputmode="numeric" value="1" aria-labelledby="etqCantidad" autocomplete="off">
                            <button type="button" id="mas" aria-label="Uno más">+</button>
                        </div>
                    </div>
                    <div class="vta__precio">
                        <label class="vta__etiqueta" for="precio" id="etqPrecio">Precio de cada uno</label>
                        <div class="vta__dinero"><span>$</span><input type="text" id="precio" inputmode="decimal" autocomplete="off"></div>
                        <small id="precioSugerido"></small>
                    </div>
                    <p class="vta__stock" id="stock" role="status"></p>
                    <p class="vta__error" id="mensajeVenta" role="alert" hidden></p>
                    <button type="button" class="vta__btn vta__btn--grande" id="agregar" disabled>
                        Agregar a la cuenta <span id="subtotal"></span>
                    </button>
                </div>
            </section>

            {{-- ============ 2. COBRAR ============ --}}
            <section class="vta__panel vta__cobro" id="panelPago" aria-labelledby="tituloCobro" hidden>
                <button type="button" class="vta__volver" id="seguirAgregando"><i class="fas fa-arrow-left"></i> Seguir agregando productos</button>
                <h2 id="tituloCobro">¿Cómo paga el cliente?</h2>

                <div class="vta__formas" role="group" aria-label="Forma de pago">
                    <button type="button" data-forma="efectivo"><span aria-hidden="true">💵</span>Efectivo</button>
                    <button type="button" data-forma="digital"><span aria-hidden="true">📱</span>Transferencia</button>
                    <button type="button" data-forma="fiado"><span aria-hidden="true">📒</span>Fiado</button>
                    <button type="button" data-forma="dividir"><span aria-hidden="true">✂️</span>Una parte y otra</button>
                </div>

                {{-- Dividir: una parte en cada forma de pago --}}
                <div class="vta__bloque" id="bloqueDividir" hidden>
                    <p class="vta__ayuda">Escribe cuánto paga de cada forma. Debe sumar <strong id="totalDividir"></strong>.</p>
                    <div class="vta__partes">
                        <label><span>💵 Efectivo</span><div class="vta__dinero"><span>$</span><input type="text" id="efectivo" inputmode="decimal" autocomplete="off"></div></label>
                        <label><span>📱 Transferencia</span><div class="vta__dinero"><span>$</span><input type="text" id="digital" inputmode="decimal" autocomplete="off"></div></label>
                        <label><span>📒 Fiado</span><div class="vta__dinero"><span>$</span><input type="text" id="credito" inputmode="decimal" autocomplete="off"></div></label>
                    </div>
                    <p class="vta__falta" id="faltaDividir"></p>
                </div>

                {{-- Transferencia: ¿por dónde? --}}
                <div class="vta__bloque" id="bloqueDigital" hidden>
                    <h3>¿Por dónde transfirió?</h3>
                    <div class="vta__chips" id="medios" role="group" aria-label="Medio digital">
                        <button type="button" data-medio="Nequi">Nequi</button>
                        <button type="button" data-medio="Daviplata">Daviplata</button>
                        <button type="button" data-medio="Bre-B">Bre-B</button>
                    </div>
                </div>

                {{-- Fiado: ¿a quién? --}}
                <div class="vta__bloque" id="bloqueFiado" hidden>
                    <h3>¿A quién le fías?</h3>
                    <label class="vta__buscar vta__buscar--ancho">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" id="buscarCliente" placeholder="Buscar cliente" autocomplete="off" aria-label="Buscar cliente">
                    </label>
                    <div class="vta__clientes" id="clientes" role="radiogroup" aria-label="Cliente"></div>
                    <p class="vta__ayuda">¿Cliente nuevo? Regístralo primero en <a href="{{ url('/catalogos/clientes') }}">Clientes</a>.</p>
                </div>

                {{-- Efectivo: calcular las vueltas --}}
                <div class="vta__bloque" id="bloqueCambio" hidden>
                    <h3>¿Con cuánto pagó?</h3>
                    <div class="vta__billetes" id="billetes"></div>
                    <div class="vta__dinero vta__dinero--grande"><span>$</span><input type="text" id="efectivoRecibido" inputmode="decimal" autocomplete="off" placeholder="Otro valor" aria-label="Efectivo recibido"></div>
                    <div class="vta__vueltas" id="vueltas" hidden>
                        <span id="textoCambio">Devuelva</span>
                        <strong id="valorCambio"></strong>
                    </div>
                </div>

                <div class="vta__entrega" role="group" aria-label="Cómo se entrega">
                    <span class="vta__etiqueta">Entrega</span>
                    <div class="vta__segmento">
                        <button type="button" data-canal="Mostrador" aria-pressed="true">En el puesto</button>
                        <button type="button" data-canal="Domicilio" aria-pressed="false">A domicilio</button>
                    </div>
                </div>

                <p class="vta__estado" id="estadoPago" role="status"></p>
                <button type="button" class="vta__btn vta__btn--grande" id="registrarVenta" disabled>
                    Registrar venta <span id="totalRegistrar"></span>
                </button>
            </section>

            {{-- ============ LA CUENTA (recibo) ============ --}}
            <aside class="vta__cuenta" id="cuenta" aria-label="La cuenta">
                <button type="button" class="vta__cuenta-barra" id="abrirCuenta" aria-expanded="false" aria-controls="cuenta">
                    <span>🧾 <span id="contadorBarra">Cuenta vacía</span></span>
                    <strong id="totalBarra">$0</strong>
                </button>
                <div class="vta__recibo">
                    <div class="vta__recibo-cab">
                        <h2>La cuenta</h2>
                        <span id="contador">Sin productos</span>
                    </div>
                    <ol class="vta__lineas" id="carrito"></ol>
                    <p class="vta__recibo-vacio" id="carritoVacio">Toca un producto para empezar.</p>
                    <div class="vta__recibo-total">
                        <span>Total</span>
                        <strong id="totalVenta">$0</strong>
                    </div>
                    <button type="button" class="vta__btn vta__btn--grande" id="continuarPago" disabled>Cobrar</button>
                </div>
            </aside>
        </div>

        {{-- Venta registrada --}}
        <div class="vta-exito" id="exito" hidden role="dialog" aria-modal="true" aria-labelledby="exitoTitulo">
            <div class="vta-exito__caja">
                <svg class="vta-exito__check" viewBox="0 0 52 52" aria-hidden="true">
                    <circle cx="26" cy="26" r="24"></circle>
                    <path d="M15 27 l7 7 l15 -16"></path>
                </svg>
                <h2 id="exitoTitulo">Venta registrada</h2>
                <p class="vta-exito__monto" id="exitoMonto"></p>
                <p id="exitoDetalle"></p>
                <p class="vta-exito__vueltas" id="exitoVueltas" hidden></p>
                <button type="button" class="vta__btn vta__btn--grande" id="nuevaVenta">Nueva venta</button>
            </div>
        </div>
        @endif
    </main>
@endsection

@push('scripts')
    @if ($cajaAbierta)
        <script>
            window.catalogoVentas = @json($catalogo);
            window.clientesVentas = @json($clientes);
        </script>
        <script src="{{ asset('js/ventas.js') }}?v={{ filemtime(public_path('js/ventas.js')) }}"></script>
    @else
        <script>
            document.getElementById('btnBack')?.addEventListener('click', () => { window.location.href = window.LEDGERA.base + '/dashboard'; });
            if (window.LEDGERA.usuario) document.getElementById('headerUserName').textContent = window.LEDGERA.usuario.nombre;
        </script>
    @endif
@endpush
