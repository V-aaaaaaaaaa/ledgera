<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Support\ExcelSimple;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exportaciones del Dueño (RF-018 historial de cierres y RF-019 reportes).
 * Genera archivos de Excel (.xlsx) para descargar o compartir por WhatsApp.
 * Solo lectura: no modifica nada. Cada descarga queda en la auditoría
 * (son datos del negocio saliendo del sistema; Ley 1581).
 */
class ExportacionController extends Controller
{
    private const MAX_DIAS = 366;

    public const REPORTES = [
        'cierres' => 'Historial de cierres',
        'ventas' => 'Ventas',
        'egresos' => 'Egresos',
        'entradas' => 'Entradas de mercancía',
        'inventario' => 'Inventario actual',
        'actividad' => 'Actividad del negocio',
    ];

    public function index(): View
    {
        return view('operativo.exportaciones');
    }

    public function descargar(Request $request, string $reporte)
    {
        abort_unless(isset(self::REPORTES[$reporte]), 404);

        $actor = $request->user();
        $puesto = (int) $actor->id_puesto;
        [$desde, $hasta] = $this->rango($request);

        $excel = new ExcelSimple();
        $this->{$reporte}($excel, $puesto, $desde, $hasta);

        $periodo = $reporte === 'inventario'
            ? now()->format('Y-m-d')
            : Carbon::parse($desde)->format('Y-m-d') . '_a_' . Carbon::parse($hasta)->format('Y-m-d');

        Auditoria::registrar(
            'EXPORTACION_GENERADA',
            null,
            $puesto,
            self::REPORTES[$reporte] . ($reporte === 'inventario' ? '' : ' · ' . str_replace('_a_', ' a ', $periodo)),
            $actor->id_usuario,
            'exportaciones'
        );

        return $excel->descargar('LEDGERA_' . $reporte . '_' . $periodo . '.xlsx');
    }

    // ---------------------------------------------------------------
    // Reportes
    // ---------------------------------------------------------------

    private function cierres(ExcelSimple $x, int $puesto, string $desde, string $hasta): void
    {
        $consolidados = DB::table('cierres_puesto as cp')
            ->join('usuarios as u', 'u.id_usuario', '=', 'cp.id_usuario')
            ->where('cp.id_puesto', $puesto)
            ->whereBetween('cp.fecha_registro', [$desde, $hasta])
            ->orderBy('cp.fecha_registro')
            ->get()
            ->map(fn ($c) => [
                $c->id_cierre_puesto,
                $this->fecha($c->fecha_registro),
                Carbon::parse($c->fecha_operativa)->format('d/m/Y'),
                $c->nombre_completo,
                $c->cantidad_cajas,
                $c->efectivo_inicial,
                $c->efectivo_esperado,
                $c->efectivo_contado,
                $c->diferencia,
                $c->total_digital,
                $c->egresos_digital,
                $c->total_fiado,
                $c->cajas_con_descuadre,
            ]);

        $x->hoja('Cierres del puesto', [
            ['N.º', 'numero'], ['Fecha y hora', 'texto'], ['Día operativo', 'texto'], ['Hizo el cierre', 'texto'],
            ['Cajas', 'numero'], ['Base inicial', 'pesos'], ['Efectivo esperado', 'pesos'], ['Efectivo contado', 'pesos'],
            ['Diferencia', 'pesos'], ['Recibido digital', 'pesos'], ['Pagado digital', 'pesos'], ['Vendido a fiado', 'pesos'],
            ['Cajas con descuadre', 'numero'],
        ], $consolidados);

        $individuales = DB::table('cierres_caja as c')
            ->join('jornadas_caja as j', 'j.id_jornada', '=', 'c.id_jornada')
            ->join('usuarios as u', 'u.id_usuario', '=', 'c.id_usuario')
            ->join('v_efectivo_jornada as v', 'v.id_jornada', '=', 'c.id_jornada')
            ->leftJoin('cierres_puesto_detalle as d', 'd.id_cierre', '=', 'c.id_cierre')
            ->where('c.id_puesto', $puesto)
            ->whereBetween('c.fecha_registro', [$desde, $hasta])
            ->orderBy('c.fecha_registro')
            ->get(['c.*', 'j.fecha_apertura', 'u.nombre_completo', 'v.efectivo_inicial', 'v.ventas_efectivo',
                   'v.abonos_efectivo', 'v.egresos_efectivo', 'd.id_cierre_puesto'])
            ->map(fn ($c) => [
                $this->fecha($c->fecha_registro),
                $c->nombre_completo,
                $this->fecha($c->fecha_apertura),
                $c->efectivo_inicial,
                $c->ventas_efectivo,
                $c->abonos_efectivo,
                $c->egresos_efectivo,
                $c->efectivo_esperado,
                $c->efectivo_contado,
                $c->diferencia,
                $c->explicacion,
                $c->id_cierre_puesto ? 'N.º ' . $c->id_cierre_puesto : 'Pendiente',
            ]);

        $x->hoja('Cajas individuales', [
            ['Cerró', 'texto'], ['Persona', 'texto'], ['Abrió', 'texto'], ['Base', 'pesos'], ['Ventas en efectivo', 'pesos'],
            ['Abonos en efectivo', 'pesos'], ['Egresos en efectivo', 'pesos'], ['Esperado', 'pesos'], ['Contado', 'pesos'],
            ['Diferencia', 'pesos'], ['Explicación', 'texto'], ['Cierre del puesto', 'texto'],
        ], $individuales);

        // RF-016: correcciones hechas después del cierre (el cierre original nunca cambia)
        $tipos = ['Correccion_conteo' => 'Corrección del conteo', 'Egreso_omitido' => 'Gasto que no se registró',
                  'Correccion_egreso' => 'Corrección de un gasto'];
        $ajustes = DB::table('ajustes_post_cierre as a')
            ->join('cierres_caja as c', 'c.id_cierre', '=', 'a.id_cierre')
            ->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')
            ->join('usuarios as us', 'us.id_usuario', '=', 'a.id_solicitante')
            ->leftJoin('usuarios as ur', 'ur.id_usuario', '=', 'a.id_resolutor')
            ->where('a.id_puesto', $puesto)
            ->whereBetween('a.fecha_solicitud', [$desde, $hasta])
            ->orderBy('a.fecha_solicitud')
            ->get(['a.*', 'c.fecha_registro as fecha_cierre', 'uc.nombre_completo as duenio_caja',
                   'us.nombre_completo as solicitante', 'ur.nombre_completo as resolutor'])
            ->map(fn ($a) => [
                $this->fecha($a->fecha_solicitud),
                'Caja de ' . $a->duenio_caja . ' · ' . $this->fecha($a->fecha_cierre),
                $tipos[$a->tipo] ?? $a->tipo,
                $a->valor_anterior,
                $a->valor_nuevo,
                $a->medio_pago,
                $a->efecto_contado - $a->efecto_esperado,
                $a->motivo,
                $a->solicitante,
                $a->estado,
                $a->resolutor,
                $a->motivo_rechazo,
            ]);

        $x->hoja('Ajustes después del cierre', [
            ['Pedido el', 'texto'], ['Cierre', 'texto'], ['Tipo', 'texto'], ['Valor anterior', 'pesos'],
            ['Valor nuevo', 'pesos'], ['Medio', 'texto'], ['Cambio en la diferencia', 'pesos'], ['Motivo', 'texto'],
            ['Pidió', 'texto'], ['Estado', 'texto'], ['Aprobó / rechazó', 'texto'], ['Motivo del rechazo', 'texto'],
        ], $ajustes);
    }

