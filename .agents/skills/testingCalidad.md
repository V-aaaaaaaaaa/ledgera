---
name: testing-calidad
description: Diseña y ejecuta estrategias de pruebas, QA, aceptación, regresión, integración, seguridad y rendimiento. Úsala para validar RF/RNF, cambios de código o candidatos a entrega, y reportar evidencia de calidad.
---

# Testing y aseguramiento de calidad

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
RF/RNF, aceptación, código/diff, entorno, herramientas y datos de prueba no sensibles.
## Procedimiento
1. Identifica riesgos y comportamiento esperado, no solo happy path. Selecciona unitarias, integración, HTTP/API, E2E, aceptación y pruebas no funcionales según costo y valor. Prioriza controles de autorización y datos críticos.
2. Diseña casos con precondiciones, datos, pasos, resultado esperado, requisito vinculado y prioridad. Usa particiones de equivalencia, valores frontera, estados, decisiones y escenarios de error.
3. Aísla datos y entorno, usa fixtures deterministas y evita dependencia de orden. Prueba acceso horizontal/vertical, validación, errores, duplicados, transacciones, concurrencia y privacidad si aplica. En Laravel usa PHPUnit/Pest según proyecto; no apuntes a BD de producción.
4. Ejecuta verificaciones disponibles; registra comando, entorno, commit, fecha, resultados y errores. No confundir cobertura de líneas con calidad ni inventar porcentajes. Separa falló, pasó, bloqueado, no ejecutado.
5. Reporta defectos reproducibles con severidad/prioridad, evidencia, criterio de cierre y regresión. Propón puerta de salida según riesgo; aprobación final humana.
## Salida
Matriz `CP-ID | RF/RNF | riesgo | escenario | esperado | resultado | evidencia`, código de pruebas si se pide, defectos y resumen de aceptación. Rendimiento: condiciones, percentiles, carga y resultados reales o plan pendiente.
## Control de calidad
Cada caso tiene oráculo claro; pruebas no destructivas y repetibles; requisitos críticos cubiertos o brecha explícita; ninguna afirmación de éxito sin ejecución.
## Ejemplo
Para login: credenciales válidas e inválidas, usuario desactivado, límites de intentos según política aprobada y acceso a recurso ajeno.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
