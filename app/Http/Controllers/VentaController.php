<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use App\Models\Auditoria;
use App\Services\CajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;


class VentaController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();

        abort_unless($actor->id_puesto, 403);

        $catalogo = DB::table('productos as p')
            ->join(
                'tipos_producto as t',
                'p.id_producto',
                '=',
                't.id_producto'
            )
            ->join(
                'inventario_calidades as i',
                't.id_tipo',
                '=',
                'i.id_tipo'
            )
            ->where('p.id_puesto', $actor->id_puesto)
            ->where('p.estado', 'Activo')
            ->select(
                'p.id_producto',
                'p.nombre_producto',
                't.id_tipo',
                't.nombre_tipo',
                'i.id_inventario',
                'i.unidad_comercial',
                'i.stock_actual',
                'i.stock_minimo',
                'i.precio_venta_diario'
            )
            ->orderBy('p.nombre_producto')
            ->orderBy('t.nombre_tipo')
            ->orderBy('i.unidad_comercial')
            ->get();

        $clientes = DB::table('clientes')
            ->where('id_puesto', $actor->id_puesto)
            ->where('estado', 'Activo')
            ->orderBy('nombre_completo')
            ->get([
                'id_cliente',
                'nombre_completo',
                'plazo_credito_dias'
            ]);

        // Para avisar desde el inicio si la caja está cerrada (en vez de fallar al cobrar)
        $cajaAbierta = (bool) app(CajaService::class)->abierta($actor);

        return view('operativo.ventas', compact(
            'catalogo',
            'clientes',
            'cajaAbierta'
        ));
    }


    // =====================================================
    // REGISTRAR VENTA
    // =====================================================

    public function store(
        Request $request,
        CajaService $caja
    ): JsonResponse {

        $actor = $request->user();

        abort_unless(
            $actor->id_puesto &&
                in_array($actor->rol, ['Dueno', 'Vendedor'], true),
            403
        );

        $maximo = 999999999999;

        // 1. Validar los datos recibidos.

        $datos = $request->validate([

            'productos' => ['required', 'array', 'min:1', 'max:150'],

            'productos.*.id_inventario' => [
                'required',
                'integer',
                'min:1'
            ],

            'productos.*.cantidad' => [
                'required',
                'integer',
                'min:1',
                'max:1000000'
            ],

            'productos.*.precio_centavos' => [
                'required',
                'integer',
                'min:1',
                'max:' . $maximo
            ],

            'monto_efectivo' => [
                'required',
                'integer',
                'min:0',
                'max:' . $maximo
            ],

            'monto_digital' => [
                'required',
                'integer',
                'min:0',
                'max:' . $maximo
            ],

            'monto_credito' => [
                'required',
                'integer',
                'min:0',
                'max:' . $maximo
            ],

            'medio_digital' => [
                'nullable',
                'in:Nequi,Daviplata,Bre-B'
            ],

            'id_cliente' => ['nullable', 'integer', 'min:1'],

            'canal' => ['required', 'in:Mostrador,Domicilio'],

        ]);

        // 2. Calcular el total real de la venta.

        $total = 0;
        $cantidades = [];

        foreach ($datos['productos'] as $producto) {

            $id = (int) $producto['id_inventario'];
            $cantidad = (int) $producto['cantidad'];
            $precio = (int) $producto['precio_centavos'];

            $total += $cantidad * $precio;

            if ($total > $maximo) {

                throw ValidationException::withMessages([
                    'productos' => 'La venta supera el valor máximo permitido.'
                ]);
            }

            $cantidades[$id] =
                ($cantidades[$id] ?? 0) + $cantidad;
        }

        // 3. Validar la distribución del pago.

        $efectivo = (int) $datos['monto_efectivo'];
        $digital = (int) $datos['monto_digital'];
        $credito = (int) $datos['monto_credito'];

        $medioDigital = $datos['medio_digital'] ?? null;
        $idCliente = $datos['id_cliente'] ?? null;

        if ($efectivo + $digital + $credito !== $total) {

            throw ValidationException::withMessages([
                'pagos' => 'Los importes no coinciden con el total de la venta.'
            ]);
        }

        if (($digital > 0 && !$medioDigital) ||
            ($digital === 0 && $medioDigital !== null)
        ) {

            throw ValidationException::withMessages([
                'medio_digital' => 'Verifica el medio de pago digital.'
            ]);
        }

        if ($credito > 0 && !$idCliente) {

            throw ValidationException::withMessages([
                'id_cliente' => 'Debes seleccionar un cliente para el fiado.'
            ]);
        }

        // Convertir centavos enteros a decimal para MySQL.

        $pesos = static fn(int $centavos): string =>
        sprintf(
            '%d.%02d',
            intdiv($centavos, 100),
            $centavos % 100
        );

        // 4. Registrar la operación de forma atómica.

        $idVenta = DB::transaction(function () use (
            $actor,
            $caja,
            $datos,
            $cantidades,
            $total,
            $efectivo,
            $digital,
            $credito,
            $medioDigital,
            $idCliente,
            $pesos
        ) {

            // Bloquear el puesto y verificar la caja individual.

            $caja->bloquearPuesto($actor);

            $jornada = $caja->abierta($actor, true);

            abort_unless(
                $jornada,
                409,
                'Debes abrir tu caja antes de registrar ventas.'
            );

            // Verificar que el cliente pertenece al puesto.

            $cliente = null;

            if ($idCliente !== null) {

                $cliente = DB::table('clientes')
                    ->where('id_cliente', $idCliente)
                    ->where('id_puesto', $actor->id_puesto)
                    ->where('estado', 'Activo')
                    ->lockForUpdate()
                    ->first();

                if (!$cliente) {

                    throw ValidationException::withMessages([
                        'id_cliente' => 'El cliente no está disponible.'
                    ]);
                }
            }

            // Verificar y bloquear el inventario involucrado.

            $inventarios = DB::table('inventario_calidades as i')
                ->join(
                    'tipos_producto as t',
                    'i.id_tipo',
                    '=',
                    't.id_tipo'
                )
                ->join(
                    'productos as p',
                    't.id_producto',
                    '=',
                    'p.id_producto'
                )
                ->where('p.id_puesto', $actor->id_puesto)
                ->where('p.estado', 'Activo')
                ->whereIn('i.id_inventario', array_keys($cantidades))
                ->orderBy('i.id_inventario')
                ->lockForUpdate()
                ->get([
                    'i.id_inventario',
                    'i.stock_actual'
                ])
                ->keyBy('id_inventario');

            if ($inventarios->count() !== count($cantidades)) {

                throw ValidationException::withMessages([
                    'productos' => 'Uno o más productos no están disponibles.'
                ]);
            }

            foreach ($cantidades as $id => $cantidad) {

                $stockFinal =
                    (int) $inventarios[$id]->stock_actual - $cantidad;

                if ($stockFinal < -2147483648) {

                    throw ValidationException::withMessages([
                        'productos' => 'El inventario supera su límite permitido.'
                    ]);
                }
            }

            $fecha = now();

            // 5. Registrar el encabezado de la venta.

            $idVenta = DB::table('ventas')->insertGetId([

                'id_puesto' => $actor->id_puesto,

                'id_jornada' => $jornada->id_jornada,

                'id_usuario' => $actor->id_usuario,

                'id_cliente' => $idCliente,

                'canal' => $datos['canal'],

                'total_venta' => $pesos($total),

                'monto_efectivo' => $pesos($efectivo),

                'monto_digital' => $pesos($digital),

                'medio_digital' => $medioDigital,

                'monto_credito' => $pesos($credito),

                'estado' => 'Confirmada',

                'fecha_venta' => $fecha,

            ], 'id_venta');

            // 6. Registrar el detalle de los productos vendidos.

            $detalles = [];

            foreach ($datos['productos'] as $producto) {

                $detalles[] = [

                    'id_venta' => $idVenta,

                    'id_inventario' => $producto['id_inventario'],

                    'cantidad_vendida' => $producto['cantidad'],

                    'precio_unitario' => $pesos(
                        (int) $producto['precio_centavos']
                    ),

                ];
            }

            DB::table('detalle_venta')->insert($detalles);

            // 7. Actualizar las existencias.

            foreach ($cantidades as $id => $cantidad) {

                DB::table('inventario_calidades')
                    ->where('id_inventario', $id)
                    ->decrement('stock_actual', $cantidad);
            }

            // 8. Generar el fiado cuando corresponda.

            if ($credito > 0) {

                $plazo = (int) $cliente->plazo_credito_dias;

                DB::table('creditos_cliente')->insert([

                    'id_venta' => $idVenta,

                    'id_puesto' => $actor->id_puesto,

                    'plazo_dias' => $plazo,

                    'fecha_vencimiento' =>
                    $fecha->copy()->addDays($plazo)->toDateString(),

                    'fecha_registro' => $fecha,

                ]);
            }

            // 9. Registrar auditoría.

            Auditoria::registrar(

                'VENTA_REGISTRADA',

                $idVenta,

                $actor->id_puesto,

                'Registro de venta',

                $actor->id_usuario,

                'ventas',

                null,

                [
                    'total' => $pesos($total),
                    'efectivo' => $pesos($efectivo),
                    'digital' => $pesos($digital),
                    'credito' => $pesos($credito),
                ]

            );

            return $idVenta;
        });

        // 10. Responder al navegador.

        return response()->json([

            'ok' => true,

            'mensaje' => 'Venta registrada correctamente.',

            'id_venta' => $idVenta,

            'total' => $pesos($total),

        ], 201);
    }

    // =====================================================
    // VENTAS REALIZADAS (historial del día)
    // El Dueño ve las de todo el puesto; el Vendedor, solo las suyas.
    // =====================================================
    public function historial(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->id_puesto, 403);

        $datos = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $fecha = $datos['fecha'] ?? now()->toDateString();
        $esDueno = $actor->rol === 'Dueno';

        $ventas = DB::table('ventas as v')
            ->join('usuarios as u', 'u.id_usuario', '=', 'v.id_usuario')
            ->join('jornadas_caja as j', 'j.id_jornada', '=', 'v.id_jornada')
            ->leftJoin('clientes as c', 'c.id_cliente', '=', 'v.id_cliente')
            ->leftJoin('creditos_cliente as cr', 'cr.id_venta', '=', 'v.id_venta')
            ->where('v.id_puesto', $actor->id_puesto)
            ->whereDate('v.fecha_venta', $fecha)
            ->when(!$esDueno, fn ($q) => $q->where('v.id_usuario', $actor->id_usuario))
            ->orderByDesc('v.fecha_venta')
            ->limit(300)
            ->get([
                'v.id_venta', 'v.id_usuario', 'v.fecha_venta', 'v.canal', 'v.total_venta', 'v.monto_efectivo',
                'v.monto_digital', 'v.medio_digital', 'v.monto_credito', 'v.estado', 'j.estado as caja',
                'u.nombre_completo as vendedor', 'c.nombre_completo as cliente', 'cr.id_credito',
            ]);

        $ids = $ventas->pluck('id_venta');
        $lineas = DB::table('detalle_venta as d')
            ->join('inventario_calidades as i', 'i.id_inventario', '=', 'd.id_inventario')
            ->join('tipos_producto as t', 't.id_tipo', '=', 'i.id_tipo')
            ->join('productos as p', 'p.id_producto', '=', 't.id_producto')
            ->whereIn('d.id_venta', $ids)
            ->orderBy('d.id_detalle_venta')
            ->get(['d.id_venta', 'p.nombre_producto', 't.nombre_tipo', 'i.unidad_comercial', 'd.cantidad_vendida', 'd.precio_unitario', 'd.subtotal'])
            ->groupBy('id_venta');
        $conAbonos = $this->creditosConAbonos($ventas->pluck('id_credito')->filter()->all());

        return response()->json([
            'ok' => true,
            'fecha' => $fecha,
            'es_dueno' => $esDueno,
            'ventas' => $ventas->map(function ($v) use ($lineas, $conAbonos, $actor, $esDueno) {
                $motivo = $this->motivoNoAnulable($v, $conAbonos, $actor, $esDueno);
                return [
                    'id' => $v->id_venta,
                    'hora' => date('g:i a', strtotime($v->fecha_venta)),
                    'vendedor' => $v->vendedor,
                    'cliente' => $v->cliente,
                    'canal' => $v->canal,
                    'total' => (float) $v->total_venta,
                    'efectivo' => (float) $v->monto_efectivo,
                    'digital' => (float) $v->monto_digital,
                    'medio_digital' => $v->medio_digital,
                    'fiado' => (float) $v->monto_credito,
                    'estado' => $v->estado,
                    'anulable' => $motivo === null,
                    'no_anulable' => $motivo,
                    'productos' => ($lineas[$v->id_venta] ?? collect())->map(fn ($l) => [
                        'nombre' => $l->nombre_producto . ' ' . $l->nombre_tipo,
                        'unidad' => $l->unidad_comercial,
                        'cantidad' => (int) $l->cantidad_vendida,
                        'precio' => (float) $l->precio_unitario,
                        'subtotal' => (float) $l->subtotal,
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    // =====================================================
    // ANULAR UNA VENTA — RF-024
    // Solo antes de entregar la mercancía y con la caja de esa venta abierta.
    // La venta no se borra: queda "Anulada", el inventario vuelve y, si fue fiada,
    // el fiado se cancela solo (v_creditos_saldo lo marca "Anulado").
    // =====================================================
    public function anular(Request $request, int $venta, CajaService $caja): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->id_puesto, 403);

        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
            'no_entregada' => ['accepted'],
        ], [
            'motivo.required' => 'Escribe por qué se anula la venta.',
            'motivo.min' => 'Explica un poco más por qué se anula (mínimo 5 letras).',
            'no_entregada.accepted' => 'Confirma que el cliente no se llevó la mercancía.',
        ]);
        $motivo = trim(preg_replace('/\s+/u', ' ', $datos['motivo']));

        $resultado = DB::transaction(function () use ($actor, $venta, $motivo, $caja) {
            $caja->bloquearPuesto($actor);

            $v = DB::table('ventas as v')
                ->join('jornadas_caja as j', 'j.id_jornada', '=', 'v.id_jornada')
                ->leftJoin('creditos_cliente as cr', 'cr.id_venta', '=', 'v.id_venta')
                ->leftJoin('clientes as c', 'c.id_cliente', '=', 'v.id_cliente')
                ->where('v.id_venta', $venta)
                ->where('v.id_puesto', $actor->id_puesto)
                ->lockForUpdate()
                ->first(['v.*', 'j.estado as caja', 'cr.id_credito', 'c.nombre_completo as cliente']);

            abort_unless($v, 404, 'Esa venta no existe.');

            $problema = $this->motivoNoAnulable($v, $this->creditosConAbonos(array_filter([$v->id_credito])), $actor, $actor->rol === 'Dueno');
            abort_if($problema !== null, 409, $problema ?? '');

            DB::table('ventas')->where('id_venta', $v->id_venta)->update(['estado' => 'Anulada']);

            // Devolver la mercancía al inventario
            $lineas = DB::table('detalle_venta')->where('id_venta', $v->id_venta)->get();
            foreach ($lineas as $l) {
                DB::table('inventario_calidades')
                    ->where('id_inventario', $l->id_inventario)
                    ->lockForUpdate()
                    ->increment('stock_actual', (int) $l->cantidad_vendida);
            }

            Auditoria::registrar(
                'VENTA_ANULADA',
                $v->id_venta,
                $actor->id_puesto,
                $motivo,
                $actor->id_usuario,
                'ventas',
                ['estado' => 'Confirmada', 'total' => (float) $v->total_venta],
                ['estado' => 'Anulada', 'fiado_cancelado' => (bool) $v->id_credito]
            );

            return $v;
        });

        $mensaje = 'Venta N.º ' . $resultado->id_venta . ' anulada. La mercancía volvió al inventario.';
        if ($resultado->id_credito) {
            $mensaje .= ' El fiado de ' . $resultado->cliente . ' también se canceló.';
        }

        return response()->json(['ok' => true, 'mensaje' => $mensaje]);
    }

    // ¿Por qué NO se puede anular? null = sí se puede.
    private function motivoNoAnulable(object $v, array $conAbonos, $actor, bool $esDueno): ?string
    {
        if ($v->estado === 'Anulada') {
            return 'Esta venta ya está anulada.';
        }
        if (!$esDueno && (int) $v->id_usuario !== (int) $actor->id_usuario) {
            return 'Solo puedes anular tus propias ventas.';
        }
        if ($v->caja !== 'Abierta') {
            return 'La caja de esta venta ya se cerró. Para corregirla pide un ajuste del cierre.';
        }
        if ($v->id_credito && in_array((int) $v->id_credito, $conAbonos, true)) {
            return 'El fiado de esta venta ya tiene abonos, por eso no se puede anular.';
        }

        return null;
    }

    // Fiados que ya recibieron algún abono vigente (no corregido)
    private function creditosConAbonos(array $creditos): array
    {
        if (!$creditos) {
            return [];
        }

        return DB::table('abonos_cartera as a')
            ->whereIn('a.id_credito', $creditos)
            ->whereNotExists(fn ($q) => $q->from('abonos_correcciones as x')->whereColumn('x.id_abono_original', 'a.id_abono'))
            ->distinct()
            ->pluck('a.id_credito')
            ->map(fn ($c) => (int) $c)
            ->all();
    }
}