    private function ventas(ExcelSimple $x, int $puesto, string $desde, string $hasta): void
    {
        $filas = DB::table('ventas as v')
            ->join('usuarios as u', 'u.id_usuario', '=', 'v.id_usuario')
            ->leftJoin('clientes as cl', 'cl.id_cliente', '=', 'v.id_cliente')
            ->where('v.id_puesto', $puesto)
            ->whereBetween('v.fecha_venta', [$desde, $hasta])
            ->orderBy('v.fecha_venta')
            ->get(['v.*', 'u.nombre_completo', 'cl.nombre_completo as cliente'])
            ->map(fn ($v) => [
                $this->fecha($v->fecha_venta), $v->nombre_completo, $v->canal, $v->cliente,
                $v->monto_efectivo, $v->monto_digital, $v->monto_digital > 0 ? $v->medio_digital : null,
                $v->monto_credito, $v->total_venta, $v->estado,
            ]);

        $x->hoja('Ventas', [
            ['Fecha', 'texto'], ['Vendedor', 'texto'], ['Canal', 'texto'], ['Cliente', 'texto'], ['Efectivo', 'pesos'],
            ['Digital', 'pesos'], ['Medio digital', 'texto'], ['Fiado', 'pesos'], ['Total', 'pesos'], ['Estado', 'texto'],
        ], $filas);
    }

    private function egresos(ExcelSimple $x, int $puesto, string $desde, string $hasta): void
    {
        $categoria = ['Pago_proveedor' => 'Pago a proveedor', 'Gasto_urgencia' => 'Gasto de urgencia', 'Otros' => 'Otros'];

        $filas = DB::table('egresos_caja as e')
            ->join('usuarios as u', 'u.id_usuario', '=', 'e.id_usuario')
            ->leftJoin('proveedores as p', 'p.id_proveedor', '=', 'e.id_proveedor')
            ->where('e.id_puesto', $puesto)
            ->whereBetween('e.fecha_egreso', [$desde, $hasta])
            ->orderBy('e.fecha_egreso')
            ->get(['e.*', 'u.nombre_completo', 'p.nombre_razon_social'])
            ->map(fn ($e) => [
                $this->fecha($e->fecha_egreso), $e->nombre_completo, $categoria[$e->categoria] ?? $e->categoria,
                $e->nombre_razon_social, $e->nota, $e->medio_pago, $e->monto, $e->soporte,
            ]);

        $x->hoja('Egresos', [
            ['Fecha', 'texto'], ['Registró', 'texto'], ['Tipo', 'texto'], ['Proveedor', 'texto'], ['Nota', 'texto'],
            ['Medio', 'texto'], ['Monto', 'pesos'], ['Soporte', 'texto'],
        ], $filas);
    }

