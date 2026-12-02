@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Ventas')
@section('tema', 'tema-operativo')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/ventas.css') }}?v={{ filemtime(public_path('css/ventas.css')) }}">
@endpush

@section('operativo-contenido')
<main class="ventas" id="experienciaVenta" data-etapa="1">
    <header class="ven-header">
        <a href="{{ route('dashboard') }}" class="ven-volver" aria-label="Volver al inicio"><i class="fas fa-arrow-left"></i></a>
        <div>
            <span class="ven-kicker">ESPACIO COMERCIAL</span>
            <h1>Nueva venta</h1>
            <p>Elige los productos y cobra en pocos pasos.</p>
        </div>
    </header>

    <section class="ven-flujo" aria-label="Progreso de la venta">
        <ol class="ven-etapas">
            <li data-etapa-paso="1" aria-current="step"><b>1</b><span>Productos</span></li>
            <li data-etapa-paso="2"><b>2</b><span>Revisar</span></li>
            <li data-etapa-paso="3"><b>3</b><span>Cobrar</span></li>
        </ol>
        <div class="ven-guia" aria-live="polite" aria-atomic="true">
            <strong id="venFlujoTitulo">Construye tu venta</strong>
            <span id="venFlujoTexto">Agrega el primer producto para comenzar.</span>
        </div>
    </section>

    <div class="ven-grid">
        <section class="ven-panel ven-producto">
            <span class="ven-kicker">PRODUCTOS</span>
            <h2><i class="fas fa-box"></i> Elige un producto</h2>
            <form id="formVenta">
                <div class="ven-selector" id="venSelectorProducto">
                    <label for="producto">¿Qué producto?</label>
                    <select id="producto" required></select>
                    <div class="ven-choices" id="venProductos" hidden>
                        <div class="ven-choice-grid" id="venCardsProducto" role="group" aria-label="Productos disponibles"></div>
                        <p id="venSinProductos" class="ven-choices-empty" hidden>No hay productos disponibles para vender.</p>
                    </div>
                </div>
                <div class="ven-selector" id="venSelectorTipo">
                    <label for="tipo">¿Qué tipo?</label>
                    <select id="tipo" required disabled></select>
                    <div class="ven-choices ven-choice-grid" id="venCardsTipo" role="group" aria-label="Tipos del producto" hidden></div>
                </div>
                <div class="ven-selector" id="venSelectorUnidad">
                    <label for="unidad">¿En qué unidad?</label>
                    <select id="unidad" required disabled></select>
                    <div class="ven-choices ven-choice-grid" id="venCardsUnidad" role="group" aria-label="Unidades comerciales" hidden></div>
                </div>
                <div id="venDetalleProducto">
                <div class="ven-stock" id="stock" role="status">Selecciona un producto y su unidad.</div>
                <div class="ven-campos">
                    <div>
                        <label for="cantidad">Cantidad</label>
                        <input type="number" id="cantidad" min="1" max="1000000" step="1" value="1" required>
                    </div>
                    <div>
                        <label for="precio">Precio unitario</label>
                        <input type="text" id="precio" inputmode="decimal" autocomplete="off" placeholder="0,00" required>
                    </div>
                </div>
                <small id="precioSugerido"></small>
                </div>
                <div class="ven-subtotal"><span>Subtotal</span><strong id="subtotal">$0</strong></div>
                <p id="mensajeVenta" role="alert" hidden></p>
                <button type="submit" class="ven-btn" id="agregar" disabled><i class="fas fa-plus"></i> Agregar producto</button>
            </form>
        </section>

        <section class="ven-panel ven-carrito">
            <span class="ven-kicker">RESUMEN</span>
            <h2><i class="fas fa-shopping-cart"></i> Tu venta</h2>
            <p id="contador">0 productos agregados</p>
            <div id="carrito"></div>
            <div class="ven-vacio" id="carritoVacio">
                <i class="fas fa-shopping-basket"></i>
                <p>Todavía no has agregado productos.</p>
            </div>
            <div class="ven-ticket">
                <div class="ven-total"><span>Total de la venta</span><strong id="totalVenta">$0</strong></div>
                <button type="button" class="ven-btn" id="continuarPago" disabled>Continuar al pago <i class="fas fa-arrow-right"></i></button>
            </div>
        </section>
    </div>

    <section class="ven-panel ven-checkout" id="panelPago" hidden>
        <span class="ven-kicker">PAGO</span>
        <h2>¿Cómo paga el cliente?</h2>
        <div class="ven-pago-rapido">
            <button type="button" data-pago="efectivo"><i class="fas fa-money-bill"></i> Todo en efectivo</button>
            <button type="button" data-pago="digital"><i class="fas fa-mobile-alt"></i> Todo digital</button>
            <button type="button" data-pago="credito"><i class="fas fa-book"></i> Todo fiado</button>
        </div>
        <div class="ven-cobro-grid">
            <div class="ven-cobro-campos">
                <label for="efectivo">Efectivo ($)</label>
                <input type="text" id="efectivo" inputmode="decimal" autocomplete="off" placeholder="0,00">
                <div id="bloqueCambio" hidden>
                    <label for="efectivoRecibido">Efectivo recibido del cliente (opcional)</label>
                    <input type="text" id="efectivoRecibido" inputmode="decimal" autocomplete="off" placeholder="0">
                    <div class="ven-cambio"><span id="textoCambio">Cambio a entregar</span><strong id="valorCambio">$0</strong></div>
                </div>
                <label for="digital">Digital ($)</label>
                <input type="text" id="digital" inputmode="decimal" autocomplete="off" placeholder="0,00">
                <div id="bloqueDigital" hidden>
                    <label for="medioDigital">Medio digital</label>
                    <select id="medioDigital">
                        <option value="">Seleccionar medio</option>
                        <option value="Nequi">Nequi</option>
                        <option value="Daviplata">Daviplata</option>
                        <option value="Bre-B">Bre-B</option>
                    </select>
                </div>
                <label for="credito">Fiado ($)</label>
                <input type="text" id="credito" inputmode="decimal" autocomplete="off" placeholder="0,00">
            </div>
            <div class="ven-cobro-detalle">
                <label for="cliente" id="labelCliente">Cliente (opcional)</label>
                <select id="cliente">
                    <option value="">Seleccionar cliente</option>
                    @foreach ($clientes as $cliente)
                        <option value="{{ $cliente->id_cliente }}" data-plazo="{{ $cliente->plazo_credito_dias }}">{{ $cliente->nombre_completo }}</option>
                    @endforeach
                </select>
                <small id="plazoCredito"></small>
                <label for="canal">Canal de venta</label>
                <select id="canal">
                    <option value="Mostrador">Mostrador</option>
                    <option value="Domicilio">Domicilio</option>
                </select>
                <div class="ven-resumen-pago">
                    <div><span>Total distribuido</span><strong id="totalDistribuido">$0</strong></div>
                    <div><span>Pendiente por distribuir</span><strong id="saldoPago">$0</strong></div>
                </div>
                <p id="estadoPago" role="status"></p>
                <button type="button" class="ven-btn" id="registrarVenta" disabled><i class="fas fa-check-circle"></i> Registrar venta</button>
            </div>
        </div>
    </section>
</main>
@endsection

@push('scripts')
    <script>
        window.catalogoVentas = {{ \Illuminate\Support\Js::from($catalogo) }};
    </script>
    <script src="{{ asset('js/ventas.js') }}?v={{ filemtime(public_path('js/ventas.js')) }}"></script>
@endpush
