---
name: levantamiento-requisitos
description: Descubre necesidades, usuarios y restricciones mediante entrevistas, observación, documentos, talleres y preguntas de aclaración. Úsala antes de especificar requisitos cuando el problema o alcance no está validado. No convierte hipótesis en compromisos.
---

# Levantamiento de información

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Idea, cliente, entrevistas, notas, datos, proceso actual y restricciones conocidas.
## Procedimiento
1. Define problema, objetivo medible, interesados y límites. Identifica quién decide, quién usa, quién paga y quién soporta; pueden ser personas distintas.
2. Prepara preguntas abiertas y neutrales por actor: tareas, frecuencia, excepciones, volumen, errores, dolor, alternativas, permisos, datos sensibles y consecuencias. Pide ejemplos reales sin recopilar datos innecesarios.
3. Reconstruye hechos, necesidades, reglas de negocio, restricciones y supuestos por separado. Conserva fuente y fecha. Investiga qué ocurre ante falta de conexión, duplicados, errores y correcciones si aplica.
4. Agrupa necesidades por valor y riesgo; delimita MVP frente a fases posteriores. Distingue problema de solución sugerida.
5. Devuelve síntesis para validación, contradicciones, preguntas prioritarias y plan de siguiente entrevista. Si hay poca evidencia, no inventes respuestas.
## Salida
Ficha de problema; mapa de interesados; guía de entrevista; matriz `NEC-ID | actor | necesidad | evidencia | impacto | estado`; alcance dentro/fuera; preguntas y decisiones pendientes.
## Control de calidad
Cada necesidad es rastreable, las preguntas no inducen respuestas, los supuestos son visibles y el alcance se valida con el responsable.
## Ejemplo
En un comercio no asumir que se necesitan dashboards: preguntar cómo cierra caja, qué información falta, cuánto tiempo tarda y qué errores son frecuentes.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