    private function entradas(ExcelSimple $x, int $puesto, string $desde, string $hasta): void
    {
        $filas = DB::table('entradas_mercancia as en')
            ->join('proveedores as p', 'p.id_proveedor', '=', 'en.id_proveedor')
            ->join('usuarios as u', 'u.id_usuario', '=', 'en.id_usuario')
            ->join('v_entradas_saldo as s', 's.id_entrada', '=', 'en.id_entrada')
            ->where('en.id_puesto', $puesto)
            ->whereBetween('en.fecha_entrada', [$desde, $hasta])
            ->orderBy('en.fecha_entrada')
            ->get(['en.fecha_entrada', 'en.documento_soporte', 'p.nombre_razon_social', 'u.nombre_completo',
                   's.valor_acordado', 's.pagado', 's.saldo_pendiente', 's.estado_pago'])
            ->map(fn ($e) => [
                $this->fecha($e->fecha_entrada), $e->documento_soporte, $e->nombre_razon_social, $e->nombre_completo,
                $e->valor_acordado, $e->pagado, $e->saldo_pendiente, $e->estado_pago,
            ]);

        $x->hoja('Entradas de mercancía', [
            ['Fecha', 'texto'], ['Factura', 'texto'], ['Proveedor', 'texto'], ['Registró', 'texto'],
            ['Valor acordado', 'pesos'], ['Pagado', 'pesos'], ['Saldo', 'pesos'], ['Estado del pago', 'texto'],
        ], $filas);
    }

    private function inventario(ExcelSimple $x, int $puesto): void
    {
        $filas = DB::table('inventario_calidades as i')
            ->join('tipos_producto as t', 't.id_tipo', '=', 'i.id_tipo')
            ->join('productos as p', 'p.id_producto', '=', 't.id_producto')
            ->where('p.id_puesto', $puesto)
            ->orderBy('p.nombre_producto')->orderBy('t.nombre_tipo')->orderBy('i.unidad_comercial')
            ->get(['p.nombre_producto', 't.nombre_tipo', 'i.unidad_comercial', 'i.stock_actual',
                   'i.stock_minimo', 'i.precio_venta_diario', 'p.estado'])
            ->map(fn ($r) => [
                $r->nombre_producto, $r->nombre_tipo, $r->unidad_comercial, $r->stock_actual, $r->stock_minimo,
                $r->precio_venta_diario > 0 ? $r->precio_venta_diario : null,
                $r->stock_actual <= $r->stock_minimo ? 'Stock bajo' : 'Normal', $r->estado,
            ]);

        $x->hoja('Inventario', [
            ['Producto', 'texto'], ['Tipo', 'texto'], ['Presentación', 'texto'], ['Existencias', 'numero'],
            ['Mínimo', 'numero'], ['Precio de venta', 'pesos'], ['Alerta', 'texto'], ['Estado', 'texto'],
        ], $filas);
    }

    private function actividad(ExcelSimple $x, int $puesto, string $desde, string $hasta): void
    {
        $act = app(ActividadNegocioController::class);
        $union = $act->movimientos($puesto, $desde, $hasta, []);

        $filas = $union
            ? DB::query()->fromSub($union, 'm')
                ->leftJoin('usuarios as u', 'u.id_usuario', '=', 'm.id_usuario')
                ->orderBy('m.fecha')
                ->get(['m.*', 'u.nombre_completo', 'u.rol', 'u.es_encargado'])
                ->map(fn ($f) => $act->paraPantalla($f))
                ->map(fn ($f) => [$f['fecha'], $f['hora'], $f['tipo'], $f['quien'], $f['detalle'],
                    $f['monto'], $f['medio'], $f['alerta'] ? 'Sí' : ''])
            : [];

        $x->hoja('Actividad del negocio', [
            ['Fecha', 'texto'], ['Hora', 'texto'], ['Tipo', 'texto'], ['Quién', 'texto'], ['Detalle', 'texto'],
            ['Monto', 'pesos'], ['Medio', 'texto'], ['Revisar', 'texto'],
        ], $filas);
    }

    // ---------------------------------------------------------------

    private function fecha($valor): ?string
    {
        return $valor ? Carbon::parse($valor)->format('d/m/Y g:i a') : null;
    }

    // Por defecto: el mes actual. Máximo un año por archivo.
    private function rango(Request $request): array
    {
        try {
            $desde = Carbon::parse($request->query('desde', now()->startOfMonth()->toDateString()))->startOfDay();
            $hasta = Carbon::parse($request->query('hasta', now()->toDateString()))->endOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['desde' => 'Fecha no válida.']);
        }

        if ($desde->gt($hasta) || $desde->diffInDays($hasta) > self::MAX_DIAS) {
            abort(422, 'El rango de fechas no es válido (máximo un año).');
        }

        return [$desde->toDateTimeString(), $hasta->toDateTimeString()];
    }
}
