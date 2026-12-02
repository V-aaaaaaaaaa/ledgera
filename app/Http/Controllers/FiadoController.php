<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use App\Models\Auditoria;
use App\Services\CajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Support\Cifrado;

class FiadoController extends Controller
{
    // =====================================================
    // CONSULTAR FIADOS PENDIENTES
    // =====================================================

    public function index(Request $request): View
    {
        $actor = $request->user();

        abort_unless($actor->id_puesto, 403);

        $fiados = DB::table('v_creditos_saldo as s')
            ->join('clientes as c', function ($join) {
                $join->on('s.id_cliente', '=', 'c.id_cliente')
                    ->on('s.id_puesto', '=', 'c.id_puesto');
            })
            ->where('s.id_puesto', $actor->id_puesto)
            ->whereRaw(
                's.estado_credito COLLATE utf8mb4_unicode_ci = ?',
                ['Pendiente']
            )
            ->select(
                's.id_credito',
                's.id_venta',
                's.id_cliente',
                'c.nombre_completo',
                'c.telefono',
                's.monto_original',
                's.saldo_pendiente',
                's.fecha_vencimiento',
                's.plazo_dias',
                's.estado_credito'
            )
            ->orderBy('c.nombre_completo')
            ->orderBy('s.fecha_vencimiento')
            ->get()
            ->map(function ($fiado) {
                $fiado->telefono = Cifrado::descifrar($fiado->telefono);

                return $fiado;
            });

        // =====================================================
        // HISTORIAL DE ABONOS
        // =====================================================

        $busquedaHistorial = $request->query('cliente_historial', '');

        $busquedaHistorial = is_string($busquedaHistorial)
            ? trim($busquedaHistorial)
            : '';

        $historial = DB::table('abonos_cartera as a')

            ->join('creditos_cliente as cr', function ($join) {
                $join->on('a.id_credito', '=', 'cr.id_credito')
                    ->on('a.id_puesto', '=', 'cr.id_puesto');
            })

            ->join('ventas as v', function ($join) {
                $join->on('cr.id_venta', '=', 'v.id_venta')
                    ->on('cr.id_puesto', '=', 'v.id_puesto');
            })

            ->join('clientes as c', function ($join) {
                $join->on('v.id_cliente', '=', 'c.id_cliente')
                    ->on('v.id_puesto', '=', 'c.id_puesto');
            })

            ->join(
                'usuarios as u',
                'a.id_usuario',
                '=',
                'u.id_usuario'
            )

            ->where('a.id_puesto', $actor->id_puesto)

            ->when($busquedaHistorial !== '', function ($query) use ($busquedaHistorial) {

                $query->where(
                    'c.nombre_completo',
                    'like',
                    '%' . $busquedaHistorial . '%'
                );
            })

            ->select(
                'a.id_abono',
                'a.id_credito',
                'a.monto_recibido',
                'a.monto_aplicado',
                'a.medio_pago',
                'a.fecha_abono',
                'c.nombre_completo as cliente',
                'u.nombre_completo as responsable'
            )

            ->selectRaw('
        EXISTS (
            SELECT 1
            FROM abonos_correcciones as x
            WHERE x.id_abono_original = a.id_abono
        ) AS corregido
    ')

            ->orderByDesc('a.id_abono')

            ->simplePaginate(10, ['*'], 'historial')

            ->withQueryString()

            ->fragment('historialAbonos');

        // Para avisar antes de abonar si la caja está cerrada
        $cajaAbierta = (bool) app(CajaService::class)->abierta($actor);

        return view('operativo.fiados', compact(
            'fiados',
            'historial',
            'busquedaHistorial',
            'cajaAbierta'
        ));
    }

    // =====================================================
    // REGISTRAR ABONO — RF-012
    // =====================================================

    public function store(
        Request $request,
        CajaService $caja,
        int $credito
    ): JsonResponse {

        $actor = $request->user();

        abort_unless($actor->id_puesto, 403);

        // 1. Validar los datos recibidos.
        // El importe llega expresado en centavos.

        $datos = $request->validate([

            'monto_recibido' => [
                'required',
                'integer',
                'min:1',
                'max:999999999999'
            ],

            'medio_pago' => [
                'required',
                'in:Efectivo,Nequi,Daviplata,Bre-B'
            ],

        ]);

        $recibido = (int) $datos['monto_recibido'];

        // Convertir centavos a decimal para MySQL.

        $pesos = static fn(int $centavos): string =>
        sprintf(
            '%d.%02d',
            intdiv($centavos, 100),
            $centavos % 100
        );

        // 2. Ejecutar la operación financiera.

        $resultado = DB::transaction(function () use (
            $actor,
            $caja,
            $credito,
            $datos,
            $recibido,
            $pesos
        ) {

            // 3. Bloquear puesto y verificar caja abierta.

            $caja->bloquearPuesto($actor);

            $jornada = $caja->abierta($actor, true);

            if (!$jornada) {

                throw ValidationException::withMessages([
                    'caja' => 'Debes abrir tu caja antes de registrar abonos.'
                ]);
            }

            // 4. Verificar y bloquear el crédito.

            $registro = DB::table('creditos_cliente')
                ->where('id_credito', $credito)
                ->where('id_puesto', $actor->id_puesto)
                ->lockForUpdate()
                ->first();

            abort_unless($registro, 404);

            // 5. Consultar el saldo real del fiado.

            $fiado = DB::table('v_creditos_saldo')
                ->where('id_credito', $credito)
                ->where('id_puesto', $actor->id_puesto)
                ->first();

            if (
                !$fiado ||
                $fiado->estado_credito !== 'Pendiente'
            ) {

                throw ValidationException::withMessages([
                    'credito' => 'Este fiado no tiene un saldo pendiente disponible.'
                ]);
            }

            // Convertir el saldo decimal a centavos.

            $partes = explode(
                '.',
                (string) $fiado->saldo_pendiente,
                2
            );

            $saldo = (int) $partes[0] * 100
                + (int) str_pad($partes[1] ?? '', 2, '0');

            // 6. Calcular los valores del abono.

            if ($recibido > $saldo) {

                throw ValidationException::withMessages([
                    'monto_recibido' =>
                    'El abono no puede superar el saldo pendiente.'
                ]);
            }

            $aplicado = $recibido;

            $nuevoSaldo = $saldo - $aplicado;
            // 7. Registrar el abono.

            $idAbono = DB::table('abonos_cartera')
                ->insertGetId([

                    'id_puesto' => $actor->id_puesto,

                    'id_jornada' => $jornada->id_jornada,

                    'id_credito' => $credito,

                    'id_usuario' => $actor->id_usuario,

                    'medio_pago' => $datos['medio_pago'],

                    'monto_recibido' => $pesos($recibido),

                    'monto_aplicado' => $pesos($aplicado),

                    'fecha_abono' => now(),

                ], 'id_abono');

            // 8. Registrar auditoría.

            Auditoria::registrar(

                'ABONO_REGISTRADO',

                $idAbono,

                $actor->id_puesto,

                'Registro de abono a fiado',

                $actor->id_usuario,

                'abonos_cartera',

                null,

                [
                    'id_credito' => $credito,
                    'medio_pago' => $datos['medio_pago'],
                    'monto_recibido' => $pesos($recibido),
                    'monto_aplicado' => $pesos($aplicado),
                    'saldo_anterior' => $pesos($saldo),
                    'saldo_nuevo' => $pesos($nuevoSaldo),
                ]

            );

            return [

                'id_abono' => $idAbono,

                'id_credito' => $credito,

                'monto_recibido' => $pesos($recibido),

                'monto_aplicado' => $pesos($aplicado),


                'saldo_pendiente' => $pesos($nuevoSaldo),

                'estado_credito' => $nuevoSaldo === 0
                    ? 'Pagado'
                    : 'Pendiente',

            ];
        });

        // 9. Responder al navegador.

        return response()->json([

            'ok' => true,

            'mensaje' => 'Abono registrado correctamente.',

            'abono' => $resultado,

        ], 201);
    }
}
