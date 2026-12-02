@extends('legal.plantilla')

@section('titulo', 'LEDGERA - Términos de uso')

@section('legal')
    <h1>Términos de uso</h1>
    <p class="legal__meta">Condiciones para usar LEDGERA</p>

    <div class="legal__resumen">
        <strong>En corto:</strong> tu cuenta es personal, lo que registras queda a tu nombre y la información es del puesto, no de LEDGERA.
    </div>

    <h2>1. ¿Qué es LEDGERA?</h2>
    <p>Una herramienta para llevar las cuentas de un puesto de venta: ventas, fiado, compras, pagos a proveedores, gastos y cierre de caja.</p>

    <h2>2. Cuentas</h2>
    <ul>
        <li>Cada cuenta es <strong>personal e intransferible</strong>. No compartas tu usuario ni tu contraseña.</li>
        <li>Las cuentas de los vendedores las crea el Dueño del puesto; la del Dueño, el administrador de LEDGERA.</li>
        <li>La primera vez que entres debes cambiar la contraseña temporal.</li>
        <li>Si crees que alguien usó tu cuenta, cambia la contraseña y avísale al Dueño del puesto.</li>
    </ul>

    <h2>3. Lo que registras</h2>
    <ul>
        <li>Cada operación queda guardada con tu nombre, la fecha y la hora.</li>
        <li>Las operaciones de dinero (cierres, abonos, pagos) <strong>no se borran</strong>: si hay un error se corrige con un ajuste que también queda registrado.</li>
        <li>Quien registra datos de clientes o proveedores debe contar con su autorización (ver la <a href="{{ route('privacidad') }}">política de datos</a>).</li>
    </ul>

    <h2>4. La información es del puesto</h2>
    <p>Los datos registrados pertenecen al puesto. El Dueño puede descargarlos en cualquier momento desde Exportaciones.</p>

    <h2>5. Usos no permitidos</h2>
    <ul>
        <li>Registrar operaciones falsas o datos de personas sin su autorización.</li>
        <li>Intentar entrar a la información de otro puesto o a funciones que tu rol no permite.</li>
        <li>Usar la aplicación para algo distinto a la operación del puesto.</li>
    </ul>
    <p>Si se detecta alguno de estos usos, la cuenta puede ser desactivada.</p>

    <h2>6. Disponibilidad</h2>
    <p>LEDGERA necesita conexión a internet para guardar las operaciones. Hacemos lo posible para que esté siempre disponible, pero puede haber interrupciones por mantenimiento o por fallas de la conexión.</p>

    <h2>7. Cambios</h2>
    <p>Estos términos pueden cambiar; la versión vigente siempre está en esta página. Se rigen por las leyes de Colombia.</p>
@endsection

@section('otro')
    Lee también la <a href="{{ route('privacidad') }}">política de tratamiento de datos</a>.
@endsection
