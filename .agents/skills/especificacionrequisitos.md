---
name: especificacion-requisitos
description: Redacta, depura y valida requisitos funcionales (RF), no funcionales (RNF), casos de uso (CU), reglas de negocio, criterios de aceptación y matrices de trazabilidad. Úsala para SRS o backlog cuando existen necesidades identificadas.
---

# RF, RNF y casos de uso

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Necesidades y fuentes, actores, reglas aprobadas, alcance y formato requerido. Si se exige ISO/IEC/IEEE 29148, confirma edición y plantilla; alinea principios, no afirmes certificación.
## Procedimiento
1. Clasifica necesidad, RF, RNF, regla de negocio, restricción, decisión de diseño y caso de uso. No mezcles comportamiento y tecnología salvo restricción justificada.
2. Redacta RF atómicos con ID estable: «El sistema deberá [acción observable] [objeto] [condición]». Incluye actor, fuente, prioridad, precondiciones y aceptación. Divide acciones independientes; conserva IDs existentes.
3. Para RNF indica atributo, métrica, umbral, condiciones, método de verificación y responsable. Si el objetivo no fue validado, márcalo como propuesto/TBD. Evita «rápido», «seguro», «intuitivo» sin criterio observable.
4. Casos de uso: actor primario/secundarios, objetivo, disparador, precondiciones, flujo principal numerado actor/sistema, alternativas y excepciones referidas al paso, postcondiciones de éxito y fallo, RF/reglas relacionados. No confundas caso de uso con clics de una interfaz específica.
5. Escribe criterios Dado/Cuando/Entonces para éxito, errores, límites y autorización. Distingue aceptación de pruebas unitarias. Construye trazabilidad necesidad → RF/RNF → CU (cuando aplique) → criterio → prueba.
## Plantillas
RF-ID | título | enunciado | fuente | actor | prioridad | aceptación | estado
RNF-ID | atributo | métrica/umbral | condiciones | método | fuente | estado
CU-ID | objetivo | actores | disparador | precondiciones | flujo | alternativas | excepciones | postcondiciones | trazabilidad
## Control de calidad
Necesario, singular, inequívoco, factible, consistente, verificable y trazable; no agregar permisos o reglas no aprobados. Declara conflictos y criterios pendientes.
## Ejemplo ilustrativo (no regla aprobada)
RF: El sistema deberá rechazar una venta iniciada por un usuario desactivado. Aceptación: Dado un usuario desactivado, cuando intenta registrar una venta, entonces la operación se rechaza y no se crea una venta. Un RNF de latencia necesita carga, percentil, entorno y umbral acordado.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
