---
name: diseno-base-datos
description: Diseña modelos ER, normalización, esquemas SQL, migraciones, índices, integridad y transacciones. Úsala para crear o evolucionar bases de datos relacionales de un sistema, incluida MySQL y SQL Server.
---

# Bases de datos y modelado

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Reglas, entidades, consultas, volumen, motor/versiones, esquema vigente y datos existentes.
## Procedimiento
1. Identifica entidades, atributos, dominios, cardinalidades, opcionalidad y reglas de integridad. Distingue entidades de eventos, catálogos y estados; separa datos históricos de valores actuales cuando importa auditoría.
2. Modela claves primarias/candidatas, FKs, unicidad, nulabilidad y checks soportados. Evalúa 1FN, 2FN y 3FN mediante dependencias; desnormaliza solo con evidencia y plan de consistencia. Selecciona DECIMAL para dinero según rango, precisión y redondeo; no float.
3. Elige acciones referenciales explícitas, preserva historial y explica efectos de borrado. Define límites de aislamiento por tenant/puesto, transacciones, conflictos concurrentes e idempotencia cuando proceda. No delegues toda integridad a la UI.
4. Diseña índices según consultas, selectividad y costos de escritura; usa EXPLAIN si es posible. Identifica incompatibilidades entre motores/versiones. No prescribas índices indiscriminadamente.
5. Para migraciones, inventaría dependencias, comprueba datos existentes, duplicados, huérfanos y orden de despliegue; prepara copia, ensayo en entorno no productivo, validación y reversión o recuperación. Señala si DDL no es transaccional o si revertir perdería datos. No ejecutes en producción sin permiso.
## Salida
MER, diccionario de datos, reglas y restricciones, SQL/migraciones si se piden, índices justificados, plan de pruebas y transición. Mantén IDs y nombres vigentes salvo decisión explícita.
## Control de calidad
Cardinalidades válidas, integridad demostrable, dinero exacto, seguridad por ámbito y recuperación viable; pruebas de duplicados, huérfanos y concurrencia relevantes.
## Ejemplo
En un sistema de puestos, evalúa clave única de puesto, relación con dueño y revocación de acceso; no presupongas qué historial conservar sin validar reglas.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
