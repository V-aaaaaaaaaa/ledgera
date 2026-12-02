@include('errors.plantilla', [
    'codigo' => 429,
    'icono' => '✋',
    'titulo' => 'Demasiados intentos',
    'mensaje' => 'Espera un minuto antes de volver a intentarlo.',
    'recargar' => true,
])
