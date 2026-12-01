---
name: arquitectura-software
description: Decide arquitectura, límites de módulos, tecnologías, patrones, infraestructura y decisiones arquitectónicas (ADR) para MVP y sistemas evolutivos. Úsala cuando se necesita comparar alternativas o diseñar la estructura global, no para diseñar una pantalla aislada.
---

# Arquitectura de software

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Objetivos, RF/RNF, volumen, equipo, presupuesto, despliegue, restricciones y stack real; si faltan, explicita supuestos.
## Procedimiento
1. Identifica drivers: seguridad/privacidad, consistencia, latencia, disponibilidad, mantenimiento, integración, costo, experiencia del equipo. Ordena por impacto.
2. Compara al menos dos opciones viables cuando exista decisión real: monolito modular, capas/MVC, servicios, eventos, etc. Evalúa costo inicial/operativo, complejidad, fallos, pruebas, acoplamiento y reversibilidad. No impongas microservicios ni patrones por moda.
3. Recomienda la arquitectura mínima que satisfaga los drivers; describe responsabilidades, dependencias, límites, flujos y fuentes de verdad. Define contratos y decisiones de seguridad, transacciones y observabilidad.
4. Representa contexto y contenedores (C4 cuando aporte valor), y componentes críticos si es necesario. Distingue contenedor lógico de tecnología de despliegue. Identifica límites de confianza y puntos de fallo.
5. Registra ADR: contexto, decisión, alternativas, motivos, consecuencias, estado, fecha y señales para revisar. Propón evolución incremental y prueba de los supuestos de mayor riesgo.
## Salida
Matriz de alternativas y trade-offs, recomendación, diagramas pertinentes, ADR, riesgos y plan incremental. Verifica versiones y compatibilidad con documentación oficial cuando material.
## Control de calidad
Cada decisión vinculada a necesidad; no se duplica infraestructura innecesaria; costo y complejidad explícitos; interfaces y datos coherentes; cambios reversibles cuando sea posible.
## Ejemplo
Para un MVP Laravel con equipo pequeño, compara monolito modular con API separada si hay clientes móviles o integraciones; decide por necesidades y capacidad, no por moda.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
