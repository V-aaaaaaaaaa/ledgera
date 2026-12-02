{{-- Página de error de LEDGERA: sin CSS externo ni datos técnicos (funciona aunque falle todo lo demás) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LEDGERA - {{ $titulo }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px;
               background: #F2F8F4; font: 16px/1.5 Inter, Arial, sans-serif; color: #1F2937; }
        .err { width: min(440px, 100%); padding: 32px 26px; border-radius: 20px; background: #fff; text-align: center;
               box-shadow: 0 12px 40px rgba(16, 60, 30, .12); }
        .err__marca { margin: 0 0 18px; font-weight: 800; letter-spacing: 2px; color: #256B3E; }
        .err__icono { font-size: 54px; line-height: 1; margin-bottom: 10px; }
        h1 { margin: 0 0 8px; font-size: 1.4rem; color: #0F2E1B; }
        p { margin: 0 0 22px; color: #4B5563; }
        .err__botones { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        a, button { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 0 20px;
                    border-radius: 12px; border: 0; font: 700 15px Inter, Arial, sans-serif; text-decoration: none; cursor: pointer; }
        .principal { background: #256B3E; color: #fff; }
        .secundario { background: #fff; color: #256B3E; border: 1px solid #B9D8C3; }
        .err__codigo { margin: 18px 0 0; font-size: 12px; color: #9CA3AF; }
    </style>
</head>
<body>
    <main class="err">
        <p class="err__marca">LEDGERA</p>
        <div class="err__icono" aria-hidden="true">{{ $icono }}</div>
        <h1>{{ $titulo }}</h1>
        <p>{{ $mensaje }}</p>
        <div class="err__botones">
            @if (!empty($recargar))
                <button type="button" class="principal" onclick="location.reload()">Intentar de nuevo</button>
                <a class="secundario" href="{{ url('/') }}">Ir al inicio</a>
            @else
                <a class="principal" href="{{ url('/') }}">Ir al inicio</a>
                <button type="button" class="secundario" onclick="history.back()">Volver</button>
            @endif
        </div>
        <p class="err__codigo">Código {{ $codigo }}</p>
    </main>
</body>
</html>
