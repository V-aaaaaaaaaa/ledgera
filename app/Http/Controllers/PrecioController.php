<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondeJson;
use App\Models\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Precio del día (RF-007). Dueño y Vendedor.
 * Se cambia en cualquier momento de la jornada, sin entrada de mercancía.
 * Es el precio que se sugiere al vender (el vendedor puede negociar otro en una venta).
 * No altera ventas ya registradas. Cada cambio queda en la auditoría con el valor anterior.
 */
class PrecioController extends Controller
{
    use RespondeJson;

    private const MAXIMO = 100000000;

    public function actualizar(Request $request, int $inventario): JsonResponse
    {
        $actor = $request->user();

        $v = Validator::make($request->all(), [
            'precio' => ['required', 'integer', 'min:1', 'max:' . self::MAXIMO],
        ], [
            'precio.required' => 'Escribe el precio.',
            'precio.integer' => 'El precio debe ser un número sin decimales.',
            'precio.min' => 'El precio debe ser mayor que cero.',
            'precio.max' => 'Ese precio es demasiado alto. Revisa los ceros.',
        ]);

        if ($v->fails()) {
            $this->abortar($v->errors()->first(), 400);
        }

        $nuevo = (int) $request->input('precio');

        $r = DB::transaction(function () use ($actor, $inventario, $nuevo) {
            // Bloquea la presentación y verifica que sea del puesto de quien cambia el precio
            $inv = DB::table('inventario_calidades as i')
                ->join('tipos_producto as t', 't.id_tipo', '=', 'i.id_tipo')
                ->join('productos as p', 'p.id_producto', '=', 't.id_producto')
                ->where('i.id_inventario', $inventario)
                ->where('p.id_puesto', $actor->id_puesto)
                ->lockForUpdate()
                ->first(['i.id_inventario', 'i.precio_venta_diario', 'p.nombre_producto', 't.nombre_tipo', 'i.unidad_comercial']);

            if (!$inv) {
                $this->abortar('Ese producto no existe en tu puesto.', 404);
            }

            $anterior = (int) $inv->precio_venta_diario;
            $nombre = "{$inv->nombre_producto} {$inv->nombre_tipo} ({$inv->unidad_comercial})";

            if ($anterior !== $nuevo) {
                DB::table('inventario_calidades')
                    ->where('id_inventario', $inv->id_inventario)
                    ->update(['precio_venta_diario' => $nuevo]);

                Auditoria::registrar(
                    'PRECIO_ACTUALIZADO',
                    $inv->id_inventario,
                    $actor->id_puesto,
                    $nombre . ': $' . number_format($anterior, 0, ',', '.') . ' → $' . number_format($nuevo, 0, ',', '.'),
                    $actor->id_usuario,
                    'inventario_calidades',
                    ['precio' => $anterior],
                    ['precio' => $nuevo]
                );
            }

            return ['anterior' => $anterior, 'nombre' => $nombre];
        });

        return response()->json([
            'ok' => true,
            'precio' => $nuevo,
            'mensaje' => $r['anterior'] === $nuevo
                ? 'El precio no cambió.'
                : "Precio de {$r['nombre']} actualizado.",
        ]);
    }
}
