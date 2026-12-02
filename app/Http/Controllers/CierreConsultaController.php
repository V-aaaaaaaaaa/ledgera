<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CierreConsultaController extends Controller
{
    public function resumen(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->rol === 'Dueno' && $actor->id_puesto, 403);

        $filtros = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'responsable' => ['nullable', 'integer', 'min:1'],
        ]);
        $fecha = $filtros['fecha'] ?? now()->toDateString();
        $responsable = $filtros['responsable'] ?? null;

        $responsables = DB::table('jornadas_caja as j')
            ->join('usuarios as u', 'u.id_usuario', '=', 'j.id_usuario_apertura')
            ->where('j.id_puesto', $actor->id_puesto)
            ->select('u.id_usuario as id', 'u.nombre_completo as nombre')
            ->distinct()->orderBy('u.nombre_completo')->get();

        $jornadas = DB::table('jornadas_caja as j')
            ->join('usuarios as u', 'u.id_usuario', '=', 'j.id_usuario_apertura')
            ->join('v_efectivo_jornada as v', function ($join) {
                $join->on('v.id_jornada', '=', 'j.id_jornada')
                    ->on('v.id_puesto', '=', 'j.id_puesto');
            })
            ->leftJoin('cierres_caja as c', function ($join) {
                $join->on('c.id_jornada', '=', 'j.id_jornada')
                    ->on('c.id_puesto', '=', 'j.id_puesto');
            })
            ->where('j.id_puesto', $actor->id_puesto)
            ->where('j.fecha_operativa', $fecha)
            ->when($responsable !== null, fn ($q) => $q->where('j.id_usuario_apertura', $responsable))
            ->orderByDesc('j.fecha_apertura')
            ->select('j.id_jornada', 'j.estado', 'j.fecha_apertura', 'u.nombre_completo as persona',
                'v.ventas_efectivo', 'v.ventas_digital', 'v.ventas_credito',
                'v.abonos_efectivo', 'v.abonos_digital', 'v.reversiones_efectivo',
                'v.egresos_efectivo', 'v.egresos_digital',
                'c.efectivo_contado as contado', 'c.diferencia')
            ->selectRaw('COALESCE(c.efectivo_esperado, v.efectivo_esperado) AS esperado')
            ->get();

        // Solo lectura. Los filtros nunca alteran el cierre definitivo del puesto.
        $suma = fn ($campo) => round((float) $jornadas->sum($campo), 2);
        return response()->json([
            'ok' => true,
            'fecha' => $fecha,
            'responsables' => $responsables,
            'jornadas' => $jornadas,
            'ventas' => [
                'efectivo' => $suma('ventas_efectivo'),
                'digital' => $suma('ventas_digital'),
                'fiado' => $suma('ventas_credito'),
            ],
        ]);
    }
}
