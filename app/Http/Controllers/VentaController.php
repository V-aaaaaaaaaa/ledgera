<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use App\Models\Auditoria;
use App\Services\CajaService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;


class VentaController extends Controller
{
    public function index(Request $request, CajaService $caja): View
    {
        $actor = $request->user();

        if (!$caja->abierta($actor)) {
            return view('operativo.ventas-caja-cerrada');
        }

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

        return view('operativo.ventas', compact(
            'catalogo',
            'clientes'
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

            if (!$jornada) {
                throw new HttpResponseException(response()->json([
                    'ok' => false,
                    'mensaje' => 'Debes abrir tu caja antes de registrar ventas.',
                ], 409));
            }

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
}
