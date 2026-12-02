@extends('layouts.operativo')

@section('titulo', 'LEDGERA - Ventas')
@section('tema', 'tema-operativo')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/ventas.css') }}">
@endpush

@section('operativo-contenido')

<main class="ventas">

    <header class="ven-header">
        <a href="{{ route('dashboard') }}" class="ven-volver">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div>
            <h1>Nueva venta</h1>
            <p>Registra los productos de tu cliente.</p>
        </div>
    </header>

    <div class="ven-grid">

        <!-- Selección del producto -->
        <section class="ven-panel">

            <h2>
                <i class="fas fa-box"></i>
                Agregar producto
            </h2>

            <form id="formVenta">

                <label for="producto">Producto</label>
                <select id="producto" required></select>

                <label for="tipo">Tipo</label>
                <select id="tipo" required disabled></select>

                <label for="unidad">Unidad comercial</label>
                <select id="unidad" required disabled></select>

                <div class="ven-stock" id="stock">
                    Selecciona un producto y su unidad.
                </div>

                <div class="ven-campos">

                    <div>
                        <label for="cantidad">Cantidad</label>
                        <input type="number" id="cantidad"
                               min="1" max="1000000"
                               step="1" value="1" required>
                    </div>

                    <div>
                        <label for="precio">Precio unitario</label>
                        <input type="text" id="precio"
                            inputmode="decimal" autocomplete="off"
                            placeholder="0" required>
                    </div>

                </div>

                <small id="precioSugerido"></small>

                <div class="ven-subtotal">
                    <span>Subtotal</span>
                    <strong id="subtotal">$0</strong>
                </div>

                <p id="mensajeVenta" role="alert" hidden></p>

                <button type="submit" class="ven-btn" id="agregar" disabled>
                    <i class="fas fa-plus"></i>
                    Agregar producto
                </button>

            </form>

        </section>

        <!-- Carrito de venta -->
        <section class="ven-panel">

            <h2>
                <i class="fas fa-shopping-cart"></i>
                Detalle de venta
            </h2>

            <p id="contador">0 líneas agregadas</p>

            <div id="carrito"></div>

            <div class="ven-vacio" id="carritoVacio">
                <i class="fas fa-shopping-basket"></i>
                <p>Todavía no has agregado productos.</p>
            </div>

            <div class="ven-total">
                <span>Total de venta</span>
                <strong id="totalVenta">$0</strong>
            </div>

            <button type="button" class="ven-btn"
                    id="continuarPago" disabled>
                Continuar al pago
                <i class="fas fa-arrow-right"></i>
            </button>

            <!-- Distribución del pago -->
            <section id="panelPago" hidden>

                <h2>¿Cómo paga el cliente?</h2>

                <div class="ven-pago-rapido">
                    <button type="button" data-pago="efectivo">
                        <i class="fas fa-money-bill"></i>
                        Todo en efectivo
                    </button>

                    <button type="button" data-pago="digital">
                        <i class="fas fa-mobile-alt"></i>
                        Todo digital
                    </button>

                    <button type="button" data-pago="credito">
                        <i class="fas fa-book"></i>
                        Todo fiado
                    </button>
                </div>

                <label for="efectivo">Efectivo ($)</label>
                <input type="text" id="efectivo"
                    inputmode="decimal" autocomplete="off"
                    value="0">
                <!-- Calculadora de cambio -->
                <div id="bloqueCambio" hidden>

                    <label for="efectivoRecibido">
                        Efectivo recibido del cliente (opcional)
                    </label>

                    <input type="text" id="efectivoRecibido"
                        inputmode="decimal"
                        autocomplete="off"
                        placeholder="0">

                    <div class="ven-cambio">
                        <span id="textoCambio">Cambio a entregar</span>
                        <strong id="valorCambio">$0</strong>
                    </div>

                </div>

                <label for="digital">Digital ($)</label>
                <input type="text" id="digital"
                    inputmode="decimal" autocomplete="off"
                    value="0">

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
                <input type="text" id="credito"
                    inputmode="decimal" autocomplete="off"
                    value="0">

                <!-- Cliente -->
                <label for="cliente" id="labelCliente">Cliente (opcional)</label>

                <select id="cliente">
                    <option value="">Seleccionar cliente</option>

                    @foreach ($clientes as $cliente)
                        <option value="{{ $cliente->id_cliente }}"
                                data-plazo="{{ $cliente->plazo_credito_dias }}">
                            {{ $cliente->nombre_completo }}
                        </option>
                    @endforeach

                </select>

                <small id="plazoCredito"></small>

                <!-- Canal comercial -->
                <label for="canal">Canal de venta</label>

                <select id="canal">
                    <option value="Mostrador">Mostrador</option>
                    <option value="Domicilio">Domicilio</option>
                </select>

                <!-- Resumen del pago -->
                <div class="ven-resumen-pago">

                    <div>
                        <span>Total distribuido</span>
                        <strong id="totalDistribuido">$0</strong>
                    </div>

                    <div>
                        <span>Pendiente por distribuir</span>
                        <strong id="saldoPago">$0</strong>
                    </div>

                </div>

                <p id="estadoPago" role="status"></p>

                <button type="button" class="ven-btn"
                        id="registrarVenta" disabled>
                    <i class="fas fa-check-circle"></i>
                    Registrar venta
                </button>

            </section>

                    </section>

                </div>

</main>

@endsection

@push('scripts')
    <script>
        window.catalogoVentas = {{ \Illuminate\Support\Js::from($catalogo) }};
    </script>

    <script src="{{ asset('js/ventas.js') }}"></script>
@endpush