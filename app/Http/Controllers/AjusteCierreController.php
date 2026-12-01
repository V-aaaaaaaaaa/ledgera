<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondeJson;
use App\Models\Auditoria;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Ajustes después del cierre (RF-016).
 * - El cierre confirmado NUNCA se modifica: el ajuste es un registro aparte que corrige su cuadre.
 * - El Vendedor solicita sobre SU cierre (queda Pendiente).
 * - El Dueño o el Vendedor encargado (poder "ajustes_cierre") aprueban con su contraseña,
 *   rechazan con motivo, o registran un ajuste directo.
 * Tipos: Correccion_conteo, Egreso_omitido, Correccion_egreso (no pagos a proveedor).
 */
class AjusteCierreController extends Controller
{
    use RespondeJson;

    public const TIPOS = [
        'Correccion_conteo' => 'Corrección del conteo',
        'Egreso_omitido' => 'Gasto que no se registró',
        'Correccion_egreso' => 'Corrección de un gasto',
    ];

    private const MEDIOS = ['Efectivo', 'Nequi', 'Daviplata', 'Bre-B'];
    private const DIAS = 45;          // cierres que se pueden corregir
    private const MAXIMO = 999999999;

    public function index(): View
    {
        return view('operativo.ajustes-cierre');
    }

    public function datos(Request $request): JsonResponse
    {
        $actor = $request->user();
        $puesto = (int) $actor->id_puesto;
        $aprueba = $actor->puede('ajustes_cierre');

        $cierres = DB::table('cierres_caja as c')
            ->join('usuarios as u', 'u.id_usuario', '=', 'c.id_usuario')
            ->leftJoin('cierres_puesto_detalle as d', 'd.id_cierre', '=', 'c.id_cierre')
            ->where('c.id_puesto', $puesto)
            ->where('c.fecha_registro', '>=', now()->subDays(self::DIAS))
            ->when(!$aprueba, fn ($q) => $q->where('c.id_usuario', $actor->id_usuario))   // el vendedor: solo los suyos
            ->orderByDesc('c.id_cierre')
            ->get(['c.id_cierre', 'c.id_jornada', 'c.fecha_registro', 'c.efectivo_esperado', 'c.efectivo_contado',
                   'c.diferencia', 'u.nombre_completo', 'd.id_cierre_puesto']);

        $ids = $cierres->pluck('id_cierre');
        $efectos = $this->efectosAprobados($ids);
        $pendientes = DB::table('ajustes_post_cierre')->whereIn('id_cierre', $ids)->where('estado', 'Pendiente')
            ->pluck('id_ajuste', 'id_cierre');

        $egresos = DB::table('egresos_caja')
            ->whereIn('id_jornada', $cierres->pluck('id_jornada'))
            ->where('categoria', '<>', 'Pago_proveedor')
            ->orderBy('fecha_egreso')
            ->get(['id_egreso', 'id_jornada', 'categoria', 'nota', 'monto', 'medio_pago'])
            ->groupBy('id_jornada');

        return response()->json([
            'ok' => true,
            'puede_aprobar' => $aprueba,
            'cierres' => $cierres->map(function ($c) use ($efectos, $pendientes, $egresos) {
                $e = $efectos[$c->id_cierre] ?? ['esperado' => 0, 'contado' => 0, 'cantidad' => 0];
                $esperado = (float) $c->efectivo_esperado + $e['esperado'];
                $contado = (float) $c->efectivo_contado + $e['contado'];

                return [
                    'id' => $c->id_cierre,
                    'fecha' => Carbon::parse($c->fecha_registro)->format('d/m/Y g:i a'),
                    'persona' => $c->nombre_completo,
                    'puesto' => $c->id_cierre_puesto ? 'N.º ' . $c->id_cierre_puesto : null,
                    'esperado' => (float) $c->efectivo_esperado,
                    'contado' => (float) $c->efectivo_contado,
                    'diferencia' => (float) $c->diferencia,
                    'ajustes' => $e['cantidad'],
                    'esperado_ajustado' => $esperado,
                    'contado_ajustado' => $contado,
                    'diferencia_ajustada' => round($contado - $esperado, 2),
                    'pendiente' => isset($pendientes[$c->id_cierre]),
                    'egresos' => ($egresos[$c->id_jornada] ?? collect())->map(fn ($g) => [
                        'id' => $g->id_egreso,
                        'texto' => ($g->categoria === 'Gasto_urgencia' ? 'Gasto de urgencia' : 'Otros')
                            . ($g->nota ? ' · ' . $g->nota : '') . ' · ' . $g->medio_pago,
                        'monto' => $this->montoVigenteEgreso($g->id_egreso, (float) $g->monto),
                        'efectivo' => $g->medio_pago === 'Efectivo',
                    ])->values(),
                ];
            }),
            'pendientes' => $aprueba ? $this->listaAjustes($puesto, ['Pendiente'], 50) : [],
            'historial' => $this->listaAjustes($puesto, ['Aprobado', 'Rechazado'], 30,
                $aprueba ? null : (int) $actor->id_usuario),
        ]);
    }

    // Solicitar (o, para Dueño/encargado, registrar directo con contraseña)
    public function solicitar(Request $request): JsonResponse
    {
        $actor = $request->user();
        $aprueba = $actor->puede('ajustes_cierre');
        $directo = $aprueba && $request->boolean('directo');

        $v = Validator::make($request->all(), [
            'id_cierre' => ['required', 'integer'],
            'tipo' => ['required', 'in:' . implode(',', array_keys(self::TIPOS))],
            'valor' => ['required', 'numeric', 'min:0', 'max:' . self::MAXIMO],
            'id_egreso' => ['required_if:tipo,Correccion_egreso', 'nullable', 'integer'],
            'medio' => ['required_if:tipo,Egreso_omitido', 'nullable', 'in:' . implode(',', self::MEDIOS)],
            'detalle' => ['required_if:tipo,Egreso_omitido', 'nullable', 'string', 'max:255', 'regex:/^[\pL\pN .,#()\/-]+$/u'],
            'motivo' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN .,#()\/-]+$/u'],
        ], [
            'tipo.*' => 'Elige qué quieres corregir.',
            'valor.required' => 'Escribe el valor.',
            'valor.numeric' => 'Escribe solo números.',
            'valor.min' => 'El valor no puede ser negativo.',
            'valor.max' => 'Ese valor es demasiado alto. Revisa los ceros.',
            'id_egreso.required_if' => 'Elige el gasto que quieres corregir.',
            'medio.required_if' => 'Elige cómo se pagó el gasto.',
            'medio.in' => 'Medio de pago no válido.',
            'detalle.required_if' => 'Escribe en qué se gastó.',
            'detalle.regex' => 'El detalle solo puede tener letras, números y . , # ( ) / -',
            'motivo.required' => 'Escribe por qué se necesita el ajuste.',
            'motivo.regex' => 'El motivo solo puede tener letras, números y . , # ( ) / -',
            '*.max' => 'El texto es muy largo (máximo 255 letras).',
        ]);

        if ($v->fails()) {
            $this->abortar($v->errors()->first(), 400);
        }
        if ($directo) {
            $this->verificarClave($request);
        }

        $tipo = $request->input('tipo');
        $valor = round((float) $request->input('valor'), 2);

        $id = DB::transaction(function () use ($actor, $aprueba, $directo, $request, $tipo, $valor) {
            $cierre = DB::table('cierres_caja')
                ->where('id_cierre', $request->integer('id_cierre'))
                ->where('id_puesto', $actor->id_puesto)
                ->lockForUpdate()
                ->first();

            if (!$cierre) {
                $this->abortar('Ese cierre no existe en tu puesto.', 404);
            }
            if (!$aprueba && (int) $cierre->id_usuario !== (int) $actor->id_usuario) {
                $this->abortar('Solo puedes solicitar ajustes sobre tus propios cierres.', 403);
            }
            if (Carbon::parse($cierre->fecha_registro)->lt(now()->subDays(self::DIAS))) {
                $this->abortar('Ese cierre es muy antiguo para ajustarlo (máximo ' . self::DIAS . ' días).', 409);
            }

            $fila = $this->calcular($cierre, $tipo, $valor, $request);

            try {
                $id = DB::table('ajustes_post_cierre')->insertGetId($fila + [
                    'id_puesto' => $actor->id_puesto,
                    'id_cierre' => $cierre->id_cierre,
                    'tipo' => $tipo,
                    'motivo' => trim($request->input('motivo')),
                    'estado' => $directo ? 'Aprobado' : 'Pendiente',
                    'id_solicitante' => $actor->id_usuario,
                    'id_resolutor' => $directo ? $actor->id_usuario : null,
                    'fecha_resolucion' => $directo ? now() : null,
                ], 'id_ajuste');
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $this->abortar('Ese cierre ya tiene un ajuste esperando aprobación.', 409);
                }
                throw $e;
            }

            Auditoria::registrar(
                $directo ? 'AJUSTE_CIERRE_APROBADO' : 'AJUSTE_CIERRE_SOLICITADO',
                $id,
                $actor->id_puesto,
                self::TIPOS[$tipo] . ' · ' . trim($request->input('motivo')) . ($directo ? ' · ajuste directo' : ''),
                $actor->id_usuario,
                'ajustes_post_cierre',
                ['valor' => $fila['valor_anterior']],
                ['valor' => $fila['valor_nuevo'], 'efecto_esperado' => $fila['efecto_esperado'], 'efecto_contado' => $fila['efecto_contado']]
            );

            return $id;
        });

