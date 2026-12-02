# Copias de seguridad de LEDGERA (RNF005)

La base de datos guarda todo el dinero del puesto. Si el PC se daña o alguien borra algo, la copia es lo único que lo recupera.

## Hacer una copia

Doble clic en **`respaldar.bat`** (MySQL debe estar encendido en XAMPP).

- La copia queda en `respaldo/copias/` con la fecha y hora en el nombre: `ledgera_2026-12-01_21-30-00.sql`.
- Se guardan las **30 más recientes**; las más viejas se borran solas.
- Cada copia queda anotada en `respaldo/copias/registro.txt` (también las que fallan).
- Las copias **nunca se suben a GitHub** (tienen datos reales del puesto).

## Copia fuera del PC (recomendado)

Si el PC se daña, una copia guardada en el mismo PC no sirve. En el archivo `.env` agrega la carpeta de una memoria USB, un disco externo u OneDrive:

```
LEDGERA_RESPALDO_EXTERNO=E:\LEDGERA
```

Cada copia se guardará también ahí. Si la carpeta no está conectada, la copia en el PC se hace igual y el aviso queda en el registro.

## Que se haga sola todos los días

Abre la terminal (cmd) y pega esto una sola vez, cambiando la ruta si tu proyecto está en otra carpeta:

```
schtasks /create /tn "LEDGERA respaldo" /tr "\"C:\proyectos\ledgera-laravel\respaldo\respaldar.bat\" /auto" /sc daily /st 13:00
```

Hace la copia todos los días a la 1:00 p. m. (después de la jornada de Corabastos), sin abrir ventanas que pidan tecla. El PC debe estar encendido a esa hora.
Para quitarla: `schtasks /delete /tn "LEDGERA respaldo" /f`

## Restaurar una copia

- **La más reciente:** doble clic en **`restaurar.bat`**.
- **Otra copia:** arrastra el archivo `.sql` encima de `restaurar.bat`.

Pide escribir **SI** para confirmar. Antes de restaurar guarda una copia del estado actual, por si te equivocaste de archivo.

⚠ Restaurar deja la base **exactamente** como estaba en esa copia: lo registrado después se pierde.

## La llave del cifrado (muy importante)

Las cédulas y los teléfonos están cifrados con la llave `APP_KEY` del archivo `.env`. **Sin esa llave, una copia restaurada no puede leer esos datos.**

- Guarda una copia del `APP_KEY` en un lugar seguro y **distinto** al de las copias (por ejemplo, un gestor de contraseñas).
- Si restauras en otro PC, copia el mismo `APP_KEY` en su `.env`.
- Nunca cambies el `APP_KEY` de un sistema que ya tiene datos.

## Prueba para la sustentación (RNF005)

1. Haz una copia con `respaldar.bat`.
2. Registra algo nuevo (por ejemplo, una venta).
3. Restaura con `restaurar.bat` y mide el tiempo (la ventana muestra la hora de inicio y fin).
4. Verifica que la venta del paso 2 ya no está y que todo lo anterior sí.

Meta del RNF005: restaurar en menos de 45 minutos, con pérdida máxima de 24 horas de datos (por eso la copia es diaria).
