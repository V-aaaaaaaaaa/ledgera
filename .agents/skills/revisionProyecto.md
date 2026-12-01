---
name: revision-proyecto
description: Audita proyectos de software, repositorios, documentación, cambios, pull requests y deuda técnica para identificar brechas, riesgos y siguientes pasos. Úsala para diagnóstico inicial o revisión global; no para implementar cambios ni redactar requisitos nuevos.
---

# Revisión y análisis de proyectos

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Objetivo, alcance, repositorio o diff, rama/base y documentación disponible. Si faltan archivos, entrega diagnóstico limitado a la evidencia.
## Procedimiento
1. Identifica objetivo, actores, alcance, estado de entrega y restricciones. Revisa README, configuración, manifiestos y estructura; localiza rutas, servicios, modelos, migraciones y pruebas relevantes.
2. Para PR, fija base y head; revisa diff y contratos afectados, dependencias, datos, permisos, concurrencia, errores y compatibilidad. Distingue hallazgos nuevos de deuda existente. No asumas que un PR abierto está integrado.
3. Traza funcionalidades críticas a requisitos y pruebas; busca divergencias entre documentación y código. Identifica riesgos operativos, de seguridad y de negocio. No atribuyas fallos sin evidencia.
4. Ejecuta solo verificaciones no destructivas y pertinentes si el entorno lo permite; registra comandos, resultados y cobertura real. No simules ejecución.
5. Ordena hallazgos: crítico (pérdida de datos, acceso indebido, bloqueo esencial), alto, medio, bajo. Indica impacto, reproducibilidad, corrección propuesta y criterio de cierre. Separa defectos de preferencias de estilo.
## Salida
Resumen ejecutivo (máx. 5 líneas); tabla de hallazgos con ID, severidad, evidencia, impacto, acción, verificación; estado de pruebas; 1–3 próximos pasos. En PR, recomendación: aprobar, solicitar cambios o revisión incompleta, sin ejecutar la decisión.
## Control de calidad
Cada hallazgo tiene evidencia; no se duplica ni infla severidad; problemas críticos primero; alcance y rama identificados; acciones priorizadas.
## Ejemplo
Un cambio de dueño de un puesto deja acceso al dueño anterior: si el código y pruebas lo confirman, reporta el riesgo de autorización y una prueba que demuestre revocación. Si solo hay documentación, marca hipótesis.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
