// LEDGERA — presentación de Ventas. La lógica comercial sigue en ventas.js.
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const $ = id => document.getElementById(id);
    const root = $('experienciaVenta');
    if (!root) return;

    const producto = $('producto');
    const tipo = $('tipo');
    const unidad = $('unidad');
    const buscar = $('venBuscarProducto');
    const detalle = $('venDetalleProducto');
    const vacio = $('carritoVacio');
    const pago = $('panelPago');
    const titulo = $('venFlujoTitulo');
    const texto = $('venFlujoTexto');
    const pasos = root.querySelectorAll('[data-etapa-paso]');
    const grupos = [
        { select: producto, cards: $('venCardsProducto'), wrap: $('venSelectorProducto') },
        { select: tipo, cards: $('venCardsTipo'), wrap: $('venSelectorTipo') },
        { select: unidad, cards: $('venCardsUnidad'), wrap: $('venSelectorUnidad') }
    ];
    if (![buscar, detalle, vacio, pago, titulo, texto, $('venProductos'), $('venSinProductos'), ...grupos.flatMap(g => [g.select,g.cards,g.wrap])].every(Boolean)) return;

    const normalizar = s => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const opciones = select => Array.from(select.options).filter(o => o.value !== '');
    const elegir = (select, valor) => {
        if (select.disabled || select.value === valor) return;
        select.value = valor;
        // Reutiliza los eventos producto -> tipo -> unidad de ventas.js.
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    function elegirTarjeta(g, valor, teclado) {
        if (g.select.disabled) return;
        elegir(g.select, valor);
        // Si solo existe una opción, evita un clic; sigue visible y editable.
        if (g.select === producto && !tipo.disabled && !tipo.value && opciones(tipo).length === 1) {
            elegir(tipo, opciones(tipo)[0].value);
        }
        if (g.select !== unidad && !unidad.disabled && !unidad.value && opciones(unidad).length === 1) {
            elegir(unidad, opciones(unidad)[0].value);
        }
        actualizar();
        if (teclado) {
            const siguiente = !tipo.value ? $('venCardsTipo').querySelector('button') : !unidad.value ? $('venCardsUnidad').querySelector('button') : $('cantidad');
            siguiente?.focus();
        }
    }

    function pintar(g) {
        const filtro = g.select === producto ? normalizar(buscar.value) : '';
        const lista = opciones(g.select).filter(o => !filtro || normalizar(o.textContent).includes(filtro) || o.value === g.select.value);
        const firma = JSON.stringify(lista.map(o => [o.value,o.textContent,o.disabled]));
        if (g.firma !== firma) {
            const botones = lista.map(o => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'ven-choice';
                b.dataset.valor = o.value;
                b.textContent = o.textContent;
                b.disabled = o.disabled;
                b.addEventListener('click', event => elegirTarjeta(g, o.value, event.detail === 0));
                return b;
            });
            g.cards.replaceChildren(...botones);
            g.firma = firma;
        }
        g.cards.querySelectorAll('button').forEach(b => {
            const elegido = b.dataset.valor === g.select.value;
            b.setAttribute('aria-pressed', String(elegido));
            b.disabled = g.select.disabled || !!Array.from(g.select.options).find(o => o.value === b.dataset.valor)?.disabled;
        });
        if (g.select === producto) $('venSinProductos').hidden = lista.length > 0;
    }

    function progreso() {
        const etapa = !pago.hidden ? 3 : producto.value || !vacio.hidden ? 1 : 2;
        root.dataset.etapa = String(etapa);
        pasos.forEach(paso => {
            const numero = Number(paso.dataset.etapaPaso);
            paso.classList.toggle('completado', numero < etapa);
            if (numero === etapa) paso.setAttribute('aria-current', 'step');
            else paso.removeAttribute('aria-current');
        });
        const mensajes = etapa === 3 ? ['Completa el pago', 'Elige cómo paga el cliente.'] : etapa === 2 ? ['Tu venta está lista para revisar', 'Puedes agregar más productos o continuar al pago.'] : ['Elige un producto', 'Selecciona el tipo y la unidad que necesitas.'];
        if (titulo.textContent !== mensajes[0]) titulo.textContent = mensajes[0];
        if (texto.textContent !== mensajes[1]) texto.textContent = mensajes[1];
    }

    let productoAnterior = producto.value;
    function actualizar() {
        if (productoAnterior && !producto.value) buscar.value = '';
        productoAnterior = producto.value;
        grupos.forEach(pintar);
        grupos[1].wrap.hidden = !producto.value;
        grupos[2].wrap.hidden = !tipo.value;
        detalle.hidden = !unidad.value;
        progreso();
    }

    // El buscador no registra ventas ni dispara el submit del formulario.
    buscar.addEventListener('input', actualizar);
    buscar.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    const observer = new MutationObserver(actualizar);
    grupos.forEach(g => {
        observer.observe(g.select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
        g.select.addEventListener('change', actualizar);
        g.select.tabIndex = -1;
        g.select.addEventListener('focus', () => {
            if (g.select === producto) buscar.focus({ preventScroll: true });
            else g.cards.querySelector('button:not(:disabled)')?.focus({ preventScroll: true });
        });
    });
    [vacio,pago].forEach(el => observer.observe(el, { attributes: true, attributeFilter: ['hidden'] }));
    $('venProductos').hidden = false;
    $('venCardsTipo').hidden = false;
    $('venCardsUnidad').hidden = false;
    root.classList.add('ven-enhanced');
    actualizar();
});
