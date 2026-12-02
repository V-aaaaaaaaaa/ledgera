# LEDGERA — guía del proyecto

Sistema web responsive de contabilidad e inventario para vendedores de Corabastos (Bogotá).
Proyecto formativo SENA (ADSO). Documento de requisitos: SRS ISO/IEC/IEEE 29148 ("LEDGERA 3.1 - Genesis").
Idioma del código, comentarios y textos de pantalla: **español**. Tutear al usuario y usar lenguaje simple.

## Prueba de Corabastos (aplica a toda decisión)
El vendedor usa el sistema a las 3 a.m., con prisa, con celular de gama baja y datos móviles.
Cada pantalla debe ser corta, con botones grandes (mínimo 44 px), letra mínima de 16 px, mensajes claros
sin tecnicismos y respuesta del servidor en menos de 500 ms. Sin conexión no se registra nada (v1.0 es solo en línea).

## Stack
- Laravel 12 (PHP 8.2, MVC), MySQL (XAMPP), Blade + CSS + JavaScript propio (sin Vite ni frameworks de front).
- Sesión por archivo, vida de 15 minutos de inactividad (RNF-004). Zona horaria America/Bogota (-05:00).
- Ejecutar: `C:\xampp\php\php.exe artisan serve` → http://127.0.0.1:8000 (Apache y MySQL de XAMPP encendidos).
- La BD `ledgera` sale de **un solo archivo**: `database/sql/ledgera.sql` (tablas, triggers, vistas y datos de prueba; borra y crea la base).
  Después de ejecutarlo: `php artisan ledgera:cifrar-datos` (cifra cédulas y teléfonos de los datos de prueba).
  **No usar `php artisan migrate`** (las migraciones por defecto están apartadas en `database/migraciones_laravel_originales/`).
  Cambios de BD: se editan en ese mismo archivo, en la tabla que corresponda (nunca scripts numerados).
- Credenciales de BD en `.env` (no se sube a git). Usuario `root` sin clave por defecto en XAMPP.

