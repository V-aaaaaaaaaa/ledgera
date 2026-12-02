<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Cifrado de datos personales (RNF de seguridad · Ley 1581 de 2012).
 *
 * - cifrar():    AES-256-CBC con la llave APP_KEY del .env (config/app.php 'cipher').
 *                El mismo dato cifrado dos veces da textos distintos: nadie que vea
 *                la base de datos puede leerlo ni compararlo.
 * - huella():    HMAC-SHA256 del dato normalizado. Siempre da lo mismo para el mismo
 *                dato, así la BD puede impedir duplicados y se puede buscar por
 *                coincidencia exacta, sin guardar el dato legible.
 * - descifrar(): si el dato aún no está cifrado (datos de prueba recién cargados),
 *                lo devuelve tal cual en vez de romper la pantalla.
 *                `php artisan ledgera:cifrar-datos` los cifra.
 *
 * ⚠ Si se pierde o se cambia APP_KEY, los datos cifrados ya no se pueden leer.
 */
class Cifrado
{
    public static function cifrar(?string $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return $valor;
        }

        return Crypt::encryptString($valor);
    }

    public static function descifrar(?string $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return $valor;
        }

        try {
            return Crypt::decryptString($valor);
        } catch (DecryptException) {
            return $valor;   // dato viejo sin cifrar
        }
    }

    public static function estaCifrado(?string $valor): bool
    {
        if ($valor === null || $valor === '') {
            return true;   // nada que cifrar
        }

        try {
            Crypt::decryptString($valor);
            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    public static function huella(?string $valor): ?string
    {
        $limpio = preg_replace('/\D+/', '', (string) $valor);   // solo números: "310 987-6543" = "3109876543"

        if ($limpio === '') {
            return null;
        }

        return hash_hmac('sha256', $limpio, self::llaveHuella());
    }

    // Muestra solo los últimos 4 dígitos (para la auditoría): ******6543
    public static function enmascarar(?string $valor): ?string
    {
        $valor = self::descifrar($valor);

        if ($valor === null || $valor === '') {
            return $valor;
        }

        return str_repeat('*', max(0, mb_strlen($valor) - 4)) . mb_substr($valor, -4);
    }

    // Llave distinta a la del cifrado, derivada de APP_KEY
    private static function llaveHuella(): string
    {
        return hash('sha256', 'ledgera-huella|' . config('app.key'), true);
    }
}
