// =====================================================
// LEDGERA · Dueño · Proveedores
// Habla con ProveedorController (rutas /proveedores...).
// =====================================================
const RUTA = '/proveedores';

let proveedores = [];
let puedeDesactivar = false;   // solo el Dueño (el Vendedor encargado no)

const $ = (id) => document.getElementById(id);
const tbody = $('tablaProveedores');
const modal = $('modalProveedor');
const form = $('formProveedor');

// ==================== UTILIDADES ====================
// Escapa el texto antes de pintarlo (evita que un nombre con <script> se ejecute)
function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) =>
        ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function mensaje(id, texto) {
    const el = $(id);
    if (!el || !texto) return;
    el.textContent = texto;
    el.style.display = 'block';
    setTimeout(() => { el.style.display = 'none'; }, 4000);
}

const abrir = () => modal.classList.add('open');
const cerrar = () => modal.classList.remove('open');
const cerrarMenus = () =>
    document.querySelectorAll('.dropdown-menu.open').forEach((m) => m.classList.remove('open'));

// Llama al servidor. Si no hay conexión devuelve un mensaje claro en vez de fallar.
async function llamar(ruta, metodo = 'GET', cuerpo) {
    try {
        return await api(RUTA + ruta, {
            method: metodo,
            body: cuerpo ? JSON.stringify(cuerpo) : undefined
        });
    } catch (e) {
        if (e.message === 'sin sesion') return { ok: false, mensaje: '' };
        return { ok: false, mensaje: 'No hay conexión con el servidor. Revisa tu internet.' };
    }
}

