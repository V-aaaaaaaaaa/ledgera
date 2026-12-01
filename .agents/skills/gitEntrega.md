---
name: git-entrega
description: Gestiona cambios con Git, ramas, commits, pull requests, CI/CD, versiones, despliegues, rollback y mantenimiento. Úsala para entregar código de forma reproducible y segura en equipo; no autoriza publicar ni fusionar sin permiso.
---

# Git, despliegue y mantenimiento

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Repositorio, rama objetivo/base, cambios, política del equipo, entornos y proceso de entrega vigente.
## Procedimiento
1. Inspecciona git status, rama, remotos, historial/diff y cambios locales. No descartes trabajo ajeno; no asumas que main es la rama objetivo. Para sincronizar, explica estrategia según política y divergencia.
2. Divide trabajo por intención, usa ramas cortas y commits descriptivos según convenciones. Revisa archivos staged; evita secretos, .env, datos personales y dependencias generadas si no se versionan. No uses force push, reset destructivo o clean sin autorización explícita y plan de recuperación.
3. Prepara PR con objetivo, alcance, requisitos, cambios, pruebas reales, riesgo, migraciones, impacto, screenshots si aportan y pasos de revisión. Verifica CI y aprobaciones si accesibles; no confundir recomendación con aprobación real.
4. Define pipeline: instalación reproducible, lint, tests, análisis de dependencias, build, artefacto, staging, aprobación y despliegue. Para migraciones coordina compatibilidad, respaldo probado, orden y rollback/roll-forward. Usa secretos de entorno y mínimos privilegios.
5. Define smoke tests, monitoreo, logs seguros, alertas, responsable de incidencias y criterios para revertir. Documenta runbook y cambios; separa hecho de pendiente. No afirmes despliegue exitoso sin evidencia.
## Salida
Plan o comandos contextualizados, PR/checklist, evidencias de CI, plan de despliegue y recuperación, próximos pasos. Antes de sugerir comandos destructivos, muestra alternativa segura.
## Control de calidad
Rama y alcance comprobados, cambios revisables, pruebas y migraciones coordinadas, rollback realista y secretos protegidos. No push, merge, release ni producción sin autorización.
## Ejemplo
Para integrar una rama de cajas en Laravel, confirmar base de PR, orden de migraciones, compatibilidad y pruebas; conservar cambios locales antes de actualizar.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
