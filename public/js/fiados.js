
'use strict';
// Mostrar confirmación después de actualizar la cartera.

const notificacion = document.getElementById('notificacionAbono');

if (sessionStorage.getItem('abonoExitoso') === 'true') {

    sessionStorage.removeItem('abonoExitoso');

    notificacion.hidden = false;

    setTimeout(() => {
        notificacion.hidden = true;
    }, 5000);

}

const buscador = document.getElementById('buscarCliente');
const clientes = document.querySelectorAll('.fia-cliente');
const filtros = document.querySelectorAll('.fia-filtro');
const sinResultados = document.getElementById('sinResultados');

let filtroActual = 'todos';

// Normalizar texto para facilitar las búsquedas.
function normalizar(texto) {
    return String(texto ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

// Aplicar búsqueda y filtros de cartera.
function filtrarClientes() {

    const consulta = normalizar(buscador.value);
    let visibles = 0;

    clientes.forEach(cliente => {

        const nombre = normalizar(cliente.dataset.nombre);
        const telefono = normalizar(cliente.dataset.telefono);

        const coincide =
            nombre.includes(consulta) ||
            telefono.includes(consulta);

        const creditos = cliente.querySelectorAll('.fia-credito');

        let creditosVisibles = 0;

        creditos.forEach(credito => {

            const cumpleFiltro =
                filtroActual === 'todos' ||
                credito.dataset.vencido === '1';

            credito.hidden = !cumpleFiltro;

            if (cumpleFiltro) {
                creditosVisibles++;
            }

        });

        const mostrar = coincide && creditosVisibles > 0;

        cliente.hidden = !mostrar;

        if (mostrar) {

            visibles++;

            if (consulta || filtroActual === 'vencidos') {
                cliente.open = true;
            }

        }

    });

    sinResultados.hidden =
        visibles > 0 || clientes.length === 0;
}

// Búsqueda en tiempo real.
buscador.addEventListener('input', filtrarClientes);

// Cambiar filtro seleccionado.
filtros.forEach(boton => {

    boton.addEventListener('click', () => {

        filtroActual = boton.dataset.filtro;

        filtros.forEach(filtro => {
            filtro.classList.remove('activo');
            filtro.setAttribute('aria-pressed', 'false');
        });

        boton.classList.add('activo');
        boton.setAttribute('aria-pressed', 'true');

        filtrarClientes();

    });

});

// =========================================
// REGISTRO DE ABONOS
// =========================================

(() => {

    const modal = document.getElementById('modalAbono');
    const form = document.getElementById('formAbono');
    const monto = document.getElementById('montoAbono');
    const medio = document.getElementById('medioAbono');
    const confirmar = document.getElementById('confirmarAbono');
    const cerrar = document.getElementById('cerrarAbono');
    const pagarCompleto = document.getElementById('pagarCompleto');
    const mensaje = document.getElementById('mensajeAbono');
    const nuevoSaldo = document.getElementById('abonoNuevoSaldo');

    let saldo = 0;
    let destino = '';
    let procesando = false;
    let requiereRecarga = false;

    // Formato monetario colombiano.

    const moneda = centavos =>
        new Intl.NumberFormat('es-CO', {
            style: 'currency',
            currency: 'COP',
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        }).format(centavos / 100);

    // Convertir pesos a centavos enteros.

    function aCentavos(valor) {

        const texto = String(valor).trim().replace(',', '.');

        if (!/^\d+(\.\d{1,2})?$/.test(texto)) {
            return null;
        }

        const [entero, decimal = ''] = texto.split('.');

        const resultado =
            Number(entero) * 100 +
            Number(decimal.padEnd(2, '0'));

        return Number.isSafeInteger(resultado)
            && resultado <= 999999999999
            ? resultado
            : null;
    }
    // Interpretar el importe con formato colombiano.
    function aCentavosMonto(valor) {
        return aCentavos(
            String(valor).replace(/\./g, '')
        );
    }

    // Mostrar pesos con separadores y dos decimales.
    function formatoMonto(centavos) {
        return (centavos / 100).toLocaleString('es-CO', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function mostrarMensaje(texto, tipo) {

        mensaje.textContent = texto;
        mensaje.className = tipo;
        mensaje.hidden = false;
    }

    // Validar y calcular el nuevo saldo.

    function calcularAbono() {

        const recibido = aCentavosMonto(monto.value);

        const valido =
            recibido !== null &&
            recibido > 0 &&
            recibido <= saldo;

        nuevoSaldo.textContent = moneda(
            valido ? saldo - recibido : saldo
        );

        confirmar.disabled =
            !valido || procesando || requiereRecarga;

        if (procesando || requiereRecarga) {
            return;
        }

        mensaje.hidden = true;

        if (recibido !== null && recibido > saldo) {

            mostrarMensaje(
                'El abono no puede superar el saldo pendiente.',
                'error'
            );

        } else if (monto.value.trim() && !valido) {

            mostrarMensaje(
                'Ingresa un monto válido mayor a cero, sin separadores de miles.',
                'error'
            );
        }
    }

    // Abrir modal.

    document.querySelectorAll('.fia-abonar[data-url]')
        .forEach(boton => {

            boton.addEventListener('click', () => {

                saldo = aCentavos(boton.dataset.saldo);

                if (saldo === null || saldo <= 0) {
                    return;
                }

                destino = boton.dataset.url;

                procesando = false;
                requiereRecarga = false;

                form.reset();

                monto.disabled = false;
                medio.disabled = false;
                pagarCompleto.disabled = false;

                confirmar.textContent = 'Confirmar abono';

                document.getElementById('abonoCliente')
                    .textContent = boton.dataset.cliente;

                document.getElementById('abonoSaldo')
                    .textContent = moneda(saldo);
                document.getElementById('montoPagoCompleto')
                    .textContent = moneda(saldo);

                mensaje.hidden = true;

                calcularAbono();

                modal.showModal();
                monto.focus();

            });

        });

    // Formato monetario mientras escribe.
monto.addEventListener('input', () => {

    const texto = monto.value.replace(/\./g, '');

    if (!/^\d{0,10}(,\d{0,2})?$/.test(texto)) {

        monto.value = '';
        calcularAbono();

        mostrarMensaje(
            'Ingresa únicamente números y coma decimal.',
            'error'
        );

        return;
    }

    const [entero, decimal] = texto.split(',');

    monto.value = entero
        ? Number(entero).toLocaleString('es-CO')
        : '';

    if (decimal !== undefined) {
        monto.value += ',' + decimal;
    }

    calcularAbono();

});

    // Completar los decimales al salir del campo.
    monto.addEventListener('blur', () => {

        const centavos = aCentavosMonto(monto.value);

        if (centavos !== null) {
            monto.value = formatoMonto(centavos);
        }

    });

    // Liquidar el fiado seleccionado.

    pagarCompleto.addEventListener('click', () => {

        monto.value = formatoMonto(saldo);

        calcularAbono();

    });

    // Cerrar modal.

    cerrar.addEventListener('click', () => {

        if (!procesando) {
            modal.close();
        }

    });

    modal.addEventListener('cancel', event => {

        if (procesando) {
            event.preventDefault();
        }

    });

    modal.addEventListener('close', () => {

        if (requiereRecarga) {
            window.location.reload();
        }

    });

    // Registrar abono en Laravel.

    form.addEventListener('submit', async event => {

        event.preventDefault();

        const recibido = aCentavosMonto(monto.value);

        if (
            !recibido ||
            recibido > saldo ||
            procesando ||
            requiereRecarga
        ) {
            return;
        }

        procesando = true;

        confirmar.disabled = true;
        cerrar.disabled = true;
        monto.disabled = true;
        medio.disabled = true;
        pagarCompleto.addEventListener('click', () => {
        monto.value = formatoMonto(saldo);
        calcularAbono();
    });

        confirmar.textContent = 'Registrando...';
        mensaje.hidden = true;

        try {

            const respuesta = await fetch(destino, {

                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN':
                        form.querySelector('[name="_token"]').value
                },

                body: JSON.stringify({
                    monto_recibido: recibido,
                    medio_pago: medio.value
                })

            });

            const data = await respuesta.json();

            if (respuesta.status === 422) {

                const errores = Object.values(
                    data.errors ?? {}
                ).flat();

                mostrarMensaje(
                    errores[0] ??
                    data.message ??
                    'Verifica los datos del abono.',
                    'error'
                );

                return;
            }

            if (respuesta.status !== 201 || !data.ok) {
                throw new Error('Operación no confirmada');
            }

            requiereRecarga = true;

            sessionStorage.setItem('abonoExitoso', 'true');

            modal.close();

        } catch (error) {

            requiereRecarga = true;

            mostrarMensaje(
                'No se pudo confirmar el abono. Verifica la cartera y la caja antes de volver a cobrar.',
                'error'
            );

        } finally {

            procesando = false;
            cerrar.disabled = false;

            monto.disabled = requiereRecarga;
            medio.disabled = requiereRecarga;
            pagarCompleto.disabled = requiereRecarga;

            confirmar.textContent = requiereRecarga
                ? 'Cierra para actualizar'
                : 'Confirmar abono';

            confirmar.disabled =
                requiereRecarga ||
                recibido <= 0 ||
                recibido > saldo;
        }

    });

})();