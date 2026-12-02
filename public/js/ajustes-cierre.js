// =====================================================
// LEDGERA · Ajustes después del cierre (RF-016)
// Habla con AjusteCierreController (rutas /cierre-caja/ajustes).
// El cierre original nunca se toca: cada ajuste queda aparte y auditado.
// =====================================================
(function () {
  const $ = (id) => document.getElementById(id);
  if (!$('cierres')) return;

  const pesos = (n) => '$' + Number(n || 0).toLocaleString('es-CO', { maximumFractionDigits: 0 });
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const dif = (d) => Math.abs(d) < 1 ? '✓ Cuadró' : (d > 0 ? `Sobró ${pesos(d)}` : `Faltó ${pesos(-d)}`);
  const claseDif = (d) => Math.abs(d) < 1 ? 'ok' : (d > 0 ? 'sobra' : 'falta');
  const numero = (txt) => Number(String(txt).replace(/\D/g, '')) || 0;

  let datos = null;        // última respuesta de /datos
  let cierreActual = null; // cierre que se está corrigiendo
  let tipo = 'Correccion_conteo';
  let medio = 'Efectivo';
  let resolviendo = null;  // { id, decision }
  let enviando = false;

  async function llamar(ruta, metodo = 'GET', cuerpo = null) {
    try {
      return await api(ruta, { method: metodo, body: cuerpo ? JSON.stringify(cuerpo) : undefined });
    } catch (e) {
      if (e.message === 'sin sesion') return { ok: false, mensaje: '' };
      return { ok: false, mensaje: 'No hay conexión con el servidor. Revisa tu internet e inténtalo de nuevo.' };
    }
  }

  function aviso(t, ok = false) {
    const m = $('msg');
    m.textContent = t || '';
    m.hidden = !t;
    m.classList.toggle('aju__msg--ok', ok);
    if (t && ok) setTimeout(() => { m.hidden = true; }, 4000);
  }

  // ---------- Pintar ----------
  async function cargar() {
    const r = await llamar('/cierre-caja/ajustes/datos');
    if (!r.ok) { $('cierres').innerHTML = ''; return aviso(r.mensaje || 'No se pudieron cargar los cierres.'); }
    datos = r;

    // Pendientes por aprobar (solo Dueño / encargado)
    $('bloquePendientes').hidden = !r.puede_aprobar;
    $('numPendientes').textContent = r.pendientes.length || '';
    $('pendientes').innerHTML = r.pendientes.length
      ? r.pendientes.map((a) => tarjetaAjuste(a, true)).join('')
      : '<p class="aju__vacio">No hay solicitudes esperando. 👌</p>';

    // Cierres recientes
    $('cierres').innerHTML = r.cierres.length ? r.cierres.map(tarjetaCierre).join('')
      : '<p class="aju__vacio">Todavía no hay cierres de caja en los últimos 45 días.</p>';

    // Historial
    $('historial').innerHTML = r.historial.length ? r.historial.map((a) => tarjetaAjuste(a, false)).join('')
      : '<p class="aju__vacio">Aún no se ha hecho ningún ajuste.</p>';
  }

  function tarjetaCierre(c) {
    const ajustado = c.ajustes > 0;
    return `
      <article class="aju-cierre">
        <div class="aju-cierre__cab">
          <div><strong>${escapar(c.persona)}</strong><small>${escapar(c.fecha)}${c.puesto ? ' · Cierre del puesto ' + escapar(c.puesto) : ''}</small></div>
          ${c.pendiente
            ? '<span class="aju__chip aju__chip--pend"><i class="fas fa-hourglass-half"></i> Ajuste esperando aprobación</span>'
            : `<button type="button" class="aju__btn aju__btn--peq" data-corregir="${c.id}"><i class="fas fa-pen"></i> Corregir</button>`}
        </div>
        <div class="aju-cierre__nums">
          <div><span>Esperado</span><b>${pesos(c.esperado)}</b></div>
          <div><span>Contado</span><b>${pesos(c.contado)}</b></div>
          <div><span>${ajustado ? 'Diferencia original' : 'Diferencia'}</span><b class="${ajustado ? 'tachado' : claseDif(c.diferencia)}">${dif(c.diferencia)}</b></div>
          ${ajustado ? `<div class="aju-cierre__corr"><span>Después de ${c.ajustes} ajuste${c.ajustes > 1 ? 's' : ''}</span><b class="${claseDif(c.diferencia_ajustada)}">${dif(c.diferencia_ajustada)}</b></div>` : ''}
        </div>
      </article>`;
  }

  function tarjetaAjuste(a, porAprobar) {
    const estado = { Pendiente: 'pend', Aprobado: 'ok', Rechazado: 'no' }[a.estado];
    const efecto = a.efecto === 0 ? 'No cambia la diferencia'
      : `La diferencia ${a.efecto > 0 ? 'sube' : 'baja'} ${pesos(Math.abs(a.efecto))}`;
    return `
      <article class="aju-item aju-item--${estado}">
        <div class="aju-item__cab">
          <strong>${escapar(a.tipo)}</strong>
          <span class="aju__chip aju__chip--${estado}">${escapar(a.estado)}</span>
        </div>
        <p class="aju-item__det">${escapar(a.detalle)}</p>
        <p class="aju-item__meta">${escapar(a.cierre)}</p>
        <p class="aju-item__meta"><i class="fas fa-comment"></i> “${escapar(a.motivo)}” — ${escapar(a.solicitante)}, ${escapar(a.fecha)}</p>
        <p class="aju-item__efecto">${efecto}</p>
        ${a.resolutor && !porAprobar ? `<p class="aju-item__meta">${a.estado === 'Aprobado' ? 'Aprobó' : 'Rechazó'}: ${escapar(a.resolutor)}${a.motivo_rechazo ? ' · “' + escapar(a.motivo_rechazo) + '”' : ''}</p>` : ''}
        ${porAprobar ? `
          <div class="aju-item__acc">
            <button type="button" class="aju__btn aju__btn--sec aju__btn--peq" data-rechazar="${a.id}"><i class="fas fa-xmark"></i> Rechazar</button>
            <button type="button" class="aju__btn aju__btn--peq" data-aprobar="${a.id}"><i class="fas fa-check"></i> Aprobar</button>
          </div>` : ''}
      </article>`;
  }

  // ---------- Ventana de ajuste ----------
  function abrirAjuste(id) {
    cierreActual = datos.cierres.find((c) => c.id === id);
    if (!cierreActual) return;
    $('ajCierre').textContent = `Caja de ${cierreActual.persona} · ${cierreActual.fecha}`;
    $('ajValor').value = '';
    $('ajMotivo').value = '';
    $('ajDetalle').value = '';
    $('ajClave').value = '';
    $('ajError').hidden = true;

    // Solo se puede corregir un gasto si la jornada tuvo gastos
    $('optCorrEgreso').disabled = cierreActual.egresos.length === 0;
    $('optCorrEgreso').title = cierreActual.egresos.length ? '' : 'En esa jornada no se registraron gastos';
    $('ajEgreso').innerHTML = cierreActual.egresos.map((g) =>
      `<option value="${g.id}">${escapar(g.texto)} · ${pesos(g.monto)}</option>`).join('');

    $('campoDirecto').hidden = !datos.puede_aprobar;
    $('ajDirecto').checked = true;
    elegirTipo('Correccion_conteo');
    elegirMedio('Efectivo');
    $('modalAjuste').hidden = false;
    setTimeout(() => $('ajValor').focus(), 50);
  }

  function elegirTipo(t) {
    tipo = t;
    $('ajTipos').querySelectorAll('button').forEach((b) => b.classList.toggle('activo', b.dataset.tipo === t));
    $('campoEgreso').hidden = t !== 'Correccion_egreso';
    $('camposGasto').hidden = t !== 'Egreso_omitido';
    $('ajEtqValor').textContent = {
      Correccion_conteo: '¿Cuánto efectivo había de verdad?',
      Egreso_omitido: '¿Cuánto fue el gasto?',
      Correccion_egreso: '¿Cuál era el valor correcto del gasto?',
    }[t];
    $('ajValor').value = '';
    actualizarVista();
  }

  function elegirMedio(m) {
    medio = m;
    $('ajMedios').querySelectorAll('button').forEach((b) => b.classList.toggle('activo', b.dataset.medio === m));
    actualizarVista();
  }

  // Muestra en vivo cómo queda la diferencia del cierre
  function actualizarVista() {
    if (!cierreActual) return;
    const directo = datos.puede_aprobar && $('ajDirecto').checked;
    $('campoClaveDirecto').hidden = !directo;
    $('ajGuardar').textContent = directo ? 'Aplicar ajuste' : 'Enviar solicitud';

    const valor = numero($('ajValor').value);
    const hay = $('ajValor').value.trim() !== '';
    let esperado = cierreActual.esperado_ajustado;
    let contado = cierreActual.contado_ajustado;
    let nota = '';

    if (tipo === 'Correccion_conteo') {
      contado = valor;
    } else if (tipo === 'Egreso_omitido') {
      if (medio === 'Efectivo') esperado -= valor;
      else nota = ' (pagado por ' + medio + ', no cambia el efectivo del cajón)';
    } else {
      const g = cierreActual.egresos.find((x) => x.id === Number($('ajEgreso').value));
      if (g) {
        if (g.efectivo === false) nota = ' (ese gasto no fue en efectivo, no cambia el cajón)';
        else esperado += g.monto - valor;
      }
    }

    const p = $('ajEfecto');
    if (!hay) { p.hidden = true; return; }
    p.hidden = false;
    const d = contado - esperado;
    p.className = 'aju__efecto aju__efecto--' + claseDif(d);
    p.innerHTML = `Ahora: <b>${dif(cierreActual.diferencia_ajustada)}</b> → Quedaría: <b>${dif(d)}</b>${escapar(nota)}`;
  }

  async function guardarAjuste() {
    if (enviando) return;
    const error = (t) => { $('ajError').textContent = t; $('ajError').hidden = false; };
    if ($('ajValor').value.trim() === '') return error('Escribe el valor.');
    if (tipo === 'Egreso_omitido' && !$('ajDetalle').value.trim()) return error('Escribe en qué se gastó.');
    if (!$('ajMotivo').value.trim()) return error('Escribe por qué se necesita el ajuste.');
    const directo = datos.puede_aprobar && $('ajDirecto').checked;
    if (directo && !$('ajClave').value) return error('Escribe tu contraseña para aplicar el ajuste.');

    enviando = true;
    $('ajGuardar').disabled = true;
    const r = await llamar('/cierre-caja/ajustes', 'POST', {
      id_cierre: cierreActual.id,
      tipo,
      valor: numero($('ajValor').value),
      id_egreso: tipo === 'Correccion_egreso' ? Number($('ajEgreso').value) : null,
      medio: tipo === 'Egreso_omitido' ? medio : null,
      detalle: tipo === 'Egreso_omitido' ? $('ajDetalle').value.trim() : null,
      motivo: $('ajMotivo').value.trim(),
      directo,
      clave: directo ? $('ajClave').value : null,
    });
    enviando = false;
    $('ajGuardar').disabled = false;
    $('ajClave').value = '';
    if (!r.ok) return error(r.mensaje || 'No se pudo guardar el ajuste.');
    $('modalAjuste').hidden = true;
    aviso(r.mensaje, true);
    cargar();
  }

  // ---------- Aprobar / rechazar ----------
  function abrirResolver(id, decision) {
    const a = datos.pendientes.find((x) => x.id === id);
    if (!a) return;
    resolviendo = { id, decision };
    const aprobar = decision === 'aprobar';
    $('resTitulo').textContent = aprobar ? 'Aprobar ajuste' : 'Rechazar ajuste';
    $('resTexto').textContent = `${a.tipo} · ${a.detalle} · pedido por ${a.solicitante}`;
    $('resAprobar').hidden = !aprobar;
    $('resRechazar').hidden = aprobar;
    $('resClave').value = '';
    $('resMotivo').value = '';
    $('resError').hidden = true;
    $('resConfirmar').textContent = aprobar ? 'Aprobar' : 'Rechazar';
    $('resConfirmar').classList.toggle('aju__btn--peligro', !aprobar);
    $('modalResolver').hidden = false;
    setTimeout(() => (aprobar ? $('resClave') : $('resMotivo')).focus(), 50);
  }

  async function confirmarResolver() {
    if (enviando || !resolviendo) return;
    const error = (t) => { $('resError').textContent = t; $('resError').hidden = false; };
    const aprobar = resolviendo.decision === 'aprobar';
    if (aprobar && !$('resClave').value) return error('Escribe tu contraseña.');
    if (!aprobar && !$('resMotivo').value.trim()) return error('Escribe por qué se rechaza.');

    enviando = true;
    $('resConfirmar').disabled = true;
    const r = await llamar(`/cierre-caja/ajustes/${resolviendo.id}/resolver`, 'POST', {
      decision: resolviendo.decision,
      clave: aprobar ? $('resClave').value : null,
      motivo_rechazo: aprobar ? null : $('resMotivo').value.trim(),
    });
    enviando = false;
    $('resConfirmar').disabled = false;
    $('resClave').value = '';
    if (!r.ok) return error(r.mensaje || 'No se pudo guardar la decisión.');
    $('modalResolver').hidden = true;
    aviso(r.mensaje, true);
    cargar();
  }

  // ---------- Eventos ----------
  document.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) {
      if (e.target.classList.contains('aju-modal')) e.target.hidden = true;   // clic fuera de la ventana
      return;
    }
    if (b.dataset.corregir) return abrirAjuste(Number(b.dataset.corregir));
    if (b.dataset.aprobar) return abrirResolver(Number(b.dataset.aprobar), 'aprobar');
    if (b.dataset.rechazar) return abrirResolver(Number(b.dataset.rechazar), 'rechazar');
    if (b.dataset.tipo && !b.disabled) return elegirTipo(b.dataset.tipo);
    if (b.dataset.medio) return elegirMedio(b.dataset.medio);
    if (b.hasAttribute('data-cerrar')) b.closest('.aju-modal').hidden = true;
  });

  // Monto con puntos de miles mientras se escribe
  $('ajValor').addEventListener('input', () => {
    const n = String($('ajValor').value).replace(/\D/g, '').slice(0, 11);
    $('ajValor').value = n ? Number(n).toLocaleString('es-CO') : '';
    actualizarVista();
  });
  $('ajEgreso').addEventListener('change', actualizarVista);
  $('ajDirecto').addEventListener('change', actualizarVista);
  $('ajGuardar').addEventListener('click', guardarAjuste);
  $('resConfirmar').addEventListener('click', confirmarResolver);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') document.querySelectorAll('.aju-modal').forEach((m) => { m.hidden = true; });
    if (e.key === 'Enter' && !$('modalAjuste').hidden && e.target.tagName === 'INPUT') guardarAjuste();
    if (e.key === 'Enter' && !$('modalResolver').hidden && e.target.tagName === 'INPUT') confirmarResolver();
  });

  cargar();
})();
