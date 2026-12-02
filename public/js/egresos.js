// LEDGERA · Egresos (RF-014).
// El servidor valida toda operación; el cliente conserva los centavos de las facturas.
(function () {
  const $ = (id) => document.getElementById(id);
  const ETIQUETA = { Gasto_urgencia: 'Gasto de urgencia', Otros: 'Otros', Pago_proveedor: 'Pago a proveedor' };
  let datos = null;
  let categoria = 'Gasto_urgencia';
  let medio = 'Efectivo';
  let facturas = [];

  const LIMITE_CENTAVOS = 99999999900;
  const pesos = n => '$' + Number(n || 0).toLocaleString('es-CO', { maximumFractionDigits: 2 });
  const aCentavos = n => Math.round(Number(n) * 100);
  const formato = /^(?:\d{1,9}|\d{1,3}(?:\.\d{3}){1,2})(?:,\d{1,2})?$/;
  const miles = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function leerCentavos(s) {
    if (!formato.test(s)) return null;
    const [entero, decimal = ''] = s.replace(/\./g, '').split(',');
    const valor = Number(entero) * 100 + Number(decimal.padEnd(2, '0'));
    return Number.isSafeInteger(valor) ? valor : null;
  }
  function formatoMonto(centavos) {
    const decimal = centavos % 100;
    return miles(Math.floor(centavos / 100)) + (decimal ? ',' + String(decimal).padStart(2, '0') : '');
  }
  function error(texto) { $('msg').textContent = texto || ''; $('msg').hidden = !texto; }
  async function llamar(ruta, metodo = 'GET', cuerpo) {
    try {
      return await api('/egresos' + ruta, { method: metodo, body: cuerpo ? JSON.stringify(cuerpo) : undefined });
    } catch (e) {
      if (e.message === 'sin sesion') return { ok: false, mensaje: '' };
      return { ok: false, mensaje: 'No hay conexión con el servidor. Revisa tu internet.' };
    }
  }

  // Monto colombiano: miles con punto, centavos con coma.
  const campoMonto = $('monto');
  campoMonto.inputMode = 'decimal';
  campoMonto.placeholder = '0,00';
  campoMonto.maxLength = 14;
  campoMonto.addEventListener('beforeinput', e => {
    if (e.inputType === 'insertText' && e.data && !/^[0-9,]+$/.test(e.data)) e.preventDefault();
  });
  campoMonto.addEventListener('paste', e => {
    const valor = e.clipboardData?.getData('text').trim() || '';
    if (leerCentavos(valor) === null) e.preventDefault();
  });
  campoMonto.addEventListener('input', () => {
    const valor = campoMonto.value;
    if (!/^[\d.]+(?:,\d{0,2})?$/.test(valor)) return;
    const [parte, decimal] = valor.split(',');
    const digitos = parte.replace(/\./g, '');
    if (!digitos || digitos.length > 9) return;
    const pos = campoMonto.selectionStart ?? valor.length;
    let derecha = valor.slice(pos).replace(/\./g, '').length;
    const nuevo = miles(digitos) + (decimal === undefined ? '' : ',' + decimal);
    if (nuevo !== valor) {
      campoMonto.value = nuevo;
      let cursor = nuevo.length;
      while (cursor > 0 && derecha > 0) { cursor--; if (nuevo[cursor] !== '.') derecha--; }
      campoMonto.setSelectionRange(cursor, cursor);
    }
  });
  campoMonto.addEventListener('blur', () => {
    const valor = leerCentavos(campoMonto.value);
    if (valor !== null && valor <= LIMITE_CENTAVOS) campoMonto.value = formatoMonto(valor);
  });

  // Cargar jornada.
  async function cargar() {
    const r = await llamar('/datos');
    $('cargando').hidden = true;
    if (!r.ok) { $('conCaja').hidden = false; return error(r.mensaje); }
    datos = r;
    if (!r.abierta) { $('sinCaja').hidden = false; $('conCaja').hidden = true; return; }
    $('conCaja').hidden = false;
    $('totEfectivo').textContent = pesos(r.total_efectivo);
    $('totDigital').textContent = pesos(r.total_digital);
    $('optPago').hidden = !r.puede_pagar;
    llenarProveedores();
    pintarLista();
  }
  function pintarLista() {
    const ul = $('lista');
    ul.innerHTML = '';
    $('listaVacia').hidden = datos.egresos.length > 0;
    datos.egresos.forEach((e) => {
      const li = document.createElement('li');
      li.innerHTML = `
        <div class="egr__item-izq">
          <span class="egr__tipo egr__tipo--${e.categoria}">${ETIQUETA[e.categoria]}</span>
          <p>${escapar(e.detalle || '')}</p>
          <small>${e.hora} · ${escapar(e.usuario || '')}${e.soporte ? ' · Ref. ' + escapar(e.soporte) : ''}</small>
        </div>
        <div class="egr__item-der">
          <strong>${pesos(e.monto)}</strong>
          <small>${escapar(e.medio)}</small>
        </div>`;
      ul.appendChild(li);
    });
  }

  function elegirCategoria(cat) {
    categoria = cat;
    document.querySelectorAll('#categorias button').forEach(b => b.classList.toggle('activo', b.dataset.cat === cat));
    const esPago = cat === 'Pago_proveedor';
    $('bloquePago').hidden = !esPago;
    $('etqNota').innerHTML = esPago ? 'Nota <small>(opcional)</small>' : '¿En qué se gastó? <small>(obligatorio)</small>';
    $('nota').placeholder = esPago ? 'Ej: abono acordado por teléfono' : 'Ej: descargue del camión de papa';
    error('');
  }
  $('categorias').addEventListener('click', e => {
    const b = e.target.closest('button[data-cat]');
    if (b) elegirCategoria(b.dataset.cat);
  });
  $('medios').addEventListener('click', e => {
    const b = e.target.closest('button[data-medio]');
    if (!b) return;
    medio = b.dataset.medio;
    document.querySelectorAll('#medios button').forEach(x => x.classList.toggle('activo', x === b));
  });

  // Pago a proveedor: la suma y comparación de facturas se hace en centavos.
  function llenarProveedores() {
    const sel = $('proveedor');
    const lista = datos.proveedores || [];
    sel.innerHTML = '<option value="">Elige un proveedor</option>' +
      lista.map(p => `<option value="${p.id}">${escapar(p.nombre)} — debe ${pesos(p.deuda)}</option>`).join('');
    $('sinDeudas').hidden = lista.length > 0;
    sel.hidden = lista.length === 0;
    $('facturas').innerHTML = '';
    $('totalSeleccion').hidden = true;
  }
  $('proveedor').addEventListener('change', async () => {
    $('facturas').innerHTML = '';
    $('totalSeleccion').hidden = true;
    facturas = [];
    const id = $('proveedor').value;
    if (!id) return;
    const r = await llamar(`/proveedor/${id}/facturas`);
    if ($('proveedor').value !== id) return;
    if (!r.ok) return error(r.mensaje);
    facturas = r.facturas;
    $('facturas').innerHTML = facturas.map(f => `
      <label class="egr__factura">
        <input type="checkbox" value="${f.id}" checked>
        <span>
          <strong>${escapar(f.documento)}</strong> · ${f.fecha}
          <small>Valor ${pesos(f.valor)} · Pagado ${pesos(f.pagado)}</small>
        </span>
        <b>${pesos(f.saldo)}</b>
      </label>`).join('');
    actualizarSeleccion(true);
  });
  $('facturas').addEventListener('change', () => actualizarSeleccion(true));
  function seleccionadas() {
    return [...$('facturas').querySelectorAll('input:checked')].map(i => parseInt(i.value, 10));
  }
  function totalSeleccionado(ids) {
    return facturas.filter(f => ids.includes(Number(f.id))).reduce((s, f) => s + aCentavos(f.saldo), 0);
  }
  function actualizarSeleccion(llenarMonto) {
    const ids = seleccionadas();
    const total = totalSeleccionado(ids);
    $('totalSeleccion').hidden = ids.length === 0;
    $('totalSeleccion').textContent = `Total de lo seleccionado: ${pesos(total / 100)}. Puedes pagar menos (abono parcial).`;
    if (llenarMonto) campoMonto.value = total ? formatoMonto(Math.min(total, LIMITE_CENTAVOS)) : '';
  }

  async function guardar() {
    error('');
    const centavos = leerCentavos(campoMonto.value);
    const nota = $('nota').value.trim();
    const esPago = categoria === 'Pago_proveedor';
    if (centavos === null || centavos <= 0 || centavos > LIMITE_CENTAVOS) {
      campoMonto.focus();
      return error('Ingresa un monto válido mayor que cero, con máximo dos decimales.');
    }
    if (!esPago && !nota) { $('nota').focus(); return error('Escribe en qué se gastó.'); }
    const cuerpo = { categoria, monto: centavos / 100, medio, nota: nota || null, soporte: $('soporte').value.trim() || null };
    if (esPago) {
      const ids = seleccionadas();
      if (!$('proveedor').value) return error('Elige el proveedor.');
      if (ids.length === 0) return error('Marca al menos una factura.');
      const total = totalSeleccionado(ids);
      if (centavos > total) return error(`El monto supera lo que se debe en esas facturas (${pesos(total / 100)}).`);
      cuerpo.id_proveedor = parseInt($('proveedor').value, 10);
      cuerpo.facturas = ids;
    }
    const btn = $('btnGuardar');
    btn.disabled = true;
    const r = await llamar('', 'POST', cuerpo);
    btn.disabled = false;
    if (!r.ok) return error(r.mensaje || 'No se pudo registrar.');
    campoMonto.value = '';
    $('nota').value = '';
    $('soporte').value = '';
    elegirCategoria(categoria === 'Pago_proveedor' ? 'Gasto_urgencia' : categoria);
    if (typeof avisar === 'function') avisar(r.mensaje);
    cargar();
  }
  $('btnGuardar').addEventListener('click', guardar);
  const volver = () => { window.location.href = window.LEDGERA.base + '/dashboard'; };
  $('btnBack').addEventListener('click', volver);
  document.querySelectorAll('[data-volver]').forEach(b => b.addEventListener('click', volver));
  if (window.LEDGERA.usuario) $('headerUserName').textContent = window.LEDGERA.usuario.nombre;
  $('soporte').addEventListener('input', () => {
    $('soporte').value = $('soporte').value.replace(/[^A-Za-z0-9ÁÉÍÓÚÜÑáéíóúüñ .,#\/-]/g, '');
  });
  cargar();
})();
