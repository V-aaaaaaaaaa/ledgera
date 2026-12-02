@extends('legal.plantilla')

@section('titulo', 'LEDGERA - Política de tratamiento de datos personales')

@php
    $correo = config('ledgera.correo_datos');
    $canal = $correo
        ? 'escribiendo al correo <a href="mailto:' . e($correo) . '">' . e($correo) . '</a> o usando la opción «Reportar un problema» dentro de la aplicación'
        : 'usando la opción «Reportar un problema» dentro de la aplicación o hablando directamente con el Dueño del puesto';
@endphp

@section('legal')
    <h1>Política de tratamiento de datos personales</h1>
    <p class="legal__meta">Ley 1581 de 2012 y Decreto 1377 de 2013 (compilado en el Decreto 1074 de 2015)</p>

    <div class="legal__resumen">
        <strong>En corto:</strong>
        <ul>
            <li>Solo guardamos los datos necesarios para que el puesto funcione: ventas, fiado, pagos y caja.</li>
            <li>No vendemos ni compartimos datos, y no los usamos para publicidad.</li>
            <li>La cédula y los teléfonos se guardan cifrados (AES-256).</li>
            <li>Puedes pedir ver, corregir o borrar tus datos cuando quieras.</li>
        </ul>
    </div>

    <h2>1. ¿Quién es responsable de los datos?</h2>
    <p>Cada puesto de venta que usa LEDGERA, representado por su <strong>Dueño</strong>, es el <strong>Responsable</strong> de los datos de sus clientes, proveedores y trabajadores: es quien decide registrarlos y para qué.</p>
    <p>El equipo de LEDGERA presta la herramienta y actúa como <strong>Encargado</strong> del tratamiento: guarda y protege los datos por cuenta del puesto y no los usa para nada distinto.</p>

    <h2>2. ¿Qué datos guardamos?</h2>
    <ul>
        <li><strong>Personas que usan la aplicación</strong> (Dueño y vendedores): nombre, número de identificación, nombre de usuario y contraseña. La contraseña nunca se guarda legible.</li>
        <li><strong>Clientes de fiado:</strong> nombre, teléfono, compras a crédito, abonos y plazo de pago.</li>
        <li><strong>Proveedores:</strong> nombre o razón social, teléfono, persona de contacto, facturas y pagos.</li>
        <li><strong>Registro de actividad:</strong> quién hizo cada operación y cuándo (por ejemplo, abrir la caja o registrar un pago).</li>
    </ul>
    <p>LEDGERA <strong>no recoge datos sensibles</strong> (salud, religión, orientación política, datos biométricos, etc.) ni datos de niñas, niños o adolescentes.</p>

    <h2>3. ¿Para qué los usamos?</h2>
    <ul>
        <li>Registrar ventas, compras, gastos y el cierre de caja del puesto.</li>
        <li>Llevar la cuenta del fiado y saber cuánto debe cada cliente y cuándo vence.</li>
        <li>Llevar la cuenta con cada proveedor: facturas, pagos y saldos.</li>
        <li>Proteger la cuenta de cada persona y dejar constancia de quién hizo cada cambio (seguridad y control).</li>
    </ul>
    <p>No usamos los datos para publicidad, no los vendemos y no los entregamos a terceros, salvo que una autoridad lo pida por orden legal.</p>

    <h2>4. Autorización</h2>
    <p>Antes de registrar a un cliente o a un proveedor, la aplicación exige confirmar que esa persona <strong>autorizó</strong> el uso de sus datos. Queda guardada la fecha de esa autorización como prueba.</p>

    <h2>5. ¿Cómo los protegemos?</h2>
    <ul>
        <li>El número de identificación y los teléfonos se guardan <strong>cifrados con AES-256</strong>: quien mire directamente la base de datos no los puede leer.</li>
        <li>Las contraseñas se guardan con un algoritmo que no se puede revertir.</li>
        <li>Cada puesto solo ve su propia información; un puesto nunca ve los datos de otro.</li>
        <li>Cada persona solo hace lo que su rol le permite (Dueño, vendedor o encargado).</li>
        <li>La cuenta se bloquea por un tiempo si alguien falla varias veces la contraseña.</li>
        <li>Los registros de dinero y de actividad no se pueden borrar ni modificar.</li>
    </ul>

    <h2>6. Tus derechos</h2>
    <p>Como titular de los datos tienes derecho a:</p>
    <ul>
        <li>Conocer, actualizar y corregir tus datos.</li>
        <li>Pedir prueba de la autorización que diste.</li>
        <li>Saber para qué se han usado tus datos.</li>
        <li>Revocar la autorización o pedir que se borren tus datos, siempre que no haya una obligación legal o contractual de conservarlos (por ejemplo, una deuda de fiado vigente o los soportes contables del puesto).</li>
        <li>Presentar quejas ante la Superintendencia de Industria y Comercio (SIC).</li>
        <li>Consultar tus datos sin costo.</li>
    </ul>

    <h2>7. ¿Cómo hacer una consulta o un reclamo?</h2>
    <p>Puedes hacerlo {!! $canal !!}. Indica tu nombre, qué datos quieres consultar, corregir o borrar, y cómo contactarte.</p>
    <ul>
        <li><strong>Consultas:</strong> se responden en máximo 10 días hábiles.</li>
        <li><strong>Reclamos</strong> (corregir, actualizar o borrar): se responden en máximo 15 días hábiles.</li>
    </ul>

    <h2>8. ¿Cuánto tiempo guardamos los datos?</h2>
    <p>Mientras exista la relación con el puesto (cliente, proveedor o trabajador) y luego el tiempo que exija la ley para los soportes comerciales y contables. Después se eliminan.</p>

    <h2>9. Cambios a esta política</h2>
    <p>Si esta política cambia, se publicará la nueva versión en esta misma página indicando la fecha.</p>
@endsection

@section('otro')
    Lee también los <a href="{{ route('terminos') }}">términos de uso</a>.
@endsection
