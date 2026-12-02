<?php

// Ajustes propios de LEDGERA
return [
    // Correo para consultas y reclamos sobre datos personales (Ley 1581). Si no se define,
    // la política indica usar "Reportar un problema" dentro de la aplicación.
    'correo_datos' => env('LEDGERA_CORREO_DATOS'),

    'politica_version' => '1.0',
    'politica_fecha' => '1 de diciembre de 2026',
];
