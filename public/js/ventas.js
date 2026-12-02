// =====================================================
// LEDGERA · Ventas
// Lógica de Jonathan (centavos, validaciones, pagos mixtos, cambio, resultado incierto)
// con la interfaz del proyecto: productos con dibujo, cantidad con + y −, la cuenta como
// recibo y un cobro por forma de pago.
// Habla con VentaController: POST /ventas (mismo contrato de siempre).
// =====================================================
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const $ = id => document.getElementById(id);
    const raiz = $('ventas');
    if (!raiz || !window.catalogoVentas) return;

    const catalogo = window.catalogoVentas;
    const clientes = window.clientesVentas || [];
    const MAX_CENTAVOS = 999999999999;
    const MAX_LINEAS = 150;
    const carrito = [];
    const sel = { producto: null, tipo: null, item: null };    // lo que se está eligiendo
    const pago = { forma: null, medio: '', cliente: '', canal: 'Mostrador' };
    let enviando = false;

    // ---------- Dinero: todo en centavos enteros ----------
    const moneda = c => new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(c / 100);
    const aCentavos = v => Math.round(Number(v) * 100);
    function leerMonto(campo) {
        const valor = campo.value.trim();
        if (valor === '') return 0;
        if (!/^(?:\d{1,10}|\d{1,3}(?:\.\d{3}){1,3})(?:,\d{1,2})?$/.test(valor)) return null;
        const [entero, decimal = ''] = valor.replace(/\./g, '').split(',');
        const c = Number(entero) * 100 + Number(decimal.padEnd(2, '0'));
        return Number.isSafeInteger(c) && c >= 0 && c <= MAX_CENTAVOS ? c : null;
    }
    function formatearMonto(c) {
        const miles = String(Math.floor(c / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return c % 100 === 0 ? miles : `${miles},${String(c % 100).padStart(2, '0')}`;
    }
    function formatearEntrada(campo) {
        const m = leerMonto(campo);
        if (m !== null && campo.value !== '') campo.value = formatearMonto(m);
    }
    const total = () => carrito.reduce((s, i) => s + i.subtotal, 0);
    const texto = s => String(s ?? '');

    // ---------- Dibujo de cada producto (ayuda a reconocerlo sin leer) ----------
    const DIBUJOS = [
        ['papa', '🥔'], ['tomate', '🍅'], ['cebolla', '🧅'], ['aguacate', '🥑'], ['platano', '🍌'], ['banano', '🍌'],
        ['mango', '🥭'], ['zanahoria', '🥕'], ['limon', '🍋'], ['naranja', '🍊'], ['mandarina', '🍊'], ['pepino', '🥒'],
        ['ajo', '🧄'], ['maiz', '🌽'], ['mazorca', '🌽'], ['pimenton', '🫑'], ['aji', '🌶️'], ['lechuga', '🥬'],
        ['repollo', '🥬'], ['brocoli', '🥦'], ['fresa', '🍓'], ['uva', '🍇'], ['pina', '🍍'], ['manzana', '🍎'],
        ['pera', '🍐'], ['sandia', '🍉'], ['melon', '🍈'], ['coco', '🥥'], ['kiwi', '🥝'], ['cereza', '🍒'],
        ['durazno', '🍑'], ['berenjena', '🍆'], ['champinon', '🍄'], ['huevo', '🥚'], ['yuca', '🍠'], ['arracacha', '🍠'],
    ];
    const normal = s => texto(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const dibujo = nombre => (DIBUJOS.find(([p]) => normal(nombre).includes(p)) || [, '🧺'])[1];

    // ---------- Catálogo agrupado: producto → tipo → presentación ----------
    const productos = [];
    catalogo.forEach(it => {
        let p = productos.find(x => x.id === String(it.id_producto));
        if (!p) productos.push(p = { id: String(it.id_producto), nombre: it.nombre_producto, tipos: [] });
        let t = p.tipos.find(x => x.id === String(it.id_tipo));
        if (!t) p.tipos.push(t = { id: String(it.id_tipo), nombre: it.nombre_tipo, items: [] });
        t.items.push(it);
    });
    const enCuenta = id => carrito.filter(i => String(i.id_inventario) === String(id)).reduce((s, i) => s + i.cantidad, 0);
    const disponible = it => Number(it.stock_actual) - enCuenta(it.id_inventario);

    // ---------- Paso 1: producto ----------
    function pintarProductos() {
        const filtro = normal($('buscar').value);
        const lista = productos.filter(p => !filtro || normal(p.nombre).includes(filtro));
        $('productos').replaceChildren(...lista.map(p => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'vta__producto';
            b.setAttribute('aria-pressed', String(sel.producto === p));
            const stock = p.tipos.flatMap(t => t.items).reduce((s, it) => s + Math.max(0, disponible(it)), 0);
            b.innerHTML = `<span class="vta__dibujo" aria-hidden="true">${dibujo(p.nombre)}</span>
                <span class="vta__nombre"></span>${stock === 0 ? '<small class="vta__agotado">Agotado</small>' : ''}`;
            b.querySelector('.vta__nombre').textContent = p.nombre;
            b.addEventListener('click', () => elegirProducto(p));
            return b;
        }));
        $('sinProductos').hidden = productos.length > 0;
    }
    function elegirProducto(p) {
        if (enviando) return;
        sel.producto = p; sel.tipo = null; sel.item = null;
        pintarProductos();
        $('nombreProducto').textContent = p.nombre.toLowerCase();
        if (p.tipos.length === 1) elegirTipo(p.tipos[0], true);
        else { pintarTipos(); mostrar('pasoTipo'); }
    }

    // ---------- Paso 2: tipo ----------
    function pintarTipos() {
        const p = sel.producto;
        $('tipos').replaceChildren(...p.tipos.map(t => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = t.nombre;
            b.setAttribute('aria-pressed', String(sel.tipo === t));
            b.addEventListener('click', () => elegirTipo(t));
            return b;
        }));
    }
    function elegirTipo(t, automatico = false) {
        sel.tipo = t; sel.item = null;
        pintarTipos();
        mostrar('pasoTipo', !automatico || sel.producto.tipos.length > 1);
        if (t.items.length === 1) elegirItem(t.items[0]);
        else { pintarUnidades(); mostrar('pasoUnidad'); }
    }

    // ---------- Paso 3: presentación ----------
    function pintarUnidades() {
        $('unidades').replaceChildren(...sel.tipo.items.map(it => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'vta__presentacion';
            b.setAttribute('aria-pressed', String(sel.item === it));
            const quedan = disponible(it);
            const precio = aCentavos(it.precio_venta_diario);
            b.innerHTML = `<strong></strong><span>${precio > 0 ? moneda(precio) : 'Sin precio'}</span>
                <small class="${quedan <= 0 ? 'vta--mal' : quedan <= Number(it.stock_minimo) ? 'vta--ojo' : ''}">${quedan <= 0 ? 'Sin existencias' : 'Quedan ' + quedan}</small>`;
            b.querySelector('strong').textContent = it.unidad_comercial;
            b.addEventListener('click', () => elegirItem(it));
            return b;
        }));
    }
    function elegirItem(it) {
        sel.item = it;
        if (sel.tipo.items.length > 1) { pintarUnidades(); mostrar('pasoUnidad'); }
        else mostrar('pasoUnidad', false);
        const sugerido = aCentavos(it.precio_venta_diario);
        $('precio').value = sugerido > 0 ? formatearMonto(sugerido) : '';
        $('precioSugerido').textContent = sugerido > 0 ? 'Precio de hoy: ' + moneda(sugerido) : 'Sin precio de hoy. Escribe el precio de venta.';
        $('cantidad').value = 1;
        const unidad = it.unidad_comercial.toLowerCase();
        $('etqCantidad').textContent = `¿Cuántos (${unidad})?`;
        $('etqPrecio').textContent = `Precio por ${unidad}`;
        mostrar('pasoCantidad');
        calcularSubtotal();
        $('pasoCantidad').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function mostrar(id, visible = true) { $(id).hidden = !visible; }

    // ---------- Cantidad, precio y existencias (las advertencias no bloquean) ----------
    function calcularSubtotal() {
        const it = sel.item;
        const precio = leerMonto($('precio'));
        const unidades = Number($('cantidad').value);
        const precioOk = precio !== null && precio > 0;
        const cantidadOk = Number.isInteger(unidades) && unidades > 0 && unidades <= 1000000;
        const subtotal = unidades * (precio ?? 0);
        const ok = it && precioOk && cantidadOk && Number.isSafeInteger(subtotal) && subtotal <= MAX_CENTAVOS;
        $('precio').setAttribute('aria-invalid', String($('precio').value !== '' && !precioOk));
        $('subtotal').textContent = ok ? moneda(subtotal) : '';
        $('agregar').disabled = enviando || !ok;
        $('menos').disabled = !cantidadOk || unidades <= 1;
        const stock = $('stock');
        stock.className = 'vta__stock';
        if (!it) { stock.textContent = ''; return; }
        const quedan = disponible(it);
        let msg = `Hay ${quedan} ${it.unidad_comercial.toLowerCase()} disponibles.`;
        if (quedan <= 0) { stock.classList.add('vta--mal'); msg = quedan < 0 ? 'El inventario está en negativo.' : 'No hay existencias registradas.'; }
        else if (cantidadOk && unidades > quedan) { stock.classList.add('vta--mal'); msg = `Estás vendiendo más de lo que hay (${quedan}). Revisa el inventario.`; }
        else if (quedan <= Number(it.stock_minimo)) { stock.classList.add('vta--ojo'); msg += ' Ya queda poco.'; }
        stock.textContent = msg;
    }
    $('menos').addEventListener('click', () => { const n = Number($('cantidad').value) || 1; $('cantidad').value = Math.max(1, n - 1); calcularSubtotal(); });
    $('mas').addEventListener('click', () => { const n = Number($('cantidad').value) || 0; $('cantidad').value = Math.min(1000000, n + 1); calcularSubtotal(); });
    $('cantidad').addEventListener('input', () => { $('cantidad').value = $('cantidad').value.replace(/\D/g, '').slice(0, 7); calcularSubtotal(); });
    $('precio').addEventListener('input', calcularSubtotal);
    $('precio').addEventListener('blur', () => { formatearEntrada($('precio')); calcularSubtotal(); });

    // ---------- Agregar a la cuenta ----------
    function mostrarError(m = '') { $('mensajeVenta').textContent = m; $('mensajeVenta').hidden = !m; }
    $('agregar').addEventListener('click', () => {
        mostrarError();
        const it = sel.item;
        if (enviando || !it) return;
        const unidades = Number($('cantidad').value);
        const precio = leerMonto($('precio'));
        if (!Number.isInteger(unidades) || unidades <= 0 || unidades > 1000000 || !Number.isSafeInteger(precio) || precio <= 0) {
            return mostrarError('Revisa la cantidad y el precio.');
        }
        if (carrito.length >= MAX_LINEAS) return mostrarError('Llegaste al máximo de productos en una venta.');
        const subtotal = unidades * precio;
        if (!Number.isSafeInteger(subtotal) || total() + subtotal > MAX_CENTAVOS) return mostrarError('La venta supera el valor máximo permitido.');
        carrito.push({
            id_inventario: it.id_inventario, producto: it.nombre_producto, tipo: it.nombre_tipo,
            unidad: it.unidad_comercial, cantidad: unidades, precio, subtotal, nueva: true,
        });
        sel.producto = sel.tipo = sel.item = null;
        ['pasoTipo', 'pasoUnidad', 'pasoCantidad'].forEach(id => mostrar(id, false));
        $('buscar').value = '';
        pintarProductos();
        pintarCuenta();
        $('cuenta').classList.add('vta__cuenta--latido');
        setTimeout(() => $('cuenta').classList.remove('vta__cuenta--latido'), 500);
    });

    // ---------- La cuenta (recibo) ----------
    function pintarCuenta() {
        $('carrito').replaceChildren(...carrito.map((item, i) => {
            const li = document.createElement('li');
            if (item.nueva) { li.className = 'vta__linea--nueva'; item.nueva = false; }
            li.innerHTML = `<span class="vta__linea-dibujo" aria-hidden="true">${dibujo(item.producto)}</span>
                <span class="vta__linea-texto"><strong></strong><small></small></span>
                <span class="vta__linea-valor"></span>
                <button type="button" class="vta__quitar" aria-label="Quitar ${texto(item.producto)}">✕</button>`;
            li.querySelector('strong').textContent = `${item.producto} ${item.tipo}`;
            li.querySelector('small').textContent = `${item.cantidad} ${item.unidad.toLowerCase()} × ${moneda(item.precio)}`;
            li.querySelector('.vta__linea-valor').textContent = moneda(item.subtotal);
            li.querySelector('button').addEventListener('click', () => {
                if (enviando) return;
                carrito.splice(i, 1);
                pintarCuenta(); pintarProductos();
                if (!carrito.length) volverAElegir();
                if (sel.item) calcularSubtotal();
            });
            return li;
        }));
        const n = carrito.length;
        const t = total();
        $('carritoVacio').hidden = n > 0;
        $('contador').textContent = n ? `${n} ${n === 1 ? 'producto' : 'productos'}` : 'Sin productos';
        $('contadorBarra').textContent = n ? `${n} ${n === 1 ? 'producto' : 'productos'}` : 'Cuenta vacía';
        $('totalVenta').textContent = moneda(t);
        $('totalBarra').textContent = moneda(t);
        $('continuarPago').disabled = n === 0;
        $('continuarPago').textContent = n ? `Cobrar ${moneda(t)}` : 'Cobrar';
        raiz.classList.toggle('vta--con-cuenta', n > 0);
        if (!$('panelPago').hidden) prepararCobro();
    }
    $('abrirCuenta').addEventListener('click', () => {
        const abierta = $('cuenta').classList.toggle('vta__cuenta--abierta');
        $('abrirCuenta').setAttribute('aria-expanded', String(abierta));
    });

    // ---------- Cobrar ----------
    function irACobrar() {
        if (enviando || !carrito.length) return;
        raiz.dataset.etapa = 'cobrar';
        $('panelElegir').hidden = true;
        $('panelPago').hidden = false;
        $('cuenta').classList.remove('vta__cuenta--abierta');
        prepararCobro();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function volverAElegir() {
        if (enviando) return;
        raiz.dataset.etapa = 'elegir';
        $('panelPago').hidden = true;
        $('panelElegir').hidden = false;
    }
    $('continuarPago').addEventListener('click', irACobrar);
    $('seguirAgregando').addEventListener('click', volverAElegir);

    const campos = { efectivo: $('efectivo'), digital: $('digital'), credito: $('credito') };
    function prepararCobro() {
        $('totalDividir').textContent = moneda(total());
        $('totalRegistrar').textContent = moneda(total());
        pintarBilletes();
        actualizarPago();
    }
    function elegirForma(forma) {
        if (enviando) return;
        pago.forma = forma;
        Object.values(campos).forEach(c => { c.value = ''; });
        $('efectivoRecibido').value = '';
        const t = formatearMonto(total());
        if (forma === 'efectivo') campos.efectivo.value = t;
        if (forma === 'digital') campos.digital.value = t;
        if (forma === 'fiado') campos.credito.value = t;
        document.querySelectorAll('[data-forma]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.forma === forma)));
        actualizarPago();
        const primero = { efectivo: 'billetes', digital: 'medios', fiado: 'buscarCliente', dividir: 'efectivo' }[forma];
        setTimeout(() => ($(primero).querySelector?.('button') || $(primero)).focus?.({ preventScroll: true }), 50);
    }
    document.querySelectorAll('[data-forma]').forEach(b => b.addEventListener('click', () => elegirForma(b.dataset.forma)));

    // Medio digital
    document.querySelectorAll('[data-medio]').forEach(b => b.addEventListener('click', () => {
        pago.medio = b.dataset.medio;
        document.querySelectorAll('[data-medio]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
        actualizarPago();
    }));

    // Clientes del fiado
    function pintarClientes() {
        const filtro = normal($('buscarCliente').value);
        const lista = clientes.filter(c => !filtro || normal(c.nombre_completo).includes(filtro));
        $('clientes').replaceChildren(...lista.slice(0, 30).map(c => {
            const b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.setAttribute('aria-checked', String(pago.cliente === String(c.id_cliente)));
            b.innerHTML = '<strong></strong><small></small>';
            b.querySelector('strong').textContent = c.nombre_completo;
            b.querySelector('small').textContent = `Paga en ${c.plazo_credito_dias} días`;
            b.addEventListener('click', () => { pago.cliente = String(c.id_cliente); pintarClientes(); actualizarPago(); });
            return b;
        }));
        if (!lista.length) $('clientes').innerHTML = '<p class="vta__ayuda">No hay clientes con ese nombre.</p>';
    }
    $('buscarCliente').addEventListener('input', pintarClientes);

    // Billetes rápidos para calcular las vueltas
    function pintarBilletes() {
        const efectivo = leerMonto(campos.efectivo) || 0;
        const opciones = [efectivo];
        [2000, 5000, 10000, 20000, 50000, 100000].forEach(b => {
            const redondo = Math.ceil(efectivo / (b * 100)) * b * 100;
            if (redondo > efectivo && !opciones.includes(redondo) && opciones.length < 4) opciones.push(redondo);
        });
        $('billetes').replaceChildren(...opciones.filter(v => v > 0).map((v, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = i === 0 ? 'Justo' : moneda(v);
            b.dataset.valor = String(v);
            b.addEventListener('click', () => { $('efectivoRecibido').value = formatearMonto(v); actualizarPago(); });
            return b;
        }));
    }

    function actualizarCambio(efectivo) {
        const caja = $('vueltas');
        const recibidoCampo = $('efectivoRecibido');
        caja.classList.remove('vta--mal');
        recibidoCampo.setAttribute('aria-invalid', 'false');
        if (!(efectivo > 0) || recibidoCampo.value === '') { caja.hidden = true; return true; }
        const recibido = leerMonto(recibidoCampo);
        caja.hidden = false;
        if (recibido === null) {
            $('textoCambio').textContent = 'Valor no válido'; $('valorCambio').textContent = '';
            caja.classList.add('vta--mal'); recibidoCampo.setAttribute('aria-invalid', 'true'); return false;
        }
        const cambio = recibido - efectivo;
        if (cambio < 0) {
            $('textoCambio').textContent = 'Le falta'; $('valorCambio').textContent = moneda(-cambio);
            caja.classList.add('vta--mal'); recibidoCampo.setAttribute('aria-invalid', 'true'); return false;
        }
        $('textoCambio').textContent = cambio === 0 ? 'Pagó justo' : 'Devuelva';
        $('valorCambio').textContent = cambio === 0 ? '' : moneda(cambio);
        document.querySelectorAll('#billetes button').forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.valor) === recibido)));
        return true;
    }

    // Misma validación de Jonathan: los importes deben sumar el total exacto.
    function actualizarPago() {
        if (enviando) return false;
        const t = total();
        const forma = pago.forma;
        const ef = leerMonto(campos.efectivo), dig = leerMonto(campos.digital), cred = leerMonto(campos.credito);
        $('bloqueDividir').hidden = forma !== 'dividir';
        $('bloqueDigital').hidden = !forma || !(dig > 0) && forma !== 'digital';
        $('bloqueFiado').hidden = !forma || !(cred > 0) && forma !== 'fiado';
        $('bloqueCambio').hidden = !forma || !(ef > 0);
        if (!$('bloqueFiado').hidden && !$('clientes').childElementCount) pintarClientes();
        if (!$('bloqueCambio').hidden) pintarBilletes();
        if (!(dig > 0)) { pago.medio = ''; document.querySelectorAll('[data-medio]').forEach(x => x.setAttribute('aria-pressed', 'false')); }
        if (!(cred > 0) && forma !== 'fiado') pago.cliente = '';
        Object.values(campos).forEach(c => c.setAttribute('aria-invalid', String(leerMonto(c) === null)));
        const cambioOk = actualizarCambio(ef);
        const estado = $('estadoPago');
        const listo = (m, ok = false) => { estado.textContent = m; estado.classList.toggle('vta__estado--ok', ok); $('registrarVenta').disabled = !ok; return ok; };
        if (!forma) return listo('');
        if ([ef, dig, cred].some(m => m === null)) return listo('Revisa los valores: hay uno que no es un número válido.');
        const falta = t - (ef + dig + cred);
        $('faltaDividir').textContent = forma === 'dividir' ? (falta > 0 ? `Faltan ${moneda(falta)}` : falta < 0 ? `Sobran ${moneda(-falta)}` : '✓ Suma completa') : '';
        $('faltaDividir').className = 'vta__falta' + (falta === 0 ? ' vta--bien' : '');
        if (falta > 0) return listo(`Faltan ${moneda(falta)} por repartir.`);
        if (falta < 0) return listo(`Los valores suman más que la venta (${moneda(-falta)} de más).`);
        if (dig > 0 && !pago.medio) return listo('Elige por dónde transfirió.');
        if (cred > 0 && !pago.cliente) return listo('Elige a quién le fías.');
        if (!cambioOk) return listo('El efectivo que recibiste no alcanza.');
        const c = clientes.find(x => String(x.id_cliente) === pago.cliente);
        return listo(cred > 0 && c ? `Fiado a ${c.nombre_completo}: paga en ${c.plazo_credito_dias} días.` : 'Todo listo para registrar.', true);
    }
    Object.values(campos).forEach(c => {
        c.addEventListener('input', actualizarPago);
        c.addEventListener('blur', () => { formatearEntrada(c); actualizarPago(); });
    });
    $('efectivoRecibido').addEventListener('input', actualizarPago);
    $('efectivoRecibido').addEventListener('blur', () => { formatearEntrada($('efectivoRecibido')); actualizarPago(); });
    document.querySelectorAll('[data-canal]').forEach(b => b.addEventListener('click', () => {
        pago.canal = b.dataset.canal;
        document.querySelectorAll('[data-canal]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
    }));

    // ---------- Registrar: mismo contrato POST /ventas y manejo de resultado incierto ----------
    $('registrarVenta').addEventListener('click', async () => {
        if (enviando || !actualizarPago()) return;
        const datos = {
            productos: carrito.map(i => ({ id_inventario: i.id_inventario, cantidad: i.cantidad, precio_centavos: i.precio })),
            monto_efectivo: leerMonto(campos.efectivo), monto_digital: leerMonto(campos.digital), monto_credito: leerMonto(campos.credito),
            medio_digital: pago.medio || null, id_cliente: pago.cliente || null, canal: pago.canal,
        };
        const boton = $('registrarVenta');
        const estado = $('estadoPago');
        enviando = true;
        const controles = Array.from(raiz.querySelectorAll('input, button')).map(c => ({ c, d: c.disabled }));
        controles.forEach(({ c }) => { c.disabled = true; });
        boton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Registrando…';
        estado.textContent = 'Registrando la venta…'; estado.classList.remove('vta__estado--ok');
        const vueltas = $('vueltas').hidden ? '' : `${$('textoCambio').textContent} ${$('valorCambio').textContent}`.trim();
        try {
            const { status, data } = await ledgeraFetch('/ventas', { method: 'POST', body: JSON.stringify(datos) });
            if (status === 201 && data.ok === true) return mostrarExito(data, datos, vueltas);
            if ([400, 401, 403, 409, 419, 422, 429].includes(status)) {
                enviando = false;
                controles.forEach(({ c, d }) => { c.disabled = d; });
                boton.innerHTML = `Registrar venta <span id="totalRegistrar">${moneda(total())}</span>`;
                actualizarPago();
                const errores = Object.values(data.errors || {}).flat();
                estado.textContent = errores[0] || data.mensaje || data.message || 'No se pudo registrar la venta.';
                estado.classList.remove('vta__estado--ok');
                return;
            }
            throw new Error('Resultado desconocido');
        } catch (e) {
            // No se repite sola una venta cuyo resultado no se conoce
            estado.classList.remove('vta__estado--ok');
            estado.textContent = 'No se pudo confirmar si la venta quedó registrada. Revisa en Actividad del negocio antes de repetirla.';
            boton.textContent = 'Revisa antes de repetir';
            boton.disabled = true;
        }
    });

    function mostrarExito(data, datos, vueltas) {
        const formas = [];
        if (datos.monto_efectivo) formas.push('efectivo');
        if (datos.monto_digital) formas.push(datos.medio_digital);
        if (datos.monto_credito) formas.push('fiado');
        $('exitoMonto').textContent = moneda(total());
        $('exitoDetalle').textContent = `Venta N.º ${data.id_venta} · ${formas.join(' y ')}${datos.canal === 'Domicilio' ? ' · a domicilio' : ''}`;
        $('exitoVueltas').hidden = !vueltas || vueltas === 'Pagó justo';
        $('exitoVueltas').textContent = vueltas;
        $('exito').hidden = false;
        $('nuevaVenta').disabled = false;
        $('nuevaVenta').focus();
    }
    // Recarga para traer las existencias actualizadas
    $('nuevaVenta').addEventListener('click', () => window.location.reload());

    // ---------- Encabezado ----------
    $('btnBack').addEventListener('click', () => { window.location.href = window.LEDGERA.base + '/dashboard'; });
    if (window.LEDGERA.usuario) $('headerUserName').textContent = window.LEDGERA.usuario.nombre;

    // ---------- Inicio ----------
    $('cajaBuscar').hidden = productos.length <= 8;
    $('buscar').addEventListener('input', pintarProductos);
    pintarProductos();
    pintarCuenta();
});
