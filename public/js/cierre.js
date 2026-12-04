// =====================================================
// LEDGERA · Cierre de caja (RF-015)
// Habla con CierreCajaController (rutas /cierre-caja...).
// El servidor recalcula todo: aquí solo se muestra y se ayuda a escribir.
// =====================================================
(function () {
  const $ = (id) => document.getElementById(id);
  const MAXIMO_CONTADO_CENTAVOS = 99999999900;
  let datos = null;

  const moneda = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const pesos = (n) => moneda.format(Number(n));
  const aCentavos = (n) => Math.round(Number(n) * 100);
  const numero = (s) => parseInt(String(s).replace(/\D/g, ''), 10) || 0;
  const mostrar = (id, si) => { $(id).hidden = !si; };

  function leerContado() {
    const valor = $('contado').value.trim();
    if (!/^(?:\d{1,9}|\d{1,3}(?:\.\d{3}){1,2})(?:,\d{1,2})?$/.test(valor)) return null;
    const [entero, decimal = ''] = valor.replace(/\./g, '').split(',');
    const centavos = Number(entero) * 100 + Number(decimal.padEnd(2, '0'));
    return centavos <= MAXIMO_CONTADO_CENTAVOS ? centavos : null;
  }

  // Puntos de miles mientras escribe (solo números)
  function formatoMonto(input) {
    input.addEventListener('input', () => {
      const d = input.value.replace(/\D/g, '').slice(0, 9);
      input.value = d ? Number(d).toLocaleString('es-CO') : '';
    });
  }

  async function llamar(ruta, metodo = 'GET', cuerpo) {
    try {
      return await api('/cierre-caja' + ruta, { method: metodo, body: cuerpo ? JSON.stringify(cuerpo) : undefined });
    } catch (e) {
      if (e.message === 'sin sesion') return { ok: false, mensaje: '' };
      return { ok: false, mensaje: 'No hay conexión con el servidor. Revisa tu internet.' };
    }
  }

  function error(id, texto) {
    $(id).textContent = texto;
    $(id).hidden = !texto;
  }

  // ---------- Cargar y pintar ----------
  async function cargar() {
    datos = null;
    $('btnCerrar').disabled = true;
    $('reintentarResumen').disabled = true;
    mostrar('cargando', true);
    mostrar('conCaja', false);
    mostrar('resumenMiCaja', false);
    mostrar('sinCaja', false);

    const r = await llamar('/resumen');
    mostrar('cargando', false);
    if (!r.ok) {
      error('msgResumen', r.mensaje || 'No se pudo cargar el resumen de caja.');
      $('reintentarResumen').disabled = false;
      mostrar('reintentarResumen', true);
      return;
    }

    error('msgResumen', '');
    mostrar('reintentarResumen', false);

    datos = r;
    if (!r.abierta) { mostrar('sinCaja', true); return; }

    const c = r.cuentas;

    const totalVentas =
      Number(c.ventas_efectivo) +
      Number(c.ventas_digital) +
      Number(c.ventas_credito);

    $('miTotalVentas').textContent = pesos(totalVentas);
    $('miVentasEfectivo').textContent = pesos(c.ventas_efectivo);
    $('miVentasDigital').textContent = pesos(c.ventas_digital);
    $('miVentasFiado').textContent = pesos(c.ventas_credito);

    mostrar('resumenMiCaja', true);
    const j = r.jornada;
    $('infoJornada').textContent = `Jornada abierta el ${j.fecha} a las ${j.hora}` + (j.abierta_por ? ` por ${j.abierta_por}` : '');
    $('cInicial').textContent = pesos(c.efectivo_inicial);
    $('cVentas').textContent = pesos(c.ventas_efectivo);
    $('cAbonos').textContent = pesos(c.abonos_efectivo);
    $('cReversiones').textContent = pesos(c.reversiones_efectivo);
    mostrar('filaReversiones', c.reversiones_efectivo > 0);
    $('cEgresos').textContent = pesos(c.egresos_efectivo);
    $('cEsperado').textContent = pesos(c.efectivo_esperado);

    $('dVentas').textContent = pesos(c.ventas_digital);
    $('dAbonos').textContent = pesos(c.abonos_digital);
    $('dEgresos').textContent = pesos(c.egresos_digital);
    $('dCredito').textContent = pesos(c.ventas_credito);

    $('umbral').textContent = pesos(r.umbral);
    mostrar('btnUmbral', r.es_dueno);
    mostrar('conCaja', true);
    $('btnCerrar').disabled = false;
    revisarDiferencia();
  }

  // ---------- Diferencia en vivo ----------
  function revisarDiferencia() {
    if (!datos || !datos.abierta) return;
    const contado = leerContado();
    const el = $('diferencia');

    if (contado === null) { el.hidden = true; mostrar('bloqueExplicacion', false); return; }

    const dif = contado - aCentavos(datos.cuentas.efectivo_esperado);
    el.hidden = false;
    el.className = 'cierre__dif';
    if (dif === 0) { el.textContent = '✓ La caja cuadra'; el.classList.add('ok'); }
    else if (dif > 0) { el.textContent = `Sobran ${pesos(dif / 100)}`; el.classList.add('aviso'); }
    else { el.textContent = `Faltan ${pesos(-dif / 100)}`; el.classList.add('aviso'); }

    const pasa = Math.abs(dif) > aCentavos(datos.umbral);
    if (pasa) el.classList.add('mal');
    mostrar('bloqueExplicacion', pasa);
  }

  // ---------- Cerrar ----------
  function pedirConfirmacion() {
    if (!datos?.abierta) return;
    error('msg', '');
    if ($('contado').value.trim() === '') return error('msg', 'Escribe cuánto efectivo contaste (puede ser 0).');

    const contado = leerContado();
    if (contado === null) return error('msg', 'Escribe un monto válido con hasta dos decimales.');

    const dif = contado - aCentavos(datos.cuentas.efectivo_esperado);
    if (Math.abs(dif) > aCentavos(datos.umbral) && !$('explicacion').value.trim()) {
      $('explicacion').focus();
      return error('msg', 'La diferencia supera el límite. Escribe qué pasó.');
    }

    $('textoConfirmar').textContent =
      `Esperado ${pesos(datos.cuentas.efectivo_esperado)} · Contado ${pesos(contado / 100)}`;
    mostrar('modalConfirmar', true);
  }

  async function cerrar() {
    if (!datos?.abierta || $('siConfirmar').disabled) return;
    const contado = leerContado();
    if (contado === null) return;
    $('siConfirmar').disabled = true;     // evita doble cierre por doble toque
    const r = await llamar('', 'POST', {
      efectivo_contado: contado / 100,
      esperado_visto: datos.cuentas.efectivo_esperado,
      explicacion: $('explicacion').value.trim() || null
    });
    $('siConfirmar').disabled = false;
    mostrar('modalConfirmar', false);

    if (!r.ok) {
      error('msg', r.mensaje || 'No se pudo cerrar.');
      if (r.cambio) cargar();             // hubo movimientos nuevos: se refrescan las cuentas
      return;
    }

    const c = r.cierre;
    const dif = c.diferencia === 0 ? 'La caja cuadró.'
      : c.diferencia > 0 ? `Sobraron ${pesos(c.diferencia)}.` : `Faltaron ${pesos(-c.diferencia)}.`;
    $('resultado').textContent = `Esperado ${pesos(c.esperado)} · Contado ${pesos(c.contado)}. ${dif}`;
    datos = null;
    $('btnCerrar').disabled = true;
    mostrar('conCaja', false);
    mostrar('listo', true);
    // Al cerrar mi caja, puede que ya se pueda hacer el cierre del puesto
    if (typeof window.recargarCierrePuesto === 'function') window.recargarCierrePuesto();
  }

  // ---------- Límite (solo Dueño) ----------
  function abrirUmbral() {
    $('nuevoUmbral').value = Number(datos.umbral).toLocaleString('es-CO');
    error('msgUmbral', '');
    mostrar('modalUmbral', true);
    $('nuevoUmbral').focus();
  }

  async function guardarUmbral() {
    if ($('nuevoUmbral').value.trim() === '') return error('msgUmbral', 'Escribe el límite (puede ser 0).');
    $('guardarUmbral').disabled = true;
    const r = await llamar('/umbral', 'PUT', { umbral: numero($('nuevoUmbral').value) });
    $('guardarUmbral').disabled = false;
    if (!r.ok) return error('msgUmbral', r.mensaje);
    mostrar('modalUmbral', false);
    cargar();
  }

  // ---------- Eventos ----------
  formatoMonto($('nuevoUmbral'));
  $('contado').addEventListener('input', revisarDiferencia);
  $('contado').addEventListener('blur', () => {
    const contado = leerContado();
    if (contado !== null) $('contado').value = (contado / 100).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  });
  $('reintentarResumen').addEventListener('click', cargar);
  $('btnCerrar').addEventListener('click', pedirConfirmacion);
  $('siConfirmar').addEventListener('click', cerrar);
  $('noConfirmar').addEventListener('click', () => mostrar('modalConfirmar', false));
  $('btnUmbral').addEventListener('click', abrirUmbral);
  $('guardarUmbral').addEventListener('click', guardarUmbral);
  $('cancelarUmbral').addEventListener('click', () => mostrar('modalUmbral', false));

  const volver = () => { window.location.href = window.LEDGERA.base + '/dashboard'; };
  $('btnBack').addEventListener('click', volver);
  document.querySelectorAll('[data-volver]').forEach((b) => b.addEventListener('click', volver));

  if (window.LEDGERA.usuario) $('headerUserName').textContent = window.LEDGERA.usuario.nombre;

  cargar();
})();
