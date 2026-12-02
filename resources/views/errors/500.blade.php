@include('errors.plantilla', [
    'codigo' => 500,
    'icono' => '🛠️',
    'titulo' => 'Algo salió mal',
    'mensaje' => 'No es tu culpa. Revisa si lo que estabas haciendo quedó guardado antes de repetirlo. Si vuelve a pasar, usa «Reportar un problema».',
    'recargar' => true,
])
