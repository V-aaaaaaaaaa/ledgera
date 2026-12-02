// =====================================================
// LEDGERA · Actividad del negocio (solo Dueño)
// Habla con ActividadNegocioController (rutas /negocio/actividad...).
// Solo consulta: no modifica nada.
// =====================================================
(function () {
  const $ = (id) => document.getElementById(id);
  const ICONO = {
    'Venta': 'fa-cart-shopping', 'Venta anulada': 'fa-ban', 'Abono': 'fa-hand-holding-dollar',
    'Egreso': 'fa-money-bill-transfer', 'Entrada de mercancía': 'fa-truck-ramp-box',
    'Ajuste de inventario': 'fa-boxes-stacked', 'Apertura de caja': 'fa-lock-open',
    'Cierre de caja': 'fa-cash-register', 'Cierre del puesto': 'fa-store', 'Ajuste de cierre': 'fa-scale-balanced',
    'Cambio': 'fa-pen-to-square', 'Ingreso': 'fa-right-to-bracket'
  };
  // Tarjetas de arriba (en este orden)
  const KPIS = ['Venta', 'Abono', 'Egreso', 'Entrada de mercancía', 'Cierre del puesto'];

  let pagina = 1;
  let soloAlertas = false;
  let equipoCargado = false;
  let temporizador = null;
  let ultimoDia = '';

  const pesos = (n) => '$' + Number(n || 0).toLocaleString('es-CO', { maximumFractionDigits: 0 });
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clase = (t) => 't-' + t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, '-');
  const iniciales = (n) => String(n || '?').split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase();

  function fecha(diasAtras) {
    const d = new Date();
    d.setDate(d.getDate() - diasAtras);
    return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  }

  const tiposMarcados = () => [...document.querySelectorAll('#tipos input:checked')].map((i) => i.value);

  function filtros() {
    const p = new URLSearchParams();
    p.set('desde', $('desde').value);
    p.set('hasta', $('hasta').value);
    if ($('usuario').value) p.set('usuario', $('usuario').value);
    if ($('buscar').value.trim()) p.set('buscar', $('buscar').value.trim());
    tiposMarcados().forEach((t) => p.append('tipos[]', t));
    if (soloAlertas) p.set('alertas', '1');
    p.set('pagina', pagina);
    return p;
  }

  async function cargar(reiniciar = true) {
    if (reiniciar) {
      pagina = 1;
      ultimoDia = '';
      $('lista').innerHTML = '<div class="pnl__esqueleto"></div>'.repeat(4);
    }
    $('msg').hidden = true;
    actualizarExportar();

    let r;
    try {
      r = await api('/negocio/actividad/datos?' + filtros().toString());
    } catch (e) {
      if (e.message === 'sin sesion') return;
      r = { ok: false, mensaje: 'No hay conexión con el servidor. Revisa tu internet.' };
    }

    if (reiniciar) $('lista').innerHTML = '';
    if (!r.ok) { $('msg').textContent = r.mensaje; $('msg').hidden = false; return; }

    if (!equipoCargado) {
      $('usuario').innerHTML = '<option value="">Todo el equipo</option>' + r.equipo.map((u) =>
        `<option value="${u.id}">${escapar(u.nombre)}${u.rol === 'Dueno' ? ' (tú)' : ''}</option>`).join('');
      equipoCargado = true;
    }

    if (reiniciar) { pintarKpis(r.resumen); pintarGrafica(r.por_dia); pintarCuentas(r.resumen); }
    pintarFilas(r.filas);
    $('vacio').hidden = $('lista').children.length > 0;
    $('btnMas').hidden = !r.hay_mas;
    $('avisoAlertas').classList.toggle('visible', soloAlertas);
  }

  // ---------- Indicadores ----------
  function pintarKpis(resumen) {
    const por = Object.fromEntries(resumen.map((r) => [r.tipo, r]));
    const alertas = resumen.reduce((s, r) => s + r.alertas, 0);
    const marcados = tiposMarcados();

    $('kpis').innerHTML = KPIS.map((t) => {
      const r = por[t] || { cantidad: 0, total: 0 };
      return `
        <button type="button" class="kpi ${clase(t)} ${marcados.length === 1 && marcados[0] === t ? 'activo' : ''}" data-kpi="${t}">
          <span class="kpi__icono"><i class="fas ${ICONO[t]}"></i></span>
          <span class="kpi__titulo">${t === 'Entrada de mercancía' ? 'Compras' : t === 'Cierre del puesto' ? 'Cierres del puesto' : t + 's'}</span>
          <span class="kpi__valor">${r.total !== null ? pesos(r.total) : r.cantidad}</span>
          <span class="kpi__pie">${r.cantidad} ${r.cantidad === 1 ? 'registro' : 'registros'}</span>
        </button>`;
    }).join('') + `
      <button type="button" class="kpi kpi--alerta ${soloAlertas ? 'activo' : ''}" data-kpi="alertas">
        <span class="kpi__icono"><i class="fas fa-triangle-exclamation"></i></span>
        <span class="kpi__titulo">Para revisar</span>
        <span class="kpi__valor">${alertas}</span>
        <span class="kpi__pie">${alertas ? 'Toca para verlos' : 'Todo en orden'}</span>
      </button>`;
  }

  function pintarCuentas(resumen) {
    const por = Object.fromEntries(resumen.map((r) => [r.tipo, r.cantidad]));
    document.querySelectorAll('[data-cuenta]').forEach((s) => { s.textContent = por[s.dataset.cuenta] || ''; });
  }

  // ---------- Gráfica ----------
  function pintarGrafica(dias) {
    if (!dias.length) { $('grafica').innerHTML = '<p class="graf__vacia">Sin movimientos en el periodo.</p>'; return; }
    const max = Math.max(1, ...dias.map((d) => Math.max(d.ventas, d.egresos)));
    $('grafica').innerHTML = dias.slice(-31).map((d) => `
      <div class="graf__dia" title="${d.dia}: ventas ${pesos(d.ventas)} · egresos ${pesos(d.egresos)} · ${d.movimientos} movimientos">
        <div class="graf__barras">
          <span class="graf__barra v" style="height:${(d.ventas / max) * 100}%"></span>
          <span class="graf__barra e" style="height:${(d.egresos / max) * 100}%"></span>
        </div>
        <small>${d.dia}</small>
      </div>`).join('');
  }

  // ---------- Línea de tiempo ----------
  function pintarFilas(filas) {
    filas.forEach((f) => {
      if (f.fecha !== ultimoDia) {
        const sep = document.createElement('div');
        sep.className = 'act__dia';
        sep.innerHTML = f.fecha === fecha(0).split('-').reverse().join('/') ? 'Hoy' : escapar(f.fecha);
        $('lista').appendChild(sep);
        ultimoDia = f.fecha;
      }

      const quien = f.quien.replace(/\s*\(.*\)$/, '');
      const el = document.createElement('article');
      el.className = `mov ${clase(f.tipo)}${f.alerta ? ' mov--alerta' : ''}`;
      el.innerHTML = `
        <span class="mov__hora">${escapar(f.hora)}</span>
        <span class="mov__icono"><i class="fas ${ICONO[f.tipo] || 'fa-circle'}"></i></span>
        <div class="mov__texto">
          <p class="mov__tipo">${escapar(f.tipo)} ${f.alerta ? '<span class="mov__revisar">Revisar</span>' : ''}</p>
          <p class="mov__detalle">${escapar(f.detalle)}</p>
          <span class="mov__quien"><span class="mov__avatar">${escapar(iniciales(quien))}</span>${escapar(f.quien)}</span>
        </div>
        <div class="mov__valor">
          ${f.monto !== null ? `<strong>${pesos(f.monto)}</strong>` : ''}
          ${f.medio ? `<small>${escapar(f.medio)}</small>` : ''}
        </div>`;
      $('lista').appendChild(el);
    });
  }

  // El botón "Exportar a Excel" descarga lo mismo que se está viendo (mismo periodo)
  function actualizarExportar() {
    const url = new URL($('btnExportar').href, location.origin);
    url.searchParams.set('desde', $('desde').value);
    url.searchParams.set('hasta', $('hasta').value);
    $('btnExportar').href = url.toString();
  }

  // ---------- Eventos ----------
  $('atajos').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-dias]');
    if (!b) return;
    document.querySelectorAll('#atajos button').forEach((x) => x.classList.toggle('activo', x === b));
    const dias = parseInt(b.dataset.dias, 10);
    $('desde').value = fecha(dias);
    $('hasta').value = dias === 1 ? fecha(1) : fecha(0);
    cargar();
  });

  ['desde', 'hasta'].forEach((id) => $(id).addEventListener('change', () => {
    document.querySelectorAll('#atajos button').forEach((x) => x.classList.remove('activo'));
    if ($('desde').value > $('hasta').value) $('hasta').value = $('desde').value;
    cargar();
  }));
  $('usuario').addEventListener('change', () => cargar());
  $('tipos').addEventListener('change', () => cargar());

  // Tocar una tarjeta filtra por ese tipo (tocarla otra vez quita el filtro)
  $('kpis').addEventListener('click', (e) => {
    const k = e.target.closest('[data-kpi]');
    if (!k) return;
    if (k.dataset.kpi === 'alertas') {
      soloAlertas = !soloAlertas;
    } else {
      const ya = tiposMarcados();
      const mismo = ya.length === 1 && ya[0] === k.dataset.kpi;
      document.querySelectorAll('#tipos input').forEach((i) => { i.checked = !mismo && i.value === k.dataset.kpi; });
    }
    cargar();
  });

  $('quitarAlertas').addEventListener('click', () => { soloAlertas = false; cargar(); });

  // Busca medio segundo después de dejar de escribir
  $('buscar').addEventListener('input', () => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => cargar(), 500);
  });

  $('btnMas').addEventListener('click', () => { pagina++; cargar(false); });

  $('desde').value = fecha(0);
  $('hasta').value = fecha(0);
  cargar();
})();
