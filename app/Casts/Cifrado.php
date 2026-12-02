<?php

namespace App\Casts;

use App\Support\Cifrado as C;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Columna cifrada con AES-256. En el modelo se lee y se escribe normal;
 * en la base de datos queda cifrada.
 *
 * Uso: 'telefono' => Cifrado::class
 *      'num_identificacion' => Cifrado::class . ':huella'   (llena también num_identificacion_hash)
 */
class Cifrado implements CastsAttributes
{
    public function __construct(private ?string $conHuella = null)
    {
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return C::descifrar($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $valor = $value === null ? null : (string) $value;
        $columnas = [$key => C::cifrar($valor)];

        if ($this->conHuella === 'huella') {
            $columnas[$key . '_hash'] = C::huella($valor);
        }

        return $columnas;
    }
}