## Estructura y convenciones MVC
- Modelos Eloquent en `app/Models` con la tabla y la llave primaria reales (`$table`, `$primaryKey = 'id_xxx'`, `$timestamps = false`).
- Controladores en `app/Http/Controllers` (un controlador por módulo; el de administración en `Admin\`). Lógica de negocio en el
  controlador o en clases de servicio; **nunca confiar en el navegador**: total, puesto y usuario salen de la sesión y del servidor.
- Middleware: `auth` → `cuenta` (cuenta y puesto activos, clave definitiva) → `rol:Dueno,Vendedor` (o `rol:Administrador`).
- Vistas Blade en `resources/views` extendiendo `layouts/app` (secciones `titulo`, `contenido`; pilas `estilos` y `scripts`).
  El layout entrega `window.LEDGERA = { base, usuario }` y carga `public/js/api.js`.
- Cada pantalla = una ruta web (vista) + rutas JSON del mismo módulo (por ejemplo `/proveedores` y `/proveedores/datos`), con CSRF,
  en `routes/modulos/operativo.php` o `routes/modulos/admin.php`.
  El JS llama con `api('/modulo/...')` (redirige solo si la sesión cae) o `ledgeraFetch` (sin redirección).
- Errores: `bootstrap/app.php` responde siempre JSON en español a las peticiones del JS; las páginas de error están en `resources/views/errors/`.
  Para cortar una petición con un mensaje: `$this->abortar('mensaje', codigo)` (trait `RespondeJson`).
- Respuestas JSON: `{ ok: true|false, mensaje: '...', ...datos }`. Errores con código HTTP correcto (400, 401, 403, 404, 409, 423).
- CSS y JS de cada pantalla en `public/css` y `public/js`. Ocultar botones según el rol en el JS es solo estética; el control real va en middleware.
- Operaciones que tocan varias tablas: `DB::transaction`. Stock: leer con `lockForUpdate()`. Dinero: calcular en centavos (enteros).

## Roles (3, fijos)
- **Administrador**: gestiona puestos y cuentas de los tres roles. **Nunca ve datos comerciales** (ventas, inventario, cartera, egresos, caja).
  No tiene puesto. No puede desactivar su propia cuenta ni al último Administrador activo.
- **Dueño**: un solo Dueño activo por puesto. Todo lo del Vendedor más: dashboard del puesto, costos y saldos de proveedores, registrar pagos a proveedores (solo el registro; el dinero no se paga desde la página),
  cambiar stock mínimo y precio del día, corrección de conteo, anular, "Mi equipo" (crear Vendedores y restablecer sus claves), reportes y exportar .xlsx,
  ajustes sobre días cerrados (con clave y justificación).
- **Vendedor encargado** (no es un cuarto rol): Vendedor al que el Dueño activa la condición desde "Mi equipo". Recibe solo los poderes de
  `Usuario::PODERES_DELEGABLES`: pagar proveedores, crear y editar proveedores, crear productos/tipos/presentaciones y resolver ajustes de cierres
  (no los suyos). En código: `$usuario->puede('poder')` y middleware `poder:nombre`. Lo exclusivo del Dueño sigue con `rol:Dueno`.
- **Vendedor**: ventas, fiado y abonos, inventario (consultar, registrar facturas de compra, mermas y devoluciones), egresos solo de
  "gasto de urgencia" y "otros", cierre de caja. No ve costos ni saldos de proveedores.
- Login con **usuario y contraseña** (no hay correo ni registro público). Las cuentas las crean el Administrador (Dueños) y el Dueño (Vendedores).
  Clave temporal al crear o restablecer: se muestra una sola vez y debe cambiarse al primer ingreso (mín. 8 caracteres, letra y número).
  3 fallos seguidos bloquean 3 minutos. Contraseñas con bcrypt (`Hash::make`). Sin puesto asignado o con puesto inactivo no se puede entrar.

## Reglas de negocio ya definidas
- **Producto → tipo → presentación**: cada producto tiene tipos (variedades; antes se llamaban "calidades") y cada tipo sus presentaciones
  (bulto, canastilla, kilo…) con stock y precio. Tablas: `productos` → `tipos_producto` → `inventario_calidades` (conserva ese nombre). La BD compara sin distinguir mayúsculas ni tildes.
- **Venta** (3 pasos, menos de 10 s): producto+calidad → cantidad y precio (editable) → forma de pago (Efectivo, Nequi, Daviplata, Bre-B, Fiado, Mixto)
  y canal (Mostrador por defecto o Domicilio). Mixto = efectivo + fiado. Un producto por venta por ahora.
- **Regla del 20 %**: si la cantidad supera el stock y `(cantidad - stock) * 5 < stock` → advertir y dejar vender; si no, o si el stock es 0 o negativo → bloquear.
- **Fiado**: una deuda por venta (tabla `credito_cliente`) con el plazo del cliente (15 días por defecto); el vencimiento se calcula, no se escribe.
  Cada abono se aplica a la deuda que el usuario elige (RN-CAR-003) y no puede superar su saldo. Mora por transacción, no por cliente.
  Cliente nuevo exige consentimiento Habeas Data (Ley 1581 de 2012), guardado con fecha en `clientes.consentimiento_datos`.
- **Entrada de mercancía** = factura de compra de un proveedor (varias líneas con costo y precio de venta del día). Factura repetida del mismo proveedor se rechaza.
  El precio del día queda con el último ingresado. Los triggers suman stock y saldo del proveedor. El Vendedor también puede registrarla.
- **Ajustes de inventario**: Merma (resta), Devolución (suma), Corrección de conteo (deja el stock en lo contado; solo Dueño). Motivo obligatorio.
- **Caja**: cada persona abre y cierra **su propia caja** (`jornadas_caja`, una abierta por persona). Efectivo esperado = base inicial + ventas en efectivo
  + abonos en efectivo − egresos en efectivo. Diferencia sobre el umbral del puesto exige explicación. Cuando todas las cajas están cerradas,
  cualquiera del puesto hace el **cierre del puesto** (`cierres_puesto`), que las consolida.
- **Ajustes después del cierre** (RF-016): el cierre nunca se modifica. El Vendedor pide el ajuste (conteo, gasto no registrado o gasto con monto mal);
  el Dueño o el encargado lo aprueban con su clave o lo rechazan con motivo (`ajustes_post_cierre`).
- **Egresos**: categorías Pago_proveedor, Gasto_urgencia, Otros. Gasto de urgencia y otros exigen nota. Un pago a proveedor no supera el saldo de la factura.
- Facturación electrónica DIAN, nómina, pasarelas de pago y modo sin conexión están **fuera** del alcance de la v1.0.

## Estado del proyecto (diciembre de 2026)
Hecho: login y claves, Administrador (usuarios, puestos, auditoría, incidencias, indicadores), inventario (productos, tipos, presentaciones,
entradas, ajustes, precio del día), ventas, fiado y abonos, caja (cajas independientes, cierre de cada caja, cierre del puesto, ajustes después
del cierre), egresos, proveedores con historial de facturas y pagos, "Mi equipo" con encargado, actividad del negocio y exportaciones (.xlsx).
Seguridad: cifrado AES-256, política de datos (`/privacidad`), términos (`/terminos`), páginas de error y copias de seguridad (`respaldo/`).

Pendiente: anular ventas y entradas (RF-024), anonimizar clientes, recuperación de clave del Dueño, cajas que se quedan sin cerrar,
datos de prueba coherentes y pruebas con los tres roles.

## Seguridad y datos personales
- **Cifrado AES-256** (RNF-014) de `usuarios.num_identificacion` y `telefono` de clientes y proveedores, con la llave `APP_KEY` del `.env`.
  En modelos: cast `App\Casts\Cifrado` (`Cifrado::class . ':huella'` llena también la columna `_hash`). Con `DB::table`: `App\Support\Cifrado::cifrar()`,
  `descifrar()` y `huella()`. La huella (HMAC) permite `UNIQUE` y buscar por número completo. En la auditoría solo `Cifrado::enmascarar()` (******1234).
- **Nunca cambiar ni perder el `APP_KEY`**: sin él no se leen los datos cifrados (cada integrante cifra sus datos con su propia llave).
- Copias de seguridad (RNF-005): `respaldo/respaldar.bat` y `respaldo/restaurar.bat` (ver `respaldo/LEEME.md`).
- Para presentar: en el `.env`, `APP_ENV=production` y `APP_DEBUG=false`.
- Verificar RNF009 (carga inicial < 2 MB): la imagen de fondo del login es externa.
- Pruebas manuales por rol antes de cada entrega: un Vendedor no debe poder abrir rutas de Dueño ni de Administrador (probar escribiendo la URL).

## Trabajo en equipo
Se trabaja en la rama `feature/integracion` y se une a `laravel` con un pull request (no crear una rama por cada cambio). El archivo `.env`,
`vendor/` y `respaldo/copias/` nunca se suben. Pedir confirmación antes de cambiar la estructura de la BD.

## Reparto del trabajo y rutas por área
- Rutas del Administrador: `routes/modulos/admin.php` (prefijo `/admin`, nombres `admin.*`).
- Rutas del Dueño y del Vendedor: `routes/modulos/operativo.php`. Lo exclusivo del Dueño se marca con `->middleware('rol:Dueno')` en la ruta.
- Un controlador por módulo; el del Administrador va en `app/Http/Controllers/Admin/`.
- Orden de trabajo del equipo: una persona termina Administrador (Usuarios y Puestos); otra termina la parte operativa (Ventas, Inventario y Fiado);
  cuando la parte operativa esté lista se agregan las pantallas y permisos exclusivos del Dueño.
- Cambios de base de datos: se editan directamente en el archivo único `database/sql/ledgera.sql` (no crear scripts numerados) y avisar al otro integrante para que lo vuelva a ejecutar; cada uno tiene su MySQL local.
- Antes de unir a `laravel`: probar con los tres roles y escribiendo a mano las URL de otro rol (debe rechazarlas).

## Auditoría
- Toda acción sensible sobre cuentas, puestos y accesos llama `Auditoria::registrar('CODIGO', $idAfectado, $idPuesto, 'detalle')` (modelo `App\Models\Auditoria`).
  Los códigos válidos y su texto están en `Auditoria::ACCIONES`; al crear una acción nueva se agrega ahí. Nunca se guardan IP ni datos comerciales.
- La tabla se crea con `database/sql/ledgera.sql`. Si la tabla no existe, registrar() no rompe nada: solo anota en el log.
- Pantalla del Administrador: `/admin/auditoria` (`Admin\AuditoriaController`). Los ajustes sobre jornadas cerradas serán una auditoría aparte, visible para el Dueño de su puesto.

## Colores y tema (cada módulo tiene su color)
- `public/css/tema.css` define todos los colores. Cada pantalla elige su tono con `@section('tema', 'tema-xxx')` en su vista Blade
  (el layout lo pone como clase del `<body>`). Temas: admin, usuarios, puestos, auditoria, reportes, operativo, ventas, inventario, fiado, egresos, cierre.
  Un módulo nuevo agrega su línea `body.tema-modulo { --h: NNN; --s: NN%; }` y, si es tarjeta del dashboard, `.card[data-modulo="..."]`.
- Los CSS de las pantallas usan SOLO variables (`var(--acento)`, `var(--acento-oscuro)`, `var(--claro)`, `var(--suave)`, `var(--borde)`, `var(--fondo-pagina)`, `var(--texto-suave)`),
  nunca verdes fijos. Los estados (error rojo, aviso ámbar, "activo" verde) sí llevan color fijo.
- Al portar el CSS de un módulo del proyecto anterior: `python tools/aplicar-tema.py public/css/modulo.css` y agregar su `@section('tema', ...)`.
- El login y el cambio de clave conservan el verde de marca.

## Incidencias (soporte)
- Dueño y Vendedor reportan desde el menú del perfil del inicio ("Reportar un problema": módulo, gravedad y descripción) → `IncidenciaController@store`.
- El Administrador las atiende en la pestaña "Incidencias" de Auditoría y soporte (`Admin\IncidenciaController`): cambia estado (Abierta, En proceso, Resuelta) e impacto (Alto, Medio, Bajo).
- Tabla: `database/sql/ledgera.sql`. La lista de módulos que se pueden elegir está en `Incidencia::MODULOS`; al crear un módulo nuevo se agrega ahí.
- Versión mínima a propósito: sin adjuntos, comentarios ni notificaciones.
