<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'cuenta' => \App\Http\Middleware\CuentaVigente::class,
            'rol' => \App\Http\Middleware\RolRequerido::class,
            'poder' => \App\Http\Middleware\PoderRequerido::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Las pantallas piden datos con fetch (api.js) y muestran "mensaje".
        // Si algo falla, responde siempre un JSON en español, nunca la página técnica de Laravel.
        // El detalle del error queda en storage/logs/laravel.log.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (!$request->expectsJson()
                || $e instanceof HttpResponseException     // ya trae su propio mensaje (abortar())
                || $e instanceof ValidationException       // Laravel ya responde los errores del formulario
                || $e instanceof AuthenticationException) { // 401: api.js lleva al login
                return null;
            }

            $codigo = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            $mensajes = [
                401 => 'Tu sesión se cerró. Vuelve a entrar.',
                403 => 'No tienes permiso para hacer esto.',
                404 => 'No encontramos esa información. Puede que ya no exista.',
                405 => 'Esa acción no está permitida.',
                419 => 'Tu sesión se venció. Recarga la página y vuelve a intentarlo.',
                429 => 'Demasiados intentos. Espera un minuto.',
                503 => 'LEDGERA está en mantenimiento. Vuelve en unos minutos.',
            ];

            // Si el código cortó con un mensaje propio en español (abort(409, 'Debes abrir tu caja...')),
            // ese mensaje es el que el usuario necesita. Los 404 traen texto técnico en inglés: se ignora.
            $propio = $e instanceof HttpExceptionInterface && in_array($codigo, [400, 403, 409, 422, 423], true)
                ? trim($e->getMessage()) : '';

            $respuesta = [
                'ok' => false,
                'mensaje' => ($propio !== '' ? $propio : null) ?? $mensajes[$codigo]
                    ?? 'Algo salió mal y no se pudo completar. Intenta de nuevo; si sigue pasando, usa "Reportar un problema".',
            ];

            // Solo en el PC de desarrollo (APP_DEBUG=true) se ve el error técnico
            if (config('app.debug') && $codigo >= 500) {
                $respuesta['detalle'] = $e->getMessage();
            }

            return response()->json($respuesta, $codigo);
        });
    })->create();