// ==================== TABLA ====================
function pintarTabla() {
    tbody.innerHTML = '';
    $('emptyState').style.display = proveedores.length ? 'none' : 'block';

    proveedores.forEach((p) => {
        const activo = p.estado === 'Activo';
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                ${esc(p.nombre)}
                <span class="badge ${activo ? 'active' : 'inactive'}">${activo ? 'Activo' : 'Inactivo'}</span>
            </td>
            <td>${p.telefono ? `<a class="tel-link" href="tel:${esc(p.telefono)}">${esc(p.telefono)}</a>` : '—'}</td>
            <td>${esc(p.contacto || '—')}</td>
            <td>${p.debe > 0
                ? `<span class="debe">${pesos(p.debe)}<small>${p.facturas_pendientes} ${p.facturas_pendientes === 1 ? 'factura' : 'facturas'}</small></span>`
                : '<span class="al-dia">Al día</span>'}</td>
            <td class="col-actions">
                <button class="btn-cuenta" data-cuenta="${p.id}" title="Ver facturas y pagos">
                    <i class="fas fa-file-invoice-dollar"></i><span>Cuenta</span>
                </button>
                <div class="menu-container">
                    <button class="btn-dots" data-id="${p.id}" title="Opciones">
                        <i class="fas fa-ellipsis-vertical"></i>
                    </button>
                    <div class="dropdown-menu" data-menu-id="${p.id}">
                        <button class="dropdown-item" data-action="editar" data-id="${p.id}">
                            <i class="fas fa-pen"></i> Editar
                        </button>
                        ${puedeDesactivar ? `
                        <button class="dropdown-item ${activo ? 'danger' : ''}" data-action="estado" data-id="${p.id}">
                            <i class="fas fa-${activo ? 'ban' : 'check'}"></i> ${activo ? 'Desactivar' : 'Activar'}
                        </button>` : ''}
                    </div>
                </div>
            </td>`;
        tbody.appendChild(tr);
    });
}

async function cargar() {
    const data = await llamar('/datos');
    if (!data.ok) { if (data.mensaje) alert(data.mensaje); return; }
    proveedores = data.proveedores;
    puedeDesactivar = !!data.puede_desactivar;
    pintarTabla();
}

// ==================== CREAR / EDITAR (misma ventana) ====================
function abrirFormulario(p = null) {
    form.reset();
    $('provId').value = p ? p.id : '';
    $('modalTitulo').textContent = p ? 'Editar proveedor' : 'Nuevo proveedor';
    $('provNombre').value = p ? p.nombre : '';
    $('provTelefono').value = p?.telefono || '';
    $('provContacto').value = p?.contacto || '';

    // Si ya autorizó antes, no se vuelve a pedir
    $('filaConsentimiento').style.display = p && p.consentimiento ? 'none' : '';
    abrir();
    $('provNombre').focus();
}

form.addEventListener('submit', async (e) => {
    e.preventDefault();

    const id = $('provId').value;
    const pideConsentimiento = $('filaConsentimiento').style.display !== 'none';

    // Revisión rápida antes de ir al servidor (el servidor vuelve a validar todo)
    if (!$('provNombre').value.trim()) return mensaje('provError', 'Escribe el nombre del proveedor.');
    if (pideConsentimiento && !$('provConsentimiento').checked) {
        return mensaje('provError', 'Confirma que el proveedor autorizó el tratamiento de sus datos.');
    }

    $('btnGuardar').disabled = true;   // evita doble registro por doble toque

    const data = await llamar(id ? '/' + id : '', id ? 'PUT' : 'POST', {
        nombre: $('provNombre').value.trim(),
        telefono: $('provTelefono').value.trim() || null,
        contacto: $('provContacto').value.trim() || null,
        consentimiento: $('provConsentimiento').checked
    });

    $('btnGuardar').disabled = false;
    if (!data.ok) return mensaje('provError', data.mensaje);

    mensaje('provExito', data.mensaje);
    await cargar();
    setTimeout(cerrar, 600);
});

// ==================== CUENTA: FACTURAS Y PAGOS ====================
const pesos = (n) => '$' + Number(n || 0).toLocaleString('es-CO', { maximumFractionDigits: 0 });
let cuenta = null;
let filtroCuenta = 'todas';

async function abrirCuenta(p) {
    $('ctaNombre').textContent = p.nombre;
    $('ctaSub').textContent = [p.contacto, p.telefono].filter(Boolean).join(' · ');
    $('ctaResumen').innerHTML = '';
    $('ctaFacturas').innerHTML = '<p class="cta__vacio">Cargando…</p>';
    $('ctaNota').hidden = true;
    filtroCuenta = 'todas';
    marcarFiltro();
    $('modalCuenta').classList.add('open');

    const data = await llamar('/' + p.id + '/cuenta');
    if (!data.ok) { $('ctaFacturas').innerHTML = `<p class="cta__vacio">${esc(data.mensaje || 'No se pudo cargar la cuenta.')}</p>`; return; }
    cuenta = data;

    const r = data.resumen;
    $('ctaResumen').innerHTML = `
        <div class="cta__dato"><span>Le has comprado</span><b>${pesos(r.comprado)}</b></div>
        <div class="cta__dato"><span>Le has pagado</span><b>${pesos(r.pagado)}</b></div>
        <div class="cta__dato ${r.debe > 0 ? 'cta__dato--debe' : 'cta__dato--ok'}">
            <span>${r.debe > 0 ? `Le debes (${r.por_pagar} ${r.por_pagar === 1 ? 'factura' : 'facturas'})` : 'Estás al día'}</span>
            <b>${pesos(r.debe)}</b></div>`;
    $('ctaPagar').hidden = r.debe <= 0;
    $('ctaNota').hidden = !r.recortado;
    $('ctaNota').textContent = 'Se muestran las 200 facturas más recientes. Las anteriores están en Exportaciones.';
    pintarCuenta();
}

function marcarFiltro() {
    document.querySelectorAll('[data-filtro-cta]').forEach((b) =>
        b.classList.toggle('activo', b.dataset.filtroCta === filtroCuenta));
}

function pintarCuenta() {
    const lista = cuenta.facturas.filter((f) =>
        filtroCuenta === 'todas' || (filtroCuenta === 'pagadas' ? f.saldo <= 0 : f.saldo > 0));

    if (!lista.length) {
        $('ctaFacturas').innerHTML = `<p class="cta__vacio">${cuenta.facturas.length
            ? 'No hay facturas en este filtro.' : 'Todavía no hay facturas de este proveedor.'}</p>`;
        return;
    }

    $('ctaFacturas').innerHTML = lista.map((f) => {
        const pct = f.valor > 0 ? Math.min(100, Math.round(f.pagado / f.valor * 100)) : 0;
        const estado = { Pendiente: 'Sin pagar', Parcial: 'Abonada', Pagado: 'Pagada' }[f.estado] || f.estado;
        return `
        <article class="fac fac--${f.estado}">
            <button type="button" class="fac__cab" data-factura="${f.id}" aria-expanded="false">
                <span><strong>Factura ${esc(f.documento)}</strong><span class="fac__chip fac__chip--${f.estado}">${estado}</span>
                    <small>${esc(f.fecha)} · la registró ${esc(f.registro)}</small></span>
                <span class="fac__monto">${pesos(f.valor)}
                    <small>${f.saldo > 0 ? 'Debes ' + pesos(f.saldo) : 'Pagada completa'}</small></span>
                <span class="fac__barra" title="Pagado ${pct}%"><i style="width:${pct}%"></i></span>
            </button>
            <div class="fac__det" id="facDet${f.id}" hidden>
                <h4><i class="fas fa-box"></i> Lo que llegó</h4>
                ${f.productos.length ? `<ul class="fac__lista">${f.productos.map((d) => `
                    <li><span>${esc(d.nombre)}<small>${d.cantidad} × ${pesos(d.costo)}</small></span><b>${pesos(d.subtotal)}</b></li>`).join('')}</ul>`
                    : '<p class="fac__vacio">Sin detalle de productos.</p>'}
                <h4><i class="fas fa-money-bill-wave"></i> Pagos</h4>
                ${f.pagos.length ? `<ul class="fac__lista">${f.pagos.map((g) => `
                    <li><span>${esc(g.fecha)} · ${esc(g.medio)}<small>Pagó ${esc(g.quien)} · recibo N.º ${g.recibo}${g.nota ? ' · ' + esc(g.nota) : ''}</small></span><b>${pesos(g.monto)}</b></li>`).join('')}</ul>`
                    : '<p class="fac__vacio">Todavía no se ha hecho ningún pago a esta factura.</p>'}
            </div>
        </article>`;
    }).join('');
}

// ==================== ACTIVAR / DESACTIVAR ====================
async function cambiarEstado(p) {
    const activar = p.estado !== 'Activo';
    if (!activar && !confirm(`¿Desactivar a ${p.nombre}? No aparecerá al registrar facturas, pero su historial se conserva.`)) return;

    const data = await llamar('/' + p.id + '/estado', 'POST', { activo: activar });
    if (!data.ok) return alert(data.mensaje);
    await cargar();
}

// ==================== EVENTOS ====================
document.addEventListener('click', (e) => {
    const puntos = e.target.closest('.btn-dots');
    if (puntos) {
        e.stopPropagation();
        const menu = document.querySelector(`.dropdown-menu[data-menu-id="${puntos.dataset.id}"]`);
        const estaba = menu.classList.contains('open');
        cerrarMenus();
        if (!estaba) menu.classList.add('open');
        return;
    }
    if (!e.target.closest('.menu-container')) cerrarMenus();

    const accion = e.target.closest('[data-action]');
    if (accion) {
        const p = proveedores.find((x) => x.id === parseInt(accion.dataset.id, 10));
        cerrarMenus();
        if (p && accion.dataset.action === 'editar') abrirFormulario(p);
        if (p && accion.dataset.action === 'estado') cambiarEstado(p);
    }

    const btnCuenta = e.target.closest('[data-cuenta]');
    if (btnCuenta) {
        const p = proveedores.find((x) => x.id === parseInt(btnCuenta.dataset.cuenta, 10));
        if (p) abrirCuenta(p);
        return;
    }

    const filtro = e.target.closest('[data-filtro-cta]');
    if (filtro && cuenta) { filtroCuenta = filtro.dataset.filtroCta; marcarFiltro(); pintarCuenta(); return; }

    const cab = e.target.closest('[data-factura]');
    if (cab) {
        const det = $('facDet' + cab.dataset.factura);
        det.hidden = !det.hidden;
        cab.setAttribute('aria-expanded', String(!det.hidden));
        return;
    }

    const modalCuenta = $('modalCuenta');
    if ((e.target.closest('[data-close="modalCuenta"]')) || e.target === modalCuenta) { modalCuenta.classList.remove('open'); return; }

    if (e.target.closest('[data-close]') || e.target === modal) cerrar();
});

$('btnCreate').addEventListener('click', () => abrirFormulario());

$('btnBack').addEventListener('click', () => {
    window.location.href = window.LEDGERA.base + '/dashboard';
});

if (window.LEDGERA.usuario) $('headerUserName').textContent = window.LEDGERA.usuario.nombre;

cargar();
