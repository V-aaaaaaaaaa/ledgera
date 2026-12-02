// =====================================================
// LEDGERA · Fiado
// Lógica de Jonathan (centavos, el abono no supera el saldo, no se repite un abono incierto)
// con la interfaz del proyecto: una tarjeta por cliente, panel lateral con sus fiados y ventana de abono.
// POST a la URL de cada fiado (fiados.abonos.store) con { monto_recibido (centavos), medio_pago }.
// =====================================================
'use strict';
(() => {
    const $ = id => document.getElementById(id);

    // ---------- Aviso después de abonar (la página se recarga) ----------
    if (sessionStorage.getItem('abonoExitoso') === 'true') {
        sessionStorage.removeItem('abonoExitoso');
        $('notificacionAbono').hidden = false;
        setTimeout(() => { $('notificacionAbono').hidden = true; }, 5000);
    }

    // ---------- Tarjetas de clientes: filtro y búsqueda ----------
    const buscador = $('buscarCliente');
    const tarjetas = Array.from(document.querySelectorAll('.fia__card'));
    const normal = s => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    let filtro = 'todos';

    function filtrar() {
        const q = normal(buscador?.value);
        const qNum = q.replace(/\D/g, '');
        let visibles = 0;
        tarjetas.forEach(t => {
            const coincide = !q || normal(t.dataset.nombre).includes(q) || (qNum && t.dataset.telefono.replace(/\D/g, '').includes(qNum));
            const pasa = { todos: true, vencido: t.dataset.vencido === '1', pronto: t.dataset.pronto === '1', aldia: t.dataset.estado === 'aldia' }[filtro];
            const ok = coincide && pasa;
            t.hidden = !ok;
            if (ok) visibles++;
        });
        if ($('sinResultados')) $('sinResultados').hidden = visibles > 0 || !tarjetas.length;
    }
    function ponerFiltro(nuevo) {
        filtro = nuevo;
        document.querySelectorAll('#atajos [data-filtro]').forEach(b => b.classList.toggle('activo', b.dataset.filtro === nuevo));
        document.querySelectorAll('.kpi[data-filtro]').forEach(b => b.classList.toggle('activo', nuevo !== 'todos' && b.dataset.filtro === nuevo));
        filtrar();
    }
    document.querySelectorAll('[data-filtro]').forEach(b => b.addEventListener('click', () => {
        ponerFiltro(b.dataset.filtro);
        if (b.classList.contains('kpi')) $('listaClientes')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }));
    buscador?.addEventListener('input', filtrar);

    // ---------- Panel lateral con los fiados del cliente ----------
    const panel = $('hojaCliente');
    function abrirHoja(id) {
        panel.querySelectorAll('.fia__hoja').forEach(h => { h.hidden = h.dataset.hoja !== id; });
        panel.showModal();
        panel.scrollTop = 0;
    }
    tarjetas.forEach(t => t.addEventListener('click', e => {
        if (e.target.closest('a')) return;
        abrirHoja(t.dataset.cliente);
    }));
    panel.querySelectorAll('[data-cerrar-hoja]').forEach(b => b.addEventListener('click', () => panel.close()));
    panel.addEventListener('click', e => {   // clic afuera del panel
        const r = panel.getBoundingClientRect();
        if (e.target === panel && (e.clientX < r.left || e.clientX > r.right)) panel.close();
    });

    // ---------- Abonar ----------
    const modal = $('modalAbono');
    const form = $('formAbono');
    const monto = $('montoAbono');
    const medio = $('medioAbono');
    const confirmar = $('confirmarAbono');
    const cerrar = $('cerrarAbono');
    const mensaje = $('mensajeAbono');
    const cajaAbierta = window.cajaAbiertaFiado !== false;
    let saldo = 0;
    let destino = '';
    let procesando = false;
    let requiereRecarga = false;

    const moneda = c => new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(c / 100);
    // "150.000" o "150.000,50" -> centavos enteros
    function aCentavos(valor) {
        const t = String(valor).trim().replace(/\./g, '').replace(',', '.');
        if (!/^\d+(\.\d{1,2})?$/.test(t)) return null;
        const [e, d = ''] = t.split('.');
        const c = Number(e) * 100 + Number(d.padEnd(2, '0'));
        return Number.isSafeInteger(c) && c <= 999999999999 ? c : null;
    }
    const saldoServidor = v => aCentavos(String(v).replace('.', ','));   // "45000.00" del servidor
    function formatoMonto(c) {
        const miles = String(Math.floor(c / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return c % 100 === 0 ? miles : `${miles},${String(c % 100).padStart(2, '0')}`;
    }
    function avisar(texto, tipo = 'error') {
        mensaje.textContent = texto;
        mensaje.className = 'fia__mensaje fia__mensaje--' + tipo;
        mensaje.hidden = !texto;
    }

    function calcular() {
        const recibido = monto.value.trim() === '' ? null : aCentavos(monto.value);
        const valido = recibido !== null && recibido > 0 && recibido <= saldo;
        $('abonoNuevoSaldo').textContent = moneda(valido ? saldo - recibido : saldo);
        $('abonoNuevoSaldo').closest('.fia__queda').classList.toggle('fia__queda--cero', valido && recibido === saldo);
        confirmar.disabled = !valido || procesando || requiereRecarga || !cajaAbierta;
        confirmar.textContent = valido ? `Registrar abono de ${moneda(recibido)}` : 'Registrar abono';
        if (procesando || requiereRecarga) return;
        if (recibido !== null && recibido > saldo) avisar(`El abono no puede ser mayor a lo que debe (${moneda(saldo)}).`);
        else if (monto.value.trim() && recibido === null) avisar('Escribe solo números. Ejemplo: 50.000');
        else avisar('');
    }

    function elegirMedio(valor) {
        medio.value = valor;
        document.querySelectorAll('[data-medio]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.medio === valor)));
    }
    document.querySelectorAll('[data-medio]').forEach(b => b.addEventListener('click', () => { if (!procesando && !requiereRecarga) elegirMedio(b.dataset.medio); }));

    document.querySelectorAll('.fia-abonar[data-url]').forEach(boton => boton.addEventListener('click', () => {
        saldo = saldoServidor(boton.dataset.saldo);
        if (saldo === null || saldo <= 0) return;
        destino = boton.dataset.url;
        procesando = false;
        requiereRecarga = false;
        form.reset();
        elegirMedio('Efectivo');
        [monto, $('pagarCompleto'), $('pagarMitad')].forEach(c => { c.disabled = !cajaAbierta; });
        document.querySelectorAll('[data-medio]').forEach(b => { b.disabled = !cajaAbierta; });
        $('abonoCliente').textContent = boton.dataset.cliente;
        $('abonoSaldo').textContent = moneda(saldo);
        $('montoPagoCompleto').textContent = moneda(saldo);
        $('montoMitad').textContent = moneda(Math.floor(saldo / 2 / 100) * 100);
        avisar('');
        calcular();
        modal.showModal();
        if (cajaAbierta) monto.focus();
    }));

    // Puntos de miles mientras escribe
    monto.addEventListener('input', () => {
        const t = monto.value.replace(/\./g, '').replace(/[^\d,]/g, '');
        const [e, d] = t.split(',');
        monto.value = (e ? Number(e.slice(0, 10)).toLocaleString('es-CO') : '') + (d !== undefined ? ',' + d.slice(0, 2) : '');
        calcular();
    });
    $('pagarCompleto').addEventListener('click', () => { monto.value = formatoMonto(saldo); calcular(); });
    $('pagarMitad').addEventListener('click', () => { monto.value = formatoMonto(Math.floor(saldo / 2 / 100) * 100); calcular(); });

    cerrar.addEventListener('click', () => { if (!procesando) modal.close(); });
    modal.addEventListener('cancel', e => { if (procesando) e.preventDefault(); });
    modal.addEventListener('click', e => { if (e.target === modal && !procesando) modal.close(); });   // clic afuera
    modal.addEventListener('close', () => { if (requiereRecarga) window.location.reload(); });

    form.addEventListener('submit', async e => {
        e.preventDefault();
        const recibido = aCentavos(monto.value);
        if (!recibido || recibido > saldo || procesando || requiereRecarga || !cajaAbierta) return;
        procesando = true;
        [confirmar, cerrar, monto, $('pagarCompleto'), $('pagarMitad')].forEach(c => { c.disabled = true; });
        confirmar.textContent = 'Registrando…';
        avisar('');
        try {
            const r = await fetch(destino, {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({ monto_recibido: recibido, medio_pago: medio.value }),
            });
            const data = await r.json().catch(() => ({}));
            if (r.status === 201 && data.ok) {
                requiereRecarga = true;
                sessionStorage.setItem('abonoExitoso', 'true');
                modal.close();
                return;
            }
            if (r.status === 401 || r.status === 419) { window.location.href = window.LEDGERA.base + '/'; return; }
            // Rechazo conocido (caja cerrada, saldo cambió, datos inválidos): se puede corregir y reintentar
            if ([400, 403, 404, 409, 422, 423, 429].includes(r.status)) {
                const errores = Object.values(data.errors ?? {}).flat();
                avisar(errores[0] ?? data.mensaje ?? data.message ?? 'Revisa los datos del abono.');
                return;
            }
            throw new Error('No confirmado');
        } catch (err) {
            // No se sabe si quedó registrado: no se deja repetir sin revisar
            requiereRecarga = true;
            avisar('No se pudo confirmar el abono. Cierra la ventana y revisa la deuda antes de volver a cobrar.');
        } finally {
            procesando = false;
            cerrar.disabled = false;
            [monto, $('pagarCompleto'), $('pagarMitad')].forEach(c => { c.disabled = requiereRecarga; });
            if (requiereRecarga) { confirmar.textContent = 'Cierra para actualizar'; confirmar.disabled = true; }
            else calcular();
        }
    });

})();
