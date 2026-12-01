document.addEventListener('DOMContentLoaded', () => {

    // =====================================================
    // ESTADO Y ELEMENTOS DEL DOM
    // =====================================================

    const catalogo = window.catalogoVentas;
    const carrito = [];

    const $ = id => document.getElementById(id);

    const producto = $('producto');
    const tipo = $('tipo');
    const unidad = $('unidad');
    const cantidad = $('cantidad');
    const precio = $('precio');

    const efectivo = $('efectivo');
    const digital = $('digital');
    const credito = $('credito');
    const cliente = $('cliente');
    const medioDigital = $('medioDigital');
    const efectivoRecibido = $('efectivoRecibido');

    const camposPago = [efectivo, digital, credito];

    const MAX_CENTAVOS = 999999999999;
    const MAX_LINEAS = 150;

    let seleccionado = null;
    let enviando = false;

    // =====================================================
    // UTILIDADES MONETARIAS
    // =====================================================

    function moneda(centavos) {
        return new Intl.NumberFormat('es-CO', {
            style: 'currency',
            currency: 'COP',
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        }).format(centavos / 100);
    }

    function aCentavos(valor) {
        return Math.round(Number(valor) * 100);
    }

    function leerMonto(campo) {

        const valor = campo.value;

        if (valor === '') return 0;

        const formato = /^(?:\d{1,10}|\d{1,3}(?:\.\d{3}){1,3})(?:,\d{1,2})?$/;

        if (!formato.test(valor)) {
            return null;
        }

        const normalizado = valor.replace(/\./g, '');

        const [entero, decimal = ''] = normalizado.split(',');

        const centavos =
            Number(entero) * 100 +
            Number(decimal.padEnd(2, '0'));

        if (!Number.isSafeInteger(centavos) ||
            centavos < 0 ||
            centavos > MAX_CENTAVOS) {

            return null;
        }

        return centavos;
    }

    function formatearMonto(centavos) {

        const entero = Math.floor(centavos / 100);
        const decimal = centavos % 100;

        const miles = String(entero).replace(
            /\B(?=(\d{3})+(?!\d))/g, '.'
        );

        return decimal === 0
            ? miles
            : `${miles},${String(decimal).padStart(2, '0')}`;
    }

    function formatearEntrada(campo) {

        const monto = leerMonto(campo);

        if (monto === null || campo.value === '') return;

        campo.value = formatearMonto(monto);
    }

    // =====================================================
    // UTILIDADES GENERALES
    // =====================================================

    function opciones(select, datos, texto) {

        select.replaceChildren(new Option(texto, ''));

        datos.forEach(dato => {
            select.add(new Option(dato.nombre, dato.id));
        });
    }

    function unicos(datos, campoId, campoNombre) {

        return [...new Map(
            datos.map(dato => [
                dato[campoId],
                {
                    id: dato[campoId],
                    nombre: dato[campoNombre]
                }
            ])
        ).values()];
    }

    function mostrarError(mensaje = '') {

        $('mensajeVenta').textContent = mensaje;
        $('mensajeVenta').hidden = !mensaje;
    }

    function obtenerTotal() {

        return carrito.reduce(
            (suma, item) => suma + item.subtotal,
            0
        );
    }

    function marcarInvalido(campo, invalido, mensaje = '') {

        campo.setCustomValidity(invalido ? mensaje : '');

        campo.setAttribute(
            'aria-invalid',
            String(invalido)
        );
    }

    // =====================================================
    // SELECCIÓN DE PRODUCTOS
    // =====================================================

    function limpiarSeleccion() {

        seleccionado = null;
        precio.value = '';

        $('precioSugerido').textContent = '';
        $('agregar').disabled = true;

        mostrarError();
        calcularSubtotal();
    }

    function reiniciarFormulario() {

        producto.value = '';

        opciones(tipo, [], 'Seleccionar tipo');
        opciones(unidad, [], 'Seleccionar unidad');

        tipo.disabled = true;
        unidad.disabled = true;

        cantidad.value = 1;

        limpiarSeleccion();

        producto.focus();
    }

    // Producto -> tipos.

    producto.addEventListener('change', () => {

        const filtrados = catalogo.filter(item =>
            String(item.id_producto) === producto.value
        );

        opciones(
            tipo,
            unicos(filtrados, 'id_tipo', 'nombre_tipo'),
            'Seleccionar tipo'
        );

        tipo.disabled = !producto.value;

        opciones(unidad, [], 'Seleccionar unidad');

        unidad.disabled = true;

        limpiarSeleccion();
    });

    // Tipo -> unidades comerciales.

    tipo.addEventListener('change', () => {

        const filtrados = catalogo.filter(item =>
            String(item.id_tipo) === tipo.value &&
            String(item.id_producto) === producto.value
        );

        opciones(
            unidad,
            unicos(
                filtrados,
                'id_inventario',
                'unidad_comercial'
            ),
            'Seleccionar unidad'
        );

        unidad.disabled = !tipo.value;

        limpiarSeleccion();
    });

    // Unidad -> inventario y precio sugerido.

    unidad.addEventListener('change', () => {

        limpiarSeleccion();

        seleccionado = catalogo.find(item =>
            String(item.id_inventario) === unidad.value &&
            String(item.id_tipo) === tipo.value &&
            String(item.id_producto) === producto.value
        );

        if (!seleccionado) return;

        const sugerido = aCentavos(
            seleccionado.precio_venta_diario
        );

        precio.value = formatearMonto(sugerido);
        cantidad.value = 1;

        $('precioSugerido').textContent =
            'Precio sugerido: ' + moneda(sugerido);

        calcularSubtotal();
    });

    // =====================================================
    // SUBTOTAL Y EXISTENCIAS
    // =====================================================

    function calcularSubtotal() {

        const monto = leerMonto(precio);
        const unidades = Number(cantidad.value);

        const precioValido = monto !== null && monto > 0;

        const cantidadValida =
            Number.isInteger(unidades) &&
            unidades > 0 &&
            unidades <= 1000000;

        marcarInvalido(
            precio,
            precio.value !== '' && !precioValido,
            'Ingresa un precio válido mayor que cero.'
        );

        const subtotal = unidades * (monto ?? 0);

        const subtotalValido =
            precioValido &&
            cantidadValida &&
            Number.isSafeInteger(subtotal) &&
            subtotal <= MAX_CENTAVOS;

        $('subtotal').textContent = moneda(
            subtotalValido ? subtotal : 0
        );

        $('agregar').disabled =
            enviando ||
            !seleccionado ||
            !subtotalValido;

        const stock = $('stock');

        stock.classList.remove('alerta');

        if (!seleccionado) {

            stock.textContent =
                'Selecciona un producto y su unidad.';

            return;
        }

        const agregados = carrito
            .filter(item =>
                item.id_inventario === seleccionado.id_inventario
            )
            .reduce(
                (suma, item) => suma + item.cantidad,
                0
            );

        const disponible =
            Number(seleccionado.stock_actual) - agregados;

        stock.textContent =
            `Disponible: ${disponible} · ${seleccionado.unidad_comercial}`;

        if (unidades > disponible) {

            stock.classList.add('alerta');

            stock.textContent +=
                ' — La cantidad supera las existencias.';
        }
    }

    cantidad.addEventListener('input', calcularSubtotal);

    precio.addEventListener('input', calcularSubtotal);

    precio.addEventListener('blur', () => {

        formatearEntrada(precio);
        calcularSubtotal();
    });

    // =====================================================
    // AGREGAR PRODUCTOS AL CARRITO
    // =====================================================

    $('formVenta').addEventListener('submit', event => {

        event.preventDefault();

        mostrarError();

        if (enviando || !seleccionado) return;

        const unidades = Number(cantidad.value);
        const valor = leerMonto(precio);

        if (!Number.isInteger(unidades) ||
            unidades <= 0 ||
            unidades > 1000000 ||
            !Number.isSafeInteger(valor) ||
            valor <= 0) {

            mostrarError(
                'Ingresa una cantidad y un precio válidos.'
            );

            return;
        }

        if (carrito.length >= MAX_LINEAS) {

            mostrarError(
                'Alcanzaste el máximo de líneas por venta.'
            );

            return;
        }

        const subtotal = unidades * valor;
        const acumulado = obtenerTotal();

        if (!Number.isSafeInteger(subtotal) ||
            acumulado + subtotal > MAX_CENTAVOS) {

            mostrarError(
                'La venta supera el valor máximo permitido.'
            );

            return;
        }

        carrito.push({

            id_inventario: seleccionado.id_inventario,
            nombre: seleccionado.nombre_producto,
            tipo: seleccionado.nombre_tipo,
            unidad: seleccionado.unidad_comercial,
            cantidad: unidades,
            precio: valor,
            subtotal: subtotal

        });

        renderizarCarrito();

        reiniciarFormulario();
    });

    // =====================================================
    // RENDERIZAR CARRITO
    // =====================================================

    function renderizarCarrito() {

        const contenedor = $('carrito');

        contenedor.replaceChildren();

        carrito.forEach((item, index) => {

            const fila = document.createElement('div');
            fila.className = 'ven-item';

            const detalle = document.createElement('div');

            const nombre = document.createElement('strong');

            nombre.textContent =
                `${item.nombre} - ${item.tipo}`;

            const descripcion = document.createElement('small');

            descripcion.textContent =
                `${item.cantidad} × ${item.unidad} · ${moneda(item.precio)}`;

            detalle.append(nombre, descripcion);

            const subtotal = document.createElement('strong');

            subtotal.textContent = moneda(item.subtotal);

            const eliminar = document.createElement('button');

            eliminar.type = 'button';
            eliminar.className = 'ven-eliminar';

            eliminar.setAttribute(
                'aria-label',
                'Eliminar producto'
            );

            eliminar.innerHTML =
                '<i class="fas fa-trash"></i>';

            eliminar.addEventListener('click', () => {

                if (enviando) return;

                carrito.splice(index, 1);

                renderizarCarrito();
                calcularSubtotal();
            });

            fila.append(detalle, subtotal, eliminar);

            contenedor.append(fila);
        });

        $('totalVenta').textContent = moneda(obtenerTotal());

        $('contador').textContent =
            `${carrito.length} líneas agregadas`;

        $('carritoVacio').hidden = carrito.length > 0;

        actualizarPago();
    }

    // =====================================================
    // CALCULADORA DE CAMBIO
    // =====================================================

    function actualizarCambio(montoEfectivo) {

        const bloque = $('bloqueCambio');
        const texto = $('textoCambio');
        const valor = $('valorCambio');

        const tarjeta = bloque.querySelector('.ven-cambio');

        bloque.hidden = !(montoEfectivo > 0);

        efectivoRecibido.disabled = !(montoEfectivo > 0);

        tarjeta.classList.remove('alerta');

        marcarInvalido(efectivoRecibido, false);

        // No hay pago en efectivo.

        if (!(montoEfectivo > 0)) {

            efectivoRecibido.value = '';

            texto.textContent = 'Cambio a entregar';
            valor.textContent = '—';

            return true;
        }

        // La calculadora es opcional.

        if (efectivoRecibido.value === '') {

            texto.textContent = 'Cambio a entregar';
            valor.textContent = '—';

            return true;
        }

        const recibido = leerMonto(efectivoRecibido);

        // Importe incorrecto.

        if (recibido === null) {

            texto.textContent = 'Importe inválido';
            valor.textContent = '—';

            tarjeta.classList.add('alerta');

            marcarInvalido(
                efectivoRecibido,
                true,
                'Ingresa un importe válido.'
            );

            return false;
        }

        const cambio = recibido - montoEfectivo;

        // Dinero insuficiente.

        if (cambio < 0) {

            texto.textContent = 'Efectivo faltante';
            valor.textContent = moneda(Math.abs(cambio));

            tarjeta.classList.add('alerta');

            marcarInvalido(
                efectivoRecibido,
                true,
                'El efectivo recibido es insuficiente.'
            );

            return false;
        }

        texto.textContent = 'Cambio a entregar';
        valor.textContent = moneda(cambio);

        return true;
    }

    // =====================================================
    // DISTRIBUCIÓN DEL PAGO
    // =====================================================

    function actualizarPago() {

        if (enviando) return false;

        const total = obtenerTotal();

        $('continuarPago').disabled = carrito.length === 0;

        $('registrarVenta').disabled = true;

        if (carrito.length === 0) {

            $('panelPago').hidden = true;

            camposPago.forEach(campo => {
                campo.value = '0';
            });

            cliente.value = '';
            medioDigital.value = '';
            efectivoRecibido.value = '';
        }

        const montoEfectivo = leerMonto(efectivo);
        const montoDigital = leerMonto(digital);
        const montoCredito = leerMonto(credito);

        const cambioValido = actualizarCambio(montoEfectivo);

        // Validación individual de los importes.

        camposPago.forEach(campo => {

            marcarInvalido(
                campo,
                leerMonto(campo) === null,
                'Ingresa un importe monetario válido.'
            );
        });

        // Medio digital.

        $('bloqueDigital').hidden = !(montoDigital > 0);

        medioDigital.required = montoDigital > 0;
        medioDigital.disabled = !(montoDigital > 0);

        if (!(montoDigital > 0)) {

            medioDigital.value = '';
        }

        // Cliente y plazo de crédito.

        cliente.required = montoCredito > 0;

        $('labelCliente').textContent = montoCredito > 0
            ? 'Cliente (obligatorio)'
            : 'Cliente (opcional)';

        const opcion = cliente.selectedOptions[0];

        $('plazoCredito').textContent =
            montoCredito > 0 && cliente.value
                ? `Plazo de crédito: ${opcion.dataset.plazo} días`
                : '';

        const estado = $('estadoPago');

        estado.classList.remove('correcto');

        // Verificar formatos monetarios.

        if ([montoEfectivo, montoDigital, montoCredito]
            .some(monto => monto === null)) {

            $('totalDistribuido').textContent = '—';
            $('saldoPago').textContent = '—';

            estado.textContent = 'Ingresa importes válidos.';

            return false;
        }

        const distribuido =
            montoEfectivo +
            montoDigital +
            montoCredito;

        const saldo = total - distribuido;

        $('totalDistribuido').textContent =
            moneda(distribuido);

        $('saldoPago').textContent = moneda(saldo);

        // Validaciones de negocio.

        if (total <= 0) {

            estado.textContent =
                'Agrega productos a la venta.';

            return false;
        }

        if (saldo > 0) {

            estado.textContent =
                'Falta distribuir parte del pago.';

            return false;
        }

        if (saldo < 0) {

            estado.textContent =
                'Los importes superan el total.';

            return false;
        }

        if (montoDigital > 0 && !medioDigital.value) {

            estado.textContent =
                'Selecciona el medio digital.';

            return false;
        }

        if (montoCredito > 0 && !cliente.value) {

            estado.textContent =
                'Selecciona el cliente del fiado.';

            return false;
        }

        if (!cambioValido) {

            estado.textContent =
                'Verifica el efectivo recibido del cliente.';

            return false;
        }

        estado.textContent =
            'Distribución del pago correcta.';

        estado.classList.add('correcto');

        $('registrarVenta').disabled = false;

        return true;
    }

    // =====================================================
    // EVENTOS DE PAGO
    // =====================================================

    $('continuarPago').addEventListener('click', () => {

        if (enviando || !carrito.length) return;

        $('panelPago').hidden = false;

        actualizarPago();

        $('panelPago').scrollIntoView({

            behavior: 'smooth',
            block: 'nearest'

        });
    });

    // Botones de pago rápido.

    document.querySelectorAll('[data-pago]').forEach(boton => {

        boton.addEventListener('click', () => {

            if (enviando) return;

            camposPago.forEach(campo => {
                campo.value = '0';
            });

            efectivoRecibido.value = '';

            const campo = $(boton.dataset.pago);

            campo.value = formatearMonto(obtenerTotal());

            actualizarPago();
        });
    });

    // Validar mientras se escribe.
    // Formatear al abandonar el campo.

    [...camposPago, efectivoRecibido].forEach(campo => {

        campo.addEventListener('input', actualizarPago);

        campo.addEventListener('blur', () => {

            if (enviando) return;

            formatearEntrada(campo);
            actualizarPago();
        });
    });

    cliente.addEventListener('change', actualizarPago);

    medioDigital.addEventListener('change', actualizarPago);

    // =====================================================
    // REGISTRAR VENTA EN MYSQL
    // =====================================================

    $('registrarVenta').addEventListener('click', async () => {

        if (enviando || !actualizarPago()) return;

        const datos = {

            productos: carrito.map(item => ({

                id_inventario: item.id_inventario,
                cantidad: item.cantidad,
                precio_centavos: item.precio

            })),

            monto_efectivo: leerMonto(efectivo),
            monto_digital: leerMonto(digital),
            monto_credito: leerMonto(credito),

            medio_digital: medioDigital.value || null,
            id_cliente: cliente.value || null,

            canal: $('canal').value

        };

        const boton = $('registrarVenta');
        const estado = $('estadoPago');

        enviando = true;

        // Bloquear controles durante el registro.

        const controles = Array.from(
            document.querySelectorAll(
                '.ventas input, .ventas select, .ventas button'
            )
        ).map(campo => ({
            campo,
            deshabilitado: campo.disabled
        }));

        controles.forEach(({ campo }) => {
            campo.disabled = true;
        });

        boton.innerHTML =
            '<i class="fas fa-spinner fa-spin"></i> Registrando...';

        estado.textContent = 'Registrando la venta...';
        estado.classList.remove('correcto');

        try {

            const { status, data } = await ledgeraFetch('/ventas', {

                method: 'POST',

                body: JSON.stringify(datos)

            });

            // Venta registrada correctamente.

            if (status === 201 && data.ok === true) {

                alert(
                    'Venta #' + data.id_venta +
                    ' registrada correctamente.'
                );

                window.location.reload();

                return;
            }

            // Errores conocidos del servidor.

            if ([400, 401, 403, 409, 419, 422, 429].includes(status)) {

                enviando = false;

                controles.forEach(({ campo, deshabilitado }) => {

                    campo.disabled = deshabilitado;
                });

                boton.innerHTML =
                    '<i class="fas fa-check-circle"></i> Registrar venta';

                actualizarPago();
                calcularSubtotal();

                const errores = Object.values(
                    data.errors || {}
                ).flat();

                estado.classList.remove('correcto');

                estado.textContent =
                    errores[0] ||
                    data.mensaje ||
                    data.message ||
                    'No fue posible registrar la venta.';

                return;
            }

            throw new Error(
                'Resultado de la operación desconocido.'
            );

        } catch (error) {

            // No repetir automáticamente una venta
            // cuyo resultado no conocemos.

            estado.classList.remove('correcto');

            estado.textContent =
                'No se pudo confirmar el resultado. ' +
                'Verifica si la venta quedó registrada antes de repetirla.';

            boton.textContent = 'Verificación necesaria';

            boton.disabled = true;
        }

    });

    // =====================================================
    // INICIALIZACIÓN
    // =====================================================

    opciones(
        producto,
        unicos(catalogo, 'id_producto', 'nombre_producto'),
        'Seleccionar producto'
    );

    opciones(tipo, [], 'Seleccionar tipo');
    opciones(unidad, [], 'Seleccionar unidad');

    tipo.disabled = true;
    unidad.disabled = true;

    calcularSubtotal();
    renderizarCarrito();

});