// Presentación exclusivamente: observa los estados que ya controla ventas.js.
(() => {
    'use strict';
    const inicio = document.getElementById('experienciaVenta');
    const vacio = document.getElementById('carritoVacio');
    const pago = document.getElementById('panelPago');
    const titulo = document.getElementById('venFlujoTitulo');
    const texto = document.getElementById('venFlujoTexto');
    if (!inicio || !vacio || !pago || !titulo || !texto) return;

    const pasos = inicio.querySelectorAll('[data-etapa-paso]');
    const mensajes = {
        1: ['Construye tu venta', 'Agrega el primer producto para comenzar.'],
        2: ['Todo listo para revisar', 'Comprueba los productos o agrega más antes de cobrar.'],
        3: ['Completa el pago', 'Distribuye el importe y registra la venta.']
    };

    function actualizar() {
        const etapa = !pago.hidden ? 3 : vacio.hidden ? 2 : 1;
        inicio.dataset.etapa = String(etapa);
        pasos.forEach(paso => {
            const numero = Number(paso.dataset.etapaPaso);
            paso.classList.toggle('completado', numero < etapa);
            if (numero === etapa) paso.setAttribute('aria-current', 'step');
            else paso.removeAttribute('aria-current');
        });
        if (titulo.textContent !== mensajes[etapa][0]) titulo.textContent = mensajes[etapa][0];
        if (texto.textContent !== mensajes[etapa][1]) texto.textContent = mensajes[etapa][1];
    }

    const observador = new MutationObserver(actualizar);
    const opciones = { attributes: true, attributeFilter: ['hidden'] };
    observador.observe(vacio, opciones);
    observador.observe(pago, opciones);
    actualizar();
})();
