<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Registro de acciones sobre cuentas, puestos y accesos (tabla `auditoria`).
 * Uso desde cualquier controlador: Auditoria::registrar('USUARIO_CREADO', $idAfectado, $idPuesto, 'detalle');
 */
class Auditoria extends Model
{
    protected $table = 'auditoria';
    protected $primaryKey = 'id_auditoria';
    public $timestamps = false;

    protected $casts = [
    'valor_anterior' => 'array',
    'valor_nuevo'    => 'array',
    'fecha'          => 'datetime',
];

    // Código guardado en la BD => texto que ve el Administrador
    public const ACCIONES = [
        'INGRESO' => 'Inició sesión',
        'LOGIN_FALLIDO' => 'Intento de ingreso fallido',
        'LOGIN_RECHAZADO' => 'Ingreso rechazado',
        'CUENTA_BLOQUEADA' => 'Cuenta bloqueada por intentos fallidos',
        'CLAVE_CAMBIADA' => 'Cambió su propia clave',
        'CLAVE_RESTABLECIDA' => 'Restableció la clave de una cuenta',
        'USUARIO_CREADO' => 'Creó una cuenta',
        'USUARIO_EDITADO' => 'Editó una cuenta',
        'USUARIO_ACTIVADO' => 'Activó una cuenta',
        'USUARIO_DESACTIVADO' => 'Desactivó una cuenta',
        'PUESTO_CREADO' => 'Creó un puesto',
        'PUESTO_EDITADO' => 'Editó un puesto',
        'PUESTO_ACTIVADO' => 'Activó un puesto',
        'PUESTO_DESACTIVADO' => 'Desactivó un puesto',
        'PUESTO_DUENO_CAMBIADO' => 'Cambió el Dueño de un puesto',
        'INCIDENCIA_REPORTADA' => 'Reportó un problema',
        'INCIDENCIA_ACTUALIZADA' => 'Actualizó una incidencia',
        'PROVEEDOR_CREADO' => 'Registró un proveedor',
        'PROVEEDOR_EDITADO' => 'Editó un proveedor',
        'PROVEEDOR_ACTIVADO' => 'Activó un proveedor',
        'PROVEEDOR_DESACTIVADO' => 'Desactivó un proveedor',
        'CAJA_ABIERTA' => 'Abrió la caja',
        'CAJA_MONTO_CORREGIDO' => 'Corrigió el efectivo inicial de la caja',
        'CAJA_CERRADA' => 'Cerró la caja',
        'EGRESO_REGISTRADO' => 'Registró un egreso',
        'ENCARGADO_ACTIVADO' => 'Nombró a un vendedor como encargado',
        'ENCARGADO_QUITADO' => 'Le quitó el encargo a un vendedor',
        'PRODUCTO_CREADO' => 'Registró un producto',
        'PRODUCTO_EDITADO' => 'Cambió el nombre de un producto',
        'PRODUCTO_ACTIVADO' => 'Activó un producto',
        'PRODUCTO_DESACTIVADO' => 'Desactivó un producto',
        'CLIENTE_CREADO' => 'Registró un cliente',
        'CLIENTE_EDITADO' => 'Editó un cliente',
        'CLIENTE_ACTIVADO' => 'Activó un cliente',
        'CLIENTE_DESACTIVADO' => 'Desactivó un cliente',
        'CALIDAD_CREADA' => 'Registró un tipo de producto',
        'TIPO_CREADO' => 'Registró un tipo de producto',
        'PRESENTACION_CREADA' => 'Registró una presentación de producto',
        'AJUSTE_INVENTARIO' => 'Ajustó el inventario',
        'VENTA_REGISTRADA' => 'Registró una venta',
        'VENTA_ANULADA' => 'Anuló una venta',
        'ABONO_REGISTRADO' => 'Registró un abono de fiado',
        'PRECIO_ACTUALIZADO' => 'Cambió un precio de venta',
        'CIERRE_PUESTO' => 'Hizo el cierre del puesto',
        'EXPORTACION_GENERADA' => 'Descargó un reporte',
        'AJUSTE_CIERRE_SOLICITADO' => 'Pidió un ajuste a un cierre de caja',
        'AJUSTE_CIERRE_APROBADO' => 'Aprobó un ajuste a un cierre de caja',
        'AJUSTE_CIERRE_RECHAZADO' => 'Rechazó un ajuste a un cierre de caja',
        'UMBRAL_CAMBIADO' => 'Cambió el límite de descuadre de caja',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function afectado(): BelongsTo
{
    return $this->belongsTo(
        Usuario::class, 'id_entidad', 'id_usuario'
    );
}

    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'id_puesto', 'id_puesto');
    }

    // Fila lista para mostrar (hay que cargar antes actor, afectado y puesto)
    public function paraPantalla(): array
    {
        return [
            'fecha' => $this->fecha
            ?->timezone('America/Bogota')
            ->format('Y-m-d H:i:s'),
            'accion' => $this->accion,
            'texto' => self::ACCIONES[$this->accion] ?? $this->accion,
            'actor' => $this->actor ? "{$this->actor->nombre_completo} ({$this->actor->usuario})" : 'Sistema',
            'afectado' => $this->entidad === 'usuarios' && $this->afectado ? "{$this->afectado->nombre_completo} ({$this->afectado->usuario})": null,
            'puesto' => $this->puesto?->nombre_puesto,
            'detalle' => $this->motivo,
        ];
    }

    // Guarda una acción. Si la usa alguien con sesión, "quién" se toma solo.
    // Nunca debe tumbar la operación principal: si falla, solo se anota en el log.
    
public static function registrar(
    string $accion,
    ?int $afectado = null,
    ?int $puesto = null,
    ?string $detalle = null,
    ?int $actor = null,
    ?string $entidad = 'usuarios',
    ?array $valorAnterior = null,
    ?array $valorNuevo = null
): void {
    (new self())->forceFill([
        'id_usuario'     => $actor ?? Auth::id(),
        'id_puesto'      => $puesto,
        'accion'         => $accion,
        'entidad'        => $entidad,
        'id_entidad'     => $afectado,
        'motivo'         => $detalle,
        'valor_anterior' => $valorAnterior,
        'valor_nuevo'    => $valorNuevo,
    ])->save();
}

}
