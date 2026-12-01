{{-- =====================================================
     Precio del día (RF-007): se cambia tocando el precio en la tabla de Inventario.
     Se edita ahí mismo (sin ventanas): Enter guarda, Esc cancela.
     ===================================================== --}}
<style>
    .precio-dia {
        display: inline-flex; align-items: center; gap: 8px; min-height: 40px; padding: 4px 10px;
        border: 1px dashed transparent; border-radius: 8px; background: transparent;
        font: 700 15px inherit; font-family: inherit; color: #0F3D2E; cursor: pointer; transition: all .15s;
    }
    .precio-dia i { font-size: 11px; color: #27AE60; opacity: .6; }
    .precio-dia:hover { border-color: #27AE60; background: #E8F5EE; }
    .precio-dia:hover i { opacity: 1; }
    .precio-dia.sin-precio { color: #B45309; border-color: #F3C98B; background: #FFF8EB; }
    .precio-dia.guardado { animation: precioOk 1.2s ease; }
    @keyframes precioOk { 0% { background: #BBF7D0; } 100% { background: transparent; } }

    .precio-edit { display: inline-flex; align-items: center; gap: 4px; }
    .precio-edit span { font-weight: 700; color: #0F3D2E; }
    .precio-edit input {
        width: 120px; min-height: 40px; padding: 0 10px; border: 2px solid #27AE60; border-radius: 8px;
        font: 700 15px inherit; font-family: inherit; text-align: right;
    }
    .precio-edit button { width: 40px; height: 40px; border: 0; border-radius: 8px; cursor: pointer; font-size: 15px; }
    .precio-edit .ok { background: #27AE60; color: #fff; }
    .precio-edit .no { background: #F1F5F9; color: #475569; }
    .precio-error { display: block; margin-top: 4px; color: #B91C1C; font-size: 12px; font-weight: 600; }
    .precio-toast {
        position: fixed; left: 50%; bottom: 28px; transform: translateX(-50%); z-index: 9999;
        padding: 12px 20px; border-radius: 10px; background: #0F3D2E; color: #fff;
        font: 600 15px Inter, Arial, sans-serif; box-shadow: 0 8px 24px rgba(0,0,0,.25);
    }
</style>

<script>
(function () {
    // Mismo formato que el resto de la tabla: $65.000,00
    const pesos = (n) => '$' + Number(n || 0).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let abierto = null;   // solo un precio en edición a la vez

    function toast(texto) {
        const t = document.createElement('div');
        t.className = 'precio-toast';
        t.textContent = texto;
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 2500);
    }

    function cerrar() {
        if (!abierto) return;
        abierto.editor.replaceWith(abierto.boton);
        abierto = null;
    }

    function editar(boton) {
        cerrar();
        const actual = parseInt(boton.dataset.precio, 10) || 0;

        const editor = document.createElement('div');
        editor.innerHTML = `
            <span class="precio-edit">
                <span>$</span>
                <input type="text" inputmode="numeric" maxlength="11" aria-label="Precio de hoy"
                       value="${actual ? actual.toLocaleString('es-CO') : ''}">
                <button type="button" class="ok" title="Guardar"><i class="fas fa-check"></i></button>
                <button type="button" class="no" title="Cancelar"><i class="fas fa-xmark"></i></button>
            </span>
            <small class="precio-error" hidden></small>`;
        boton.replaceWith(editor);
        abierto = { boton, editor };

        const input = editor.querySelector('input');
        const error = editor.querySelector('.precio-error');
        input.focus();
        input.select();

        // Solo números, con puntos de miles mientras escribe
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 9);
            input.value = d ? Number(d).toLocaleString('es-CO') : '';
        });

        async function guardar() {
            const precio = parseInt(input.value.replace(/\D/g, ''), 10) || 0;
            if (precio <= 0) { error.textContent = 'Escribe un precio mayor que cero.'; error.hidden = false; return; }
            if (precio === actual) { cerrar(); return; }

            input.disabled = true;
            let r;
            try {
                r = await api('/inventario/' + boton.dataset.precioId + '/precio', {
                    method: 'PUT', body: JSON.stringify({ precio })
                });
            } catch (e) {
                r = { ok: false, mensaje: e.message === 'sin sesion' ? '' : 'No hay conexión con el servidor.' };
            }
            input.disabled = false;

            if (!r.ok) { error.textContent = r.mensaje; error.hidden = !r.mensaje; input.focus(); return; }

            boton.dataset.precio = r.precio;
            boton.querySelector('.precio-dia__valor').textContent = pesos(r.precio);
            boton.classList.remove('sin-precio');
            cerrar();
            boton.classList.add('guardado');
            setTimeout(() => boton.classList.remove('guardado'), 1300);
            toast(r.mensaje);
        }

        editor.querySelector('.ok').addEventListener('click', guardar);
        editor.querySelector('.no').addEventListener('click', cerrar);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); guardar(); }
            if (e.key === 'Escape') cerrar();
        });
    }

    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-precio-id]');
        if (b) editar(b);
    });
})();
</script>
