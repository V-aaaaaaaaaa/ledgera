<?php

namespace App\Console\Commands;

use App\Support\Cifrado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cifra los datos personales que estén guardados sin cifrar
 * (por ejemplo, justo después de ejecutar database/sql/ledgera.sql)
 * y llena sus huellas. Se puede correr las veces que se quiera:
 * lo que ya está cifrado no se toca.
 */
class CifrarDatos extends Command
{
    protected $signature = 'ledgera:cifrar-datos';

    protected $description = 'Cifra con AES-256 la cédula de los usuarios y los teléfonos de clientes y proveedores';

    // tabla => [llave, columna, columna de huella o null]
    private const COLUMNAS = [
        ['usuarios', 'id_usuario', 'num_identificacion', 'num_identificacion_hash'],
        ['clientes', 'id_cliente', 'telefono', 'telefono_hash'],
        ['proveedores', 'id_proveedor', 'telefono', null],
    ];

    public function handle(): int
    {
        foreach (self::COLUMNAS as [$tabla, $llave, $columna, $huella]) {
            $cambiados = 0;

            DB::transaction(function () use ($tabla, $llave, $columna, $huella, &$cambiados) {
                $filas = DB::table($tabla)->lockForUpdate()->get([$llave, $columna] + ($huella ? [2 => $huella] : []));

                foreach ($filas as $f) {
                    $actual = $f->{$columna};
                    $cambios = [];

                    if (!Cifrado::estaCifrado($actual)) {
                        $cambios[$columna] = Cifrado::cifrar($actual);
                    }
                    if ($huella && $actual !== null && $f->{$huella} === null) {
                        $cambios[$huella] = Cifrado::huella(Cifrado::descifrar($actual));
                    }

                    if ($cambios) {
                        DB::table($tabla)->where($llave, $f->{$llave})->update($cambios);
                        $cambiados++;
                    }
                }
            });

            $this->line("  {$tabla}.{$columna}: {$cambiados} registro(s) cifrado(s)");
        }

        $this->info('Listo. Los datos personales quedaron cifrados.');

        return self::SUCCESS;
    }
}
