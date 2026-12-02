<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondeJson;
use App\Models\Auditoria;
use App\Models\Proveedor;
use App\Support\Cifrado;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Proveedores del puesto.
 * - El Dueño los crea, edita y activa/desactiva.
 * - El Vendedor solo consulta los activos (los necesita al registrar facturas de compra).
 * Cada consulta se filtra por el puesto de quien está en sesión: nadie ve proveedores de otro puesto.
 */
class ProveedorController extends Controller
{
    use RespondeJson;

    private const MAX_FACTURAS = 200;   // las más recientes; lo anterior está en Exportaciones

    // Pantalla de gestión (solo Dueño: lo protege la ruta)
    public function index(): View
    {
        return view('operativo.proveedores');
    }

    // Lista del puesto. El Vendedor solo recibe los activos.
    public function datos(Request $request): JsonResponse
    {
        $actor = $request->user();

        $consulta = Proveedor::where('id_puesto', $actor->id_puesto);

        // Quien no gestiona proveedores (Vendedor normal) solo ve los activos
        if (!$actor->puede('gestionar_proveedores')) {
            $consulta->where('estado', 'Activo');
        }

        // Cuánto se le debe a cada uno (solo para quien gestiona proveedores)
        $deudas = $actor->puede('gestionar_proveedores')
            ? DB::table('v_entradas_saldo')
                ->where('id_puesto', $actor->id_puesto)
                ->where('saldo_pendiente', '>', 0)
                ->groupBy('id_proveedor')
                ->selectRaw('id_proveedor, SUM(saldo_pendiente) AS debe, COUNT(*) AS facturas')
                ->get()->keyBy('id_proveedor')
            : collect();

        $proveedores = $consulta
            ->orderBy('estado')                 // Activos primero
            ->orderBy('nombre_razon_social')
            ->get()
            ->map(fn (Proveedor $p) => $p->paraPantalla() + [
                'debe' => (float) ($deudas[$p->id_proveedor]->debe ?? 0),
                'facturas_pendientes' => (int) ($deudas[$p->id_proveedor]->facturas ?? 0),
            ]);

        return response()->json([
            'ok' => true,
            'proveedores' => $proveedores,
            'puede_desactivar' => $actor->rol === 'Dueno',   // nunca se delega
        ]);
    }

