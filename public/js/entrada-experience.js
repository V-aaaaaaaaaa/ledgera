/* LEDGERA — Experience V2
   Navegación visual de entrada de mercancía.
   No modifica cálculos ni operaciones financieras.
*/

(() => {
    'use strict';

    const modal = document.querySelector('.rp-modal');

    if (!modal) return;

    const form = modal.querySelector('#rp-form');

    if (!form) return;

    const sections = Array.from(
        form.querySelectorAll(':scope > .rp-section')
    );

    const footer = form.querySelector('.rp-footer');
    const guardar = form.querySelector('#rp-guardar');
    const totalOriginal = form.querySelector('#rp-total');
    const productos = form.querySelector('#rp-productos');

    // Si cambia la estructura original,
    // mantenemos disponible el formulario clásico.

    if (
        sections.length !== 3 ||
        !footer ||
        !guardar ||
        !totalOriginal ||
        !productos
    ) return;

    const etapas = [
        'Compra',
        'Mercancía',
        'Confirmar'
    ];

    let paso = 0;
    let mostrandoError = false;

    modal.classList.add('rp-guided');

    // Indicador de progreso.

    const progreso = document.createElement('nav');

    progreso.className = 'rp-progress';

    progreso.setAttribute(
        'aria-label',
        'Progreso de la compra'
    );

    etapas.forEach((nombre, indice) => {
        const item = document.createElement('div');

        item.className = 'rp-progress-item';

        const numero = document.createElement('span');
        numero.className = 'rp-progress-number';
        numero.textContent = indice + 1;

        const texto = document.createElement('span');
        texto.textContent = nombre;

        item.append(numero, texto);
        progreso.append(item);
    });

    sections[0].before(progreso);

    // Botones de navegación.

    const anterior = document.createElement('button');

    anterior.type = 'button';
    anterior.className = 'cat-secondary';
    anterior.textContent = 'Atrás';

    const siguiente = document.createElement('button');

    siguiente.type = 'button';
    siguiente.className = 'cat-primary rp-next';

    guardar.before(anterior, siguiente);

    // Total en tiempo real.
    // Reutiliza el cálculo original de LEDGERA.

    const total = document.createElement('div');

    total.className = 'rp-live-total';

    const etiqueta = document.createElement('small');
    etiqueta.textContent = 'Costo total calculado';

    const monto = document.createElement('strong');

    total.append(etiqueta, monto);

    footer.prepend(total);

    const actualizarTotal = () => {
        monto.textContent = totalOriginal.textContent;
    };

    new MutationObserver(actualizarTotal).observe(
        totalOriginal,
        {
            childList: true,
            characterData: true,
            subtree: true
        }
    );

    actualizarTotal();

    // Resumen visual antes de confirmar.

    const resumen = document.createElement('div');

    resumen.className = 'rp-review';

    sections[2].querySelector('h3').after(resumen);

    function construirResumen() {
        resumen.replaceChildren();

        const titulo = document.createElement('h4');

        titulo.textContent = 'Revisa tu compra';

        resumen.append(titulo);

        const proveedor = form.querySelector(
            '#rp-proveedor'
        );

        const documento = form.querySelector(
            '#rp-documento'
        );

        const referencia = document.createElement('p');

        referencia.textContent =
            (proveedor?.selectedOptions[0]?.textContent.trim() || '') +
            ' · ' + (documento?.value || '');

        resumen.append(referencia);

        productos.querySelectorAll('.rp-product-card')
            .forEach(tarjeta => {

                const selector = tarjeta.querySelector(
                    '[data-selector-producto]'
                );

                const nuevo = tarjeta.querySelector(
                    '[data-producto-campo="nombre"]'
                );

                const nombre = nuevo?.value ||
                    selector?.selectedOptions[0]?.textContent.trim() ||
                    'Producto';

                const subtotal = tarjeta.querySelector(
                    '[data-total-producto]'
                );

                const fila = document.createElement('div');

                fila.className = 'rp-review-line';

                const descripcion = document.createElement('span');

                descripcion.textContent = nombre;

                const valor = document.createElement('strong');

                valor.textContent =
                    subtotal?.textContent || '$0';

                fila.append(descripcion, valor);

                resumen.append(fila);
            });
    }

    // Mostrar una etapa sin desactivar campos.
    // Los datos siguen perteneciendo al formulario.

    function mostrar(indice) {

        paso = indice;

        sections.forEach((section, i) => {
            section.hidden = i !== paso;
        });

        Array.from(progreso.children)
            .forEach((item, i) => {

                item.classList.toggle(
                    'is-current', i === paso
                );

                item.classList.toggle(
                    'is-complete', i < paso
                );

                if (i === paso) {
                    item.setAttribute(
                        'aria-current', 'step'
                    );
                } else {
                    item.removeAttribute('aria-current');
                }
            });

        anterior.hidden = paso === 0;

        siguiente.hidden = paso === 2;

        guardar.hidden = paso !== 2;

        siguiente.textContent = paso === 0
            ? 'Continuar a mercancía'
            : 'Revisar compra';

        if (paso === 2) construirResumen();

        modal.scrollTop = 0;
    }

    // Validar solo los campos de la etapa actual.

    function validarEtapa() {

        const controles = sections[paso].querySelectorAll(
            'input, select, textarea'
        );

        for (const control of controles) {

            if (
                control.willValidate &&
                !control.reportValidity()
            ) {
                return false;
            }
        }

        if (
            paso === 1 &&
            !productos.querySelector('.rp-product-card')
        ) {
            alert('Agrega al menos un producto.');
            return false;
        }

        return true;
    }

    function avanzar() {

        if (paso < 2 && validarEtapa()) {
            mostrar(paso + 1);
        }
    }

    siguiente.addEventListener('click', avanzar);

    anterior.addEventListener('click', () => {
        if (paso > 0) mostrar(paso - 1);
    });

    // Evitar envíos prematuros mediante Enter.

    form.addEventListener('keydown', evento => {

        if (
            paso < 2 &&
            evento.key === 'Enter' &&
            evento.target.matches(
                'input:not([type="checkbox"]):not([type="radio"])'
            )
        ) {
            evento.preventDefault();
            avanzar();
        }
    });

    form.addEventListener('submit', evento => {

        if (paso !== 2) {
            evento.preventDefault();
            evento.stopImmediatePropagation();
            avanzar();
        }

    }, true);

    // Si el navegador detecta un campo inválido,
    // mostrar la etapa donde está ubicado.

    form.addEventListener('invalid', evento => {

        if (mostrandoError) return;

        const indice = sections.findIndex(
            section => section.contains(evento.target)
        );

        if (indice !== -1) {

            mostrandoError = true;

            if (indice !== paso) mostrar(indice);

            queueMicrotask(() => {
                mostrandoError = false;
            });
        }

    }, true);

    mostrar(0);

})();