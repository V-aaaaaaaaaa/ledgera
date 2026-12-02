/* Consulta administrativa: no registra ni modifica cierres. */
(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const form = $('controlFiltros');
    if (!form) return;

    const moneda = n => Number(n).toLocaleString('es-CO', {
        style: 'currency', currency: 'COP', minimumFractionDigits: 0, maximumFractionDigits: 2
    });
    const elemento = (tag, texto, clase) => {
        const el = document.createElement(tag);
        el.textContent = texto;
        if (clase) el.className = clase;
        return el;
    };
    let secuencia = 0;

    function pintar(r) {
        const elegido = $('controlResponsable').value;
        $('controlResponsable').replaceChildren(new Option('Todos', ''));
        r.responsables.forEach(u => $('controlResponsable').add(new Option(u.nombre, String(u.id))));
        $('controlResponsable').value = elegido;

        const v = r.ventas;
        const total = Number(v.efectivo) + Number(v.digital) + Number(v.fiado);
        $('controlVentas').textContent = moneda(total);
        $('controlEfectivo').textContent = moneda(v.efectivo);
        $('controlDigital').textContent = moneda(v.digital);
        $('controlFiado').textContent = moneda(v.fiado);

        const lista = $('controlJornadas');
        lista.replaceChildren();
        $('controlCantidad').textContent = `${r.jornadas.length} jornada(s)`;
        if (!r.jornadas.length) {
            lista.append(elemento('p', 'No hay jornadas para estos filtros.', 'control-vacio'));
            return;
        }
        r.jornadas.forEach(j => {
            const card = document.createElement('article');
            card.className = 'control-jornada';
            const cab = document.createElement('div');
            cab.className = 'control-jornada-cab';
            const identidad = document.createElement('div');
            identidad.append(elemento('strong', j.persona), elemento('small', `Jornada #${j.id_jornada} · ${j.fecha_apertura}`));
            cab.append(identidad, elemento('span', j.estado, j.estado === 'Abierta' ? 'control-abierta' : 'control-cerrada'));
            const valores = document.createElement('dl');
            const diferencia = j.diferencia === null ? 'Pendiente' : Number(j.diferencia) === 0 ? 'Cuadró' : moneda(j.diferencia);
            const campos = [
                ['Ventas efectivo', moneda(j.ventas_efectivo)], ['Ventas digital', moneda(j.ventas_digital)], ['Ventas fiadas', moneda(j.ventas_credito)],
                ['Abonos efectivo', moneda(j.abonos_efectivo)], ['Abonos digitales (brutos)', moneda(j.abonos_digital)], ['Egresos digitales', moneda(j.egresos_digital)],
                ['Reversiones efectivo', moneda(j.reversiones_efectivo)], ['Egresos efectivo', moneda(j.egresos_efectivo)],
                ['Efectivo esperado', moneda(j.esperado)], ['Efectivo contado', j.contado === null ? 'Pendiente' : moneda(j.contado)], ['Diferencia al cierre', diferencia]
            ];
            campos.forEach(([nombre, valor]) => {
                const celda = document.createElement('div');
                celda.append(elemento('dt', nombre), elemento('dd', valor));
                valores.append(celda);
            });
            card.append(cab, valores);
            lista.append(card);
        });
    }

    async function cargar() {
        const turno = ++secuencia;
        const estado = $('controlMensaje');
        estado.textContent = 'Consultando jornadas…';
        $('controlResultados').hidden = true;
        const params = new URLSearchParams({ fecha: $('controlFecha').value, responsable: $('controlResponsable').value });
        try {
            const r = await api('/cierre-caja/puesto/resumen?' + params.toString());
            if (turno !== secuencia) return;
            if (!r.ok) throw new Error(r.message || r.mensaje || 'No se pudo consultar.');
            pintar(r);
            $('controlResultados').hidden = false;
            estado.textContent = '';
        } catch (e) {
            if (turno === secuencia) estado.textContent = e.message === 'sin sesion' ? '' : (e.message || 'No se pudo consultar.');
        }
    }
    form.addEventListener('submit', e => { e.preventDefault(); cargar(); });
    const anterior = window.recargarCierrePuesto;
    window.recargarCierrePuesto = () => { if (typeof anterior === 'function') anterior(); cargar(); };
    cargar();
})();