    // Cuenta con el proveedor: facturas (pagadas y por pagar), qué se recibió y cada pago hecho.
    public function cuenta(Request $request, Proveedor $proveedor): JsonResponse
    {
        if ((int) $proveedor->id_puesto !== (int) $request->user()->id_puesto) {
            $this->abortar('Ese proveedor no existe.', 404);
        }

        $facturas = DB::table('v_entradas_saldo as s')
            ->join('entradas_mercancia as e', 'e.id_entrada', '=', 's.id_entrada')
            ->join('usuarios as u', 'u.id_usuario', '=', 'e.id_usuario')
            ->where('s.id_proveedor', $proveedor->id_proveedor)
            ->orderByDesc('e.fecha_entrada')
            ->orderByDesc('e.id_entrada')
            ->limit(self::MAX_FACTURAS)
            ->get(['s.id_entrada', 'e.documento_soporte', 'e.fecha_entrada', 'u.nombre_completo',
                   's.valor_acordado', 's.pagado', 's.saldo_pendiente', 's.estado_pago']);

        $ids = $facturas->pluck('id_entrada');

        // Qué llegó en cada factura
        $productos = DB::table('detalle_entrada as d')
            ->join('inventario_calidades as i', 'i.id_inventario', '=', 'd.id_inventario')
            ->join('tipos_producto as t', 't.id_tipo', '=', 'i.id_tipo')
            ->join('productos as p', 'p.id_producto', '=', 't.id_producto')
            ->whereIn('d.id_entrada', $ids)
            ->orderBy('d.id_detalle_entrada')
            ->get(['d.id_entrada', 'p.nombre_producto', 't.nombre_tipo', 'i.unidad_comercial',
                   'd.cantidad_recibida', 'd.costo_unitario', 'd.subtotal'])
            ->groupBy('id_entrada');

        // Cada pago (un pago puede repartirse entre varias facturas)
        $pagos = DB::table('pagos_proveedor_detalle as pd')
            ->join('egresos_caja as g', 'g.id_egreso', '=', 'pd.id_egreso')
            ->join('usuarios as u', 'u.id_usuario', '=', 'g.id_usuario')
            ->whereIn('pd.id_entrada', $ids)
            ->orderBy('g.fecha_egreso')
            ->get(['pd.id_entrada', 'pd.id_egreso', 'pd.monto_aplicado', 'g.fecha_egreso', 'g.medio_pago',
                   'g.nota', 'u.nombre_completo'])
            ->groupBy('id_entrada');

        $fecha = fn ($f) => date('d/m/Y g:i a', strtotime($f));

        return response()->json([
            'ok' => true,
            'proveedor' => $proveedor->paraPantalla(),
            'resumen' => [
                'comprado' => (float) $facturas->sum('valor_acordado'),
                'pagado' => (float) $facturas->sum('pagado'),
                'debe' => (float) $facturas->sum('saldo_pendiente'),
                'facturas' => $facturas->count(),
                'por_pagar' => $facturas->where('saldo_pendiente', '>', 0)->count(),
                'recortado' => $facturas->count() >= self::MAX_FACTURAS,
            ],
            'facturas' => $facturas->map(fn ($f) => [
                'id' => $f->id_entrada,
                'documento' => $f->documento_soporte,
                'fecha' => $fecha($f->fecha_entrada),
                'registro' => $f->nombre_completo,
                'valor' => (float) $f->valor_acordado,
                'pagado' => (float) $f->pagado,
                'saldo' => (float) $f->saldo_pendiente,
                'estado' => $f->estado_pago,
                'productos' => ($productos[$f->id_entrada] ?? collect())->map(fn ($d) => [
                    'nombre' => $d->nombre_producto . ' ' . $d->nombre_tipo
                        . ($d->unidad_comercial !== 'Por definir' ? ' · ' . $d->unidad_comercial : ''),
                    'cantidad' => (int) $d->cantidad_recibida,
                    'costo' => (float) $d->costo_unitario,
                    'subtotal' => (float) $d->subtotal,
                ])->values(),
                'pagos' => ($pagos[$f->id_entrada] ?? collect())->map(fn ($g) => [
                    'recibo' => $g->id_egreso,
                    'fecha' => $fecha($g->fecha_egreso),
                    'monto' => (float) $g->monto_aplicado,
                    'medio' => $g->medio_pago,
                    'quien' => $g->nombre_completo,
                    'nota' => $g->nota,
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
    $actor = $request->user();
    $datos = $this->validar($request);

    if (!$request->boolean('consentimiento')) {
        $this->abortar(
            'Confirma que el proveedor autorizó el tratamiento de sus datos.',
            400
        );
    }

    $proveedor = DB::transaction(function () use ($actor, $datos) {

        $p = (new Proveedor())->forceFill([
            'id_puesto' => $actor->id_puesto,
            'nombre_razon_social' => $datos['nombre'],
            'telefono' => $datos['telefono'] ?? null,
            'contacto_principal' => $datos['contacto'] ?? null,
            'estado' => 'Activo',
            'consentimiento_datos' => now(),
        ]);

        $this->guardar($p);

        Auditoria::registrar(
            'PROVEEDOR_CREADO',
            $p->id_proveedor,
            $p->id_puesto,
            $p->nombre_razon_social,
            null,
            'proveedores',
            null,
            $this->datosAuditoria($p)
        );

        return $p;
    });

    return response()->json([
        'ok' => true,
        'mensaje' => 'Proveedor registrado.',
        'proveedor' => $proveedor->paraPantalla(),
    ], 201);
}
    public function update(Request $request, Proveedor $proveedor): JsonResponse
    {
        $datos = $this->validar($request);

        DB::transaction(function () use ($request, $proveedor, $datos) {
            $p = $this->delPuesto($request, $proveedor);

            // Proveedores viejos sin autorización: se pide al editarlos
            if ($p->consentimiento_datos === null && !$request->boolean('consentimiento')) {
                $this->abortar('Confirma que el proveedor autorizó el tratamiento de sus datos.', 400);
            }

            $anterior = $this->datosAuditoria($p);

            $p->forceFill([
                'nombre_razon_social' => $datos['nombre'],
                'telefono' => $datos['telefono'] ?? null,
                'contacto_principal' => $datos['contacto'] ?? null,
                'consentimiento_datos' => $p->consentimiento_datos ?? now(),
            ]);

            $this->guardar($p);

            Auditoria::registrar(
                'PROVEEDOR_EDITADO',
                $p->id_proveedor,
                $p->id_puesto,
                $p->nombre_razon_social,
                null,
                'proveedores',
                $anterior,
                $this->datosAuditoria($p)
            );
        });

        return response()->json(['ok' => true, 'mensaje' => 'Cambios guardados.']);
    }

    // Activar o desactivar (nunca se borra)
    public function cambiarEstado(Request $request, Proveedor $proveedor): JsonResponse
    {
        $validador = Validator::make($request->all(), ['activo' => ['required', 'boolean']]);

        if ($validador->fails()) {
            $this->abortar('Estado no válido.', 400);
        }

        $activar = $request->boolean('activo');

        DB::transaction(function () use ($request, $proveedor, $activar) {
            $p = $this->delPuesto($request, $proveedor);

            $anterior = $p->estado;
            $p->estado = $activar ? 'Activo' : 'Inactivo';
            $p->save();

            Auditoria::registrar(
                $activar ? 'PROVEEDOR_ACTIVADO' : 'PROVEEDOR_DESACTIVADO',
                $p->id_proveedor,
                $p->id_puesto,
                $p->nombre_razon_social,
                null,
                'proveedores',
                ['estado' => $anterior],
                ['estado' => $p->estado]
            );
        });

        return response()->json([
            'ok' => true,
            'mensaje' => $activar ? 'Proveedor activado.' : 'Proveedor desactivado.',
        ]);
    }

    // ---------------------------------------------------------------

    // Bloquea la fila y verifica que el proveedor sea del puesto de quien hace la petición.
    // Si es de otro puesto responde "no existe" (no se revela que existe).
    private function delPuesto(Request $request, Proveedor $proveedor): Proveedor
    {
        $p = Proveedor::lockForUpdate()->find($proveedor->id_proveedor);

        if (!$p || (int) $p->id_puesto !== (int) $request->user()->id_puesto) {
            $this->abortar('Ese proveedor no existe.', 404);
        }

        return $p;
    }

    private function validar(Request $request): array
    {
        $validador = Validator::make($request->all(), [
            'nombre' => ['required', 'string', 'max:150', 'regex:/^[\pL\pN .,&#-]+$/u'],
            'telefono' => ['nullable', 'regex:/^[0-9]{7,10}$/'],
            'contacto' => ['nullable', 'string', 'max:100', 'regex:/^[\pL ]+$/u'],
        ], [
            'nombre.required' => 'Escribe el nombre del proveedor.',
            'nombre.max' => 'El nombre es muy largo (máximo 150 letras).',
            'nombre.regex' => 'El nombre solo puede tener letras, números, espacios y . , - & #',
            'contacto.regex' => 'El contacto solo puede tener letras y espacios.',
            'telefono.regex' => 'El teléfono debe tener solo números (7 a 10 dígitos).',
            'contacto.max' => 'El contacto es muy largo (máximo 100 letras).',
        ]);

        if ($validador->fails()) {
            $this->abortar($validador->errors()->first(), 400);
        }

        $datos = $validador->validated();
        $datos['nombre'] = trim($datos['nombre']);

        return $datos;
    }

    // El nombre no se puede repetir dentro del mismo puesto (lo garantiza la BD)
    private function guardar(Proveedor $p): void
    {
        try {
            $p->save();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->abortar('Ya tienes un proveedor con ese nombre.', 409);
            }
            throw $e;
        }
    }

    private function datosAuditoria(Proveedor $p): array
    {
        // El teléfono queda enmascarado: la auditoría no guarda datos personales completos
        return $p->only(['nombre_razon_social', 'contacto_principal', 'estado'])
            + ['telefono' => Cifrado::enmascarar($p->telefono)];
    }
}
