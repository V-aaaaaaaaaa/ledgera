---
name: negocio-bpmn
description: Analiza modelos de negocio, propuesta de valor, clientes, ingresos, costos y procesos AS-IS/TO-BE. Diseña modelos BPMN 2.0 y detecta cuellos de botella, controles y oportunidades de automatización. Úsala para entender operaciones y decidir qué proceso digitalizar.
---

# Modelo de negocio y BPMN

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
Contexto de negocio, actores, transacciones, proceso actual, reglas, datos operativos y objetivos.
## Procedimiento
1. Distingue modelo de negocio (cómo crea, entrega y captura valor) de proceso (cómo se ejecuta trabajo). Identifica segmentos, propuesta, canales, ingresos, costos, recursos, actividades y socios. Diferencia hipótesis de evidencia; identifica alternativas del cliente y quién paga.
2. Modela AS-IS: evento inicial, participantes, actividades verbo+objeto, decisiones, eventos, documentos, excepciones y fin. Identifica transferencias, esperas, reprocesos, controles y riesgos. No inventes tiempos.
3. Para BPMN usa pools para participantes independientes, lanes para roles internos, flujos de secuencia dentro de un pool, mensajes entre pools, gateways exclusivos o paralelos según semántica; etiqueta condiciones y ruta por defecto cuando corresponda. Modela errores/eventos intermedios pertinentes y sincronización correcta. Si solo puedes mostrar Mermaid, decláralo aproximación, no BPMN 2.0 formal.
4. Diseña TO-BE separado, compara manual/automatizado y valida controles de autorización, conciliación, auditoría, excepciones y continuidad. No elimines pasos sin entender su función.
5. Prioriza mejoras por valor, esfuerzo, riesgo y métricas. Propón indicadores con fórmula, fuente, responsable y frecuencia; estima ROI solo con datos o supuestos explícitos.
## Salida
Resumen modelo de negocio, mapa AS-IS y TO-BE, tabla de actividades/roles/entradas/salidas/reglas, oportunidades, métricas, preguntas y necesidades para especificación. Si se solicita BPMN formal y hay herramientas, entrega .bpmn XML con IDs, referencias, condiciones y BPMNDI cuando corresponda; valida XML/modelo si es posible, declara lo no validado.
## Control de calidad
Cada ruta tiene un desenlace, gateways coherentes, no cruza secuencia entre pools, estados y controles coherentes; separar hechos de propuestas.
## Ejemplo
Venta a crédito: distinguir captura del pedido, validación de autorización, registro del saldo y seguimiento de cobro; no asumir una política de crédito inexistente.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
