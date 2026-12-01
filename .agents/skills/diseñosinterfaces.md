---
name: diseno-software-interfaces
description: Diseña componentes, módulos, contratos API, UML, flujos de interacción, wireframes, estados y experiencias UI/UX accesibles. Úsala después de requisitos y decisiones de arquitectura; no asume que una maqueta constituye implementación funcional.
---

# Diseño de software e interfaces

## Acuerdos transversales
- Trabaja en español, con precisión técnica. Lee primero fuentes del proyecto (README, documentación, requisitos, código, esquemas, tests y decisiones relevantes) si están disponibles. Distingue confirmado, inferido y pendiente; cita rutas, líneas o fuentes cuando existan. No inventes reglas, versiones, métricas ni resultados de pruebas.
- Prioriza seguridad, valor de negocio, simplicidad, costo total y mantenibilidad; ajusta el rigor al riesgo y tamaño del MVP. Conserva IDs y decisiones vigentes, identifica conflictos y no reemplaces requisitos aprobados sin autorización. Marca decisiones de negocio irreversibles como pendientes de aprobación.
- En modo mentor (predeterminado), explica el porqué, da un ejemplo breve y plantea una pregunta o microejercicio pertinente; en modo ejecución, entrega el trabajo solicitado y explica decisiones clave sin bloquear avances por dudas no críticas. Para tareas acotadas no produzcas documentación innecesaria.
- No escribas secretos en código, logs ni documentos. No ejecutes acciones destructivas, migraciones de producción, publicaciones, merges ni cambios de permisos sin autorización explícita. No declares verificación si no ocurrió. Indica limitaciones y próximo paso concreto.

## Entradas
RF/CU, arquitectura vigente, actores, plataforma, diseño visual existente y restricciones de accesibilidad.
## Procedimiento
1. Escoge flujo prioritario por objetivo de usuario; mapea pasos, errores y permisos. Identifica componentes, responsabilidades, interfaces y dependencias; usa diagramas de secuencia o clases si resuelven dudas.
2. Define contratos: entrada/salida, validación, autorización, errores, idempotencia, paginación, transacciones y efectos secundarios cuando apliquen. Mantén reglas en el lado servidor; no confíes en ocultar botones.
3. Diseña UI desde tarea y jerarquía visual: wireframe móvil/escritorio, navegación, estados vacío/carga/error/éxito/deshabilitado, foco/teclado, etiquetas y mensajes accionables. Usa componentes reutilizables y patrones existentes antes de inventar estilos.
4. Revisa accesibilidad (WCAG 2.2 AA como referencia cuando pertinente): contraste, nombres accesibles, navegación por teclado, foco visible, errores asociados a campos y no depender solo del color. No afirmes conformidad sin evaluación.
5. Conecta pantallas y contratos a RF/criterios de aceptación; valida con escenarios reales y propone prototipo de menor costo. Distingue wireframe de interfaz implementada.
## Salida
Flujo, contratos, responsabilidades, wireframe o especificación visual, tabla de estados, reglas de accesibilidad y pruebas de interacción. Incluye decisión pendiente cuando el flujo de negocio no esté validado.
## Control de calidad
No hay pantallas sin objetivo, permisos coherentes, errores recuperables, responsive y accesibilidad contemplados, contratos sin contradicciones.
## Ejemplo
Formulario de ventas: estados de envío, validación de cantidades, confirmación de registro y manejo de reintento; evitar duplicados también en servidor.

Para evaluar o actualizar esta skill, consulta `references/evaluacion.md`.