        return response()->json([
            'ok' => true,
            'mensaje' => $directo ? 'Ajuste registrado y aplicado.' : 'Solicitud enviada. El Dueño o el encargado deben aprobarla.',
            'id' => $id,
        ], 201);
    }

    // Aprobar (con contraseña) o rechazar (con motivo). Solo Dueño o encargado (lo protege la ruta).
    public function resolver(Request $request, int $ajuste): JsonResponse
    {
        $actor = $request->user();
        $aprobar = $request->input('decision') === 'aprobar';

        if ($aprobar) {
            $this->verificarClave($request);
        } else {
            $motivo = trim((string) $request->input('motivo_rechazo'));
            if ($motivo === '' || mb_strlen($motivo) > 255) {
                $this->abortar('Escribe por qué se rechaza (máximo 255 letras).', 400);
            }
        }

        DB::transaction(function () use ($actor, $ajuste, $aprobar, $request) {
            $a = DB::table('ajustes_post_cierre')
                ->where('id_ajuste', $ajuste)
                ->where('id_puesto', $actor->id_puesto)
                ->lockForUpdate()
                ->first();

            if (!$a) {
                $this->abortar('Esa solicitud no existe.', 404);
            }
            if ($a->estado !== 'Pendiente') {
                $this->abortar('Esa solicitud ya fue resuelta. Recarga la pantalla.', 409);
            }
            // El encargado no aprueba sus propias solicitudes (el Dueño sí puede)
            if ((int) $a->id_solicitante === (int) $actor->id_usuario && $actor->rol !== 'Dueno') {
                $this->abortar('Otra persona (el Dueño) debe aprobar tu propia solicitud.', 403);
            }

            DB::table('ajustes_post_cierre')->where('id_ajuste', $a->id_ajuste)->update([
                'estado' => $aprobar ? 'Aprobado' : 'Rechazado',
                'id_resolutor' => $actor->id_usuario,
                'fecha_resolucion' => now(),
                'motivo_rechazo' => $aprobar ? null : trim($request->input('motivo_rechazo')),
            ]);

            Auditoria::registrar(
                $aprobar ? 'AJUSTE_CIERRE_APROBADO' : 'AJUSTE_CIERRE_RECHAZADO',
                $a->id_ajuste,
                $actor->id_puesto,
                self::TIPOS[$a->tipo] . ($aprobar ? '' : ' · Rechazo: ' . trim($request->input('motivo_rechazo'))),
                $actor->id_usuario,
                'ajustes_post_cierre',
                ['estado' => 'Pendiente'],
                ['estado' => $aprobar ? 'Aprobado' : 'Rechazado']
            );
        });

        return response()->json(['ok' => true, 'mensaje' => $aprobar ? 'Ajuste aprobado.' : 'Ajuste rechazado.']);
    }

    // ---------------------------------------------------------------

    // Calcula valor anterior y efectos sobre el cuadre según el tipo de ajuste
    private function calcular(object $cierre, string $tipo, float $valor, Request $request): array
    {
        $e = $this->efectosAprobados(collect([$cierre->id_cierre]))[$cierre->id_cierre] ?? ['esperado' => 0, 'contado' => 0];

        if ($tipo === 'Correccion_conteo') {
            $anterior = round((float) $cierre->efectivo_contado + $e['contado'], 2);
            if ($valor === $anterior) {
                $this->abortar('Ese es el mismo valor que ya tiene el cierre.', 400);
            }

            return ['valor_anterior' => $anterior, 'valor_nuevo' => $valor, 'efecto_esperado' => 0,
                'efecto_contado' => round($valor - $anterior, 2), 'id_egreso' => null, 'medio_pago' => null, 'detalle' => null];
        }

        if ($tipo === 'Egreso_omitido') {
            if ($valor <= 0) {
                $this->abortar('El gasto debe ser mayor que cero.', 400);
            }
            $medio = $request->input('medio');

            return ['valor_anterior' => 0, 'valor_nuevo' => $valor,
                'efecto_esperado' => $medio === 'Efectivo' ? -$valor : 0,     // solo el efectivo afecta el cajón
                'efecto_contado' => 0, 'id_egreso' => null, 'medio_pago' => $medio,
                'detalle' => trim($request->input('detalle'))];
        }

        // Correccion_egreso: el gasto debe ser de esa misma caja y no un pago a proveedor
        $egreso = DB::table('egresos_caja')
            ->where('id_egreso', $request->integer('id_egreso'))
            ->where('id_jornada', $cierre->id_jornada)
            ->first();

        if (!$egreso) {
            $this->abortar('Ese gasto no pertenece a este cierre.', 404);
        }
        if ($egreso->categoria === 'Pago_proveedor') {
            $this->abortar('Los pagos a proveedores no se corrigen aquí.', 400);
        }

        $anterior = $this->montoVigenteEgreso($egreso->id_egreso, (float) $egreso->monto);
        if ($valor === $anterior) {
            $this->abortar('Ese es el mismo monto que ya tiene el gasto.', 400);
        }

        return ['valor_anterior' => $anterior, 'valor_nuevo' => $valor,
            'efecto_esperado' => $egreso->medio_pago === 'Efectivo' ? round($anterior - $valor, 2) : 0,
            'efecto_contado' => 0, 'id_egreso' => $egreso->id_egreso, 'medio_pago' => null, 'detalle' => null];
    }

    // Suma de los efectos de los ajustes APROBADOS por cierre
    private function efectosAprobados($ids): array
    {
        if (count($ids) === 0) {
            return [];
        }

        return DB::table('ajustes_post_cierre')
            ->whereIn('id_cierre', $ids)
            ->where('estado', 'Aprobado')
            ->groupBy('id_cierre')
            ->selectRaw('id_cierre, SUM(efecto_esperado) AS esperado, SUM(efecto_contado) AS contado, COUNT(*) AS cantidad')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->id_cierre => [
                'esperado' => (float) $r->esperado, 'contado' => (float) $r->contado, 'cantidad' => (int) $r->cantidad,
            ]])
            ->all();
    }

    // Monto actual de un gasto, contando correcciones aprobadas anteriores
    private function montoVigenteEgreso(int $idEgreso, float $original): float
    {
        $ultimo = DB::table('ajustes_post_cierre')
            ->where('id_egreso', $idEgreso)
            ->where('estado', 'Aprobado')
            ->orderByDesc('id_ajuste')
            ->value('valor_nuevo');

        return $ultimo === null ? $original : (float) $ultimo;
    }

    private function listaAjustes(int $puesto, array $estados, int $limite, ?int $soloDe = null): array
    {
        return DB::table('ajustes_post_cierre as a')
            ->join('cierres_caja as c', 'c.id_cierre', '=', 'a.id_cierre')
            ->join('usuarios as s', 's.id_usuario', '=', 'a.id_solicitante')
            ->join('usuarios as dc', 'dc.id_usuario', '=', 'c.id_usuario')
            ->leftJoin('usuarios as r', 'r.id_usuario', '=', 'a.id_resolutor')
            ->leftJoin('egresos_caja as e', 'e.id_egreso', '=', 'a.id_egreso')
            ->where('a.id_puesto', $puesto)
            ->whereIn('a.estado', $estados)
            ->when($soloDe, fn ($q) => $q->where(fn ($w) => $w->where('a.id_solicitante', $soloDe)->orWhere('c.id_usuario', $soloDe)))
            ->orderByDesc('a.id_ajuste')
            ->limit($limite)
            ->get(['a.*', 'c.fecha_registro as fecha_cierre', 's.nombre_completo as solicitante',
                   'dc.nombre_completo as duenio_cierre', 'r.nombre_completo as resolutor', 'e.nota as nota_egreso'])
            ->map(fn ($a) => [
                'id' => $a->id_ajuste,
                'tipo' => self::TIPOS[$a->tipo],
                'cierre' => 'Caja de ' . $a->duenio_cierre . ' · ' . Carbon::parse($a->fecha_cierre)->format('d/m/Y g:i a'),
                'detalle' => match ($a->tipo) {
                    'Correccion_conteo' => 'Contado: $' . number_format($a->valor_anterior, 0, ',', '.') . ' → $' . number_format($a->valor_nuevo, 0, ',', '.'),
                    'Egreso_omitido' => $a->detalle . ' · $' . number_format($a->valor_nuevo, 0, ',', '.') . ' (' . $a->medio_pago . ')',
                    default => ($a->nota_egreso ?: 'Gasto') . ': $' . number_format($a->valor_anterior, 0, ',', '.') . ' → $' . number_format($a->valor_nuevo, 0, ',', '.'),
                },
                'efecto' => (float) ($a->efecto_contado - $a->efecto_esperado),   // cuánto cambia la diferencia del cierre
                'motivo' => $a->motivo,
                'estado' => $a->estado,
                'solicitante' => $a->solicitante,
                'fecha' => Carbon::parse($a->fecha_solicitud)->format('d/m/Y g:i a'),
                'resolutor' => $a->resolutor,
                'motivo_rechazo' => $a->motivo_rechazo,
            ])
            ->all();
    }

    // Re-autenticación (RF-016): quien aprueba confirma con su contraseña
    private function verificarClave(Request $request): void
    {
        $clave = (string) $request->input('clave');

        if ($clave === '' || !Hash::check($clave, $request->user()->password_hash)) {
            $this->abortar('La contraseña no es correcta.', 422);
        }
    }
}
