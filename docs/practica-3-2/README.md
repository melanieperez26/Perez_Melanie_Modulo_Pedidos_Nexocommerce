# Práctica 3.2 · Enrutamiento y distribución lógica de pedidos

## Objetivo y arquitectura

Distribuir eventos reales de pedidos a tres consumidores independientes mediante RabbitMQ. El **Message Filter** excluye los pedidos pendientes y el **Content-Based Router** selecciona un único destino según el tipo del evento.

```mermaid
flowchart LR
    A[API de pedidos] --> B[Transacción PostgreSQL]
    B -->|Commit| C[Publicador AMQP]
    C --> D[pedidos.eventos.entrada]
    D --> E[Validación]
    E -->|Válido| F[Message Filter]
    E -->|Inválido| I[Incidencias]
    F -->|Estado operativo| G[Content-Based Router]
    F -->|PENDIENTE| J[Registro de filtrado y ACK]
    G --> H[Exchange directo]
    H --> P[Producción]
    H --> R[Entrega]
    H --> U[Auditoría]
    H --> N[No enrutables]
```

## Contrato JSON v1

```json
{
  "message_id": "550e8400-e29b-41d4-a716-446655440000",
  "correlation_id": "550e8400-e29b-41d4-a716-446655440001",
  "tipo": "pedido.en_preparacion",
  "version": 1,
  "prioridad": 0,
  "ocurrido_en": "2026-11-25T21:00:00Z",
  "payload": {
    "pedido_id": 42,
    "estado": "EN_PREPARACION"
  }
}
```

Todos los campos mostrados son obligatorios. Ambos identificadores son UUID, `tipo` debe contener texto, `version` debe ser el entero `1` y `prioridad` debe ser un entero de `0` a `9`. La fecha es ISO 8601 con segundos y zona horaria. El ID del pedido es un entero positivo y el estado debe pertenecer al dominio de pedidos. Los mensajes de origen usan prioridad `0`. La prioridad forma parte del contrato y no configura el orden de entrega de las colas.

| Tipo | Estado coherente | Decisión y destino |
|---|---|---|
| `pedido.creado` | `PENDIENTE` | Filtrar con motivo `estado_pendiente`. |
| `pedido.en_preparacion` | `EN_PREPARACION` | `pedidos.produccion`. |
| `pedido.listo` | `LISTO` | `pedidos.entrega`. |
| `pedido.entregado` | `ENTREGADO` | `pedidos.auditoria`. |
| Tipo desconocido con contrato válido | Estado válido | Filtrar si es `PENDIENTE`. Para un estado operativo, enviar a `pedidos.no_enrutables`. |
| Contrato inválido o combinación incoherente | — | Registrar el motivo y enviar una incidencia sanitizada antes de aplicar el filtro. |

## Topología RabbitMQ

El exchange directo y durable es `pedidos.eventos.distribucion`. Las seis colas son durables y no tienen borrado automático.

| Cola | Exchange de entrada | Routing key | Función |
|---|---|---|---|
| `pedidos.eventos.entrada` | Exchange por defecto | `pedidos.eventos.entrada` | Entrada del productor, mediante el binding implícito de RabbitMQ. |
| `pedidos.produccion` | `pedidos.eventos.distribucion` | `produccion` | `pedido.en_preparacion`. |
| `pedidos.entrega` | `pedidos.eventos.distribucion` | `entrega` | `pedido.listo`. |
| `pedidos.auditoria` | `pedidos.eventos.distribucion` | `auditoria` | `pedido.entregado`. |
| `pedidos.no_enrutables` | `pedidos.eventos.distribucion` | `no_enrutables` | Tipos desconocidos que superan el filtro. |
| `pedidos.eventos.incidencias` | `pedidos.eventos.distribucion` | `incidencias` | Contratos inválidos y entregas rechazadas definitivamente. |

## Confirmación y fallos

- El publicador envía mensajes persistentes con `mandatory` y espera un *publisher confirm*. Un retorno, un NACK, un timeout o la ausencia de confirmación se trata como fallo. Para eventos válidos se mantienen los UUID en el JSON y en las propiedades AMQP.
- El consumidor de entrada usa ACK manual con prefetch de uno. Un mensaje filtrado se registra y se confirma sin publicar. Para uno enrutado o inválido, el ACK de entrada se emite tras confirmar la publicación al destino o a incidencias. La incidencia de contrato inválido contiene solo el resultado y un motivo fijo.
- Un fallo transitorio de procesamiento o publicación se reencola una vez si la entrega no estaba marcada como redelivery. Al repetirse, se rechaza sin reencolar. Un mensaje inválido recibido por un consumidor operativo se rechaza sin reintento. Las cuatro colas de trabajo usan quorum, límite de entrega de 2 y dead lettering al destino `incidencias`. Las colas terminales no están enlazadas a las colas de trabajo.
- El dead lettering del broker puede conservar el cuerpo original. Los logs de la aplicación omiten cuerpos inválidos y los valores libres de tipo desconocido. Mantén el acceso a la cola de incidencias limitado al personal que la opera.
- Si se pierde la conexión después de confirmar una publicación de salida y antes de completar el ACK de entrada, el mensaje puede volver a distribuirse con los mismos UUID. Un timeout también puede dejar incierto el resultado de la publicación. Los manejadores generan logs y no implementan deduplicación persistente ni garantizan procesamiento exactamente una vez. Se usa el dead lettering predeterminado del broker.
- Si la conexión de consumo se pierde, el comando termina con error. En modo continuo lo puede reiniciar un supervisor con espera entre intentos. `--once` espera hasta un segundo por una entrega y procesa como máximo una.

## Instrucciones de ejecución

Usar el contenedor y el vhost configurados para el laboratorio. La cuenta de declaración necesita permisos sobre los objetos de la 3.2.

1. Consultar nombres y conteos de colas, exchanges, bindings y políticas del vhost con `rabbitmqctl list_queues`, `list_exchanges`, `list_bindings` y `list_policies`. Conservar la referencia de la 3.1, incluida su DLQ, y comprobar que no haya objetos 3.2 con definiciones incompatibles.
2. Desde `backend`, ejecutar la declaración dedicada.

   ```powershell
   & 'C:/tools/php83/php.exe' -d extension_dir=C:/tools/php83/ext -d extension=sockets artisan laboratorio:declarar-topologia-eventos-pedido
   ```

   Las declaraciones son idempotentes con parámetros equivalentes y se limitan a los objetos de la tabla. Si existe una definición incompatible, RabbitMQ rechaza la declaración. Revisar el conflicto antes de repetir el comando. Una declaración anterior del mismo comando puede haberse aplicado. El comando no importa definiciones globales ni borra objetos.

3. Consultar nuevamente los metadatos del vhost. Verificar los cinco bindings del exchange y comprobar que la 3.1 conserve su topología y su DLQ sin purgarlas o consumirlas.
4. Desde `backend`, ejecutar un consumidor por terminal. Para una comprobación manual, usar `--once` y confirmar el conteo y el log de cada entrega.

   ```powershell
   $php32 = 'C:/tools/php83/php.exe'
   $opciones32 = @('-d', 'extension_dir=C:/tools/php83/ext', '-d', 'extension=sockets')
   & $php32 @opciones32 artisan laboratorio:consumir-eventos-pedido-entrada --once
   & $php32 @opciones32 artisan laboratorio:consumir-pedidos-produccion --once
   & $php32 @opciones32 artisan laboratorio:consumir-pedidos-entrega --once
   & $php32 @opciones32 artisan laboratorio:consumir-pedidos-auditoria --once
   ```

5. Para la demostración HTTP, usar una terminal dedicada con `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432` y `DB_DATABASE=nexocommerce_practica_individual_test`. Verificar la conexión efectiva del servidor antes del login. Desde `backend/public`, iniciar PHP directamente para que `sockets` esté habilitado en el proceso HTTP.

   ```powershell
   $env:APP_ENV = 'testing'
   $env:DB_CONNECTION = 'pgsql'
   $env:DB_HOST = '127.0.0.1'
   $env:DB_PORT = '5432'
   $env:DB_DATABASE = 'nexocommerce_practica_individual_test'
   $env:DB_URL = 'null'
   $env:APP_CONFIG_CACHE = Join-Path $env:TEMP ("nexo32-config-" + [guid]::NewGuid() + ".php")
   & 'C:/tools/php83/php.exe' -d extension_dir=C:/tools/php83/ext -d extension=sockets -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
   ```

6. Desde Postman, crear un pedido de laboratorio, registrar y aprobar su pago y avanzar por los tres estados operativos. Usar `X-Correlation-ID` para seguir el pedido. Procesar primero la entrada y luego solo la cola esperada para cada cambio. Los dos casos de contrato se publican por AMQP a `pedidos.eventos.entrada` con UUID nuevos. Consultar los logs desde `backend`.

   ```powershell
   Get-Content .\storage\logs\laravel.log -Tail 0 -Wait | Select-String 'pedidos\.eventos\.'
   ```

## Demostración manual con Postman y RabbitMQ

Las siguientes copias recortadas conservan los registros relevantes de la demostración manual. Los conteos y UUID de la sección siguiente pertenecen a una ejecución anterior mediante un auxiliar PHP.

| Caso | Resultado | Evidencia |
|---|---|---|
| CP01 · `EN_PREPARACION` | Enrutado y procesado por Producción. | [Registro de Producción](evidencias/cp01-produccion.png) |
| CP02 · `LISTO` | Enrutado y procesado por Entrega. | [Registro de Entrega](evidencias/cp02-entrega.png) |
| CP03 · `ENTREGADO` | Enrutado y procesado por Auditoría. | [Registro de Auditoría](evidencias/cp03-auditoria.png) |
| CP04 · Tipo desconocido | Estado `ENTREGADO` aceptado y enviado a no enrutables. | [Registro de tipo desconocido](evidencias/cp04-tipo-desconocido.png) |
| CP05 · `PENDIENTE` | El alta devolvió HTTP 201 y su evento se filtró con motivo `estado_pendiente`. | [Alta en Postman](evidencias/postman-alta-201.png) · [Registro de filtrado](evidencias/cp05-filtrado-pendiente.png) |
| CP06 · Sin `correlation_id` | Contrato inválido enviado a incidencias. | [Registro de contrato inválido](evidencias/cp06-contrato-invalido.png) |

Al cierre, entrada y las tres colas operativas tenían 0 mensajes listos. Las dos colas terminales tenían 2 cada una, incluido 1 mensaje previo en cada cola. La DLQ de la 3.1 conservaba 1 mensaje. [Vista de colas al cierre en RabbitMQ Management](evidencias/colas-al-cierre.png)

## Evidencia de activación y distribución real · 2026-11-25

El contenedor existente `nexo-async-practica-31-rabbitmq-1` estaba `running healthy` en el vhost `/`. Antes de la declaración no existían objetos de la 3.2. Ejecuté dos veces `laboratorio:declarar-topologia-eventos-pedido` con PHP 8.3.36 y `sockets`. Ambas invocaciones devolvieron código 0 y `Topologia 3.2 declarada.`. La inspección posterior confirmó las seis colas durables, el exchange directo durable y los cinco bindings. Entrada y las tres colas operativas eran quorum, con `x-delivery-limit=2` y dead lettering a `pedidos.eventos.distribucion` con clave `incidencias`. Las dos colas terminales eran classic.

### Comandos y método

- `docker inspect --format '{{.State.Status}} {{.State.Health.Status}}' nexo-async-practica-31-rabbitmq-1`.
- En el mismo contenedor, `rabbitmqctl -q list_queues -p / name type durable auto_delete arguments policy messages_ready messages_unacknowledged consumers`, `list_exchanges -p / name type durable auto_delete internal arguments`, `list_bindings -p / source_name destination_name routing_key arguments` y `list_policies -p /`.
- Desde `backend`, PHP 8.3.36 con `-d extension_dir=C:/tools/php83/ext -d extension=sockets`, seguido de `artisan laboratorio:declarar-topologia-eventos-pedido` dos veces. Para consumir se usó la misma invocación de PHP con los comandos de entrada, Producción, Entrega y Auditoría, según el caso, con `--once`.
- Un auxiliar PHP por entrada estándar publicó CP01 a CP05 mediante `PublicadorEventosPedidoRabbitMq::publicarEvento()`. CP06 se publicó con el transporte AMQP y el mecanismo de confirmación de la 3.2 para enviar deliberadamente el JSON sin `correlation_id` al consumidor. Los seis envíos fueron confirmados por el broker.
- Se consultaron los conteos de las seis colas de la 3.2 antes y después de publicar, tras el consumidor de entrada y, cuando correspondía, tras el consumidor operativo. Se admitió una espera acotada para la actualización del contador. Se comprobaron los eventos nuevos de `storage/logs/laravel.log` y los contadores acumulados de ACK de Management mediante `GET /api/queues/%2F/{cola}`.

### Casos observados

La cola de entrada pasó de 0 a 1 al publicar y de 1 a 0 al consumir en los seis casos. Las otras colas conservaron el conteo previo en cada caso, salvo el destino señalado. Tras cada comando finalizado se observaron 0 entregas sin ACK y 0 consumidores en las seis colas de la 3.2.

| Caso | Pedido ficticio | Correlation ID | Decisión y registros observados | Conteo de destino |
|---|---|---|---|---|
| CP01 | 32001 | `c8434402-8bc4-4a56-90ff-334a3fa59ced` | `enrutado` → Producción, luego `procesado` por `produccion`. | Producción 0 → 1 → 0. |
| CP02 | 32002 | `1a43760a-c664-48c2-bca0-837e3beb1a01` | `enrutado` → Entrega, luego `procesado` por `entrega`. | Entrega 0 → 1 → 0. |
| CP03 | 32003 | `bab3e823-76e9-4b97-b966-fb8ff57e2f2a` | `enrutado` → Auditoría, luego `procesado` por `auditoria`. | Auditoría 0 → 1 → 0. |
| CP04 | 32004 | `fff40774-b6f6-4c63-9023-d50ce9fcb429` | `tipo_desconocido`, estado `LISTO`. No se ejecutó un consumidor operativo. | `pedidos.no_enrutables` 0 → 1. |
| CP05 | 32005 | `956a7341-bd7c-48f2-bddf-73e81cb0e180` | `filtrado`, motivo `estado_pendiente`. | Sin cambios en destinos. |
| CP06 | 32006 | Ausente por diseño | `contrato_invalido`, motivo `message_id y correlation_id deben ser UUID.` Incidencia sanitizada sin UUID en el log. | `pedidos.eventos.incidencias` 0 → 1. |

Los `message_id` publicados, en el orden CP01–CP06, fueron `2b0f55c3-f587-40d2-ab78-ec96005d2ef8`, `54db1b50-5e9c-4673-b66c-4c8b42d077bc`, `7c28dfff-0e24-40c9-adce-5c1adf9c29f5`, `2de76ba4-36cc-4c0b-896b-2b078bff44b4`, `fcac5377-b8d2-4004-b65a-18464d0b4e4d` y `2b9a74ae-7a6c-4f2b-8d33-7f773f6f24ef`. En CP06 el ID identifica el envío del auxiliar, sin correlación persistida por el procesador de inválidos.

### Estado final de la ejecución con auxiliar PHP

- Management registró 6 ACK de entrada y 1 ACK por cada cola operativa, con 0 redeliveries. Entrada, Producción, Entrega y Auditoría quedaron vacías. CP04 y CP06 quedaron listos en sus respectivas colas terminales, con 0 ACK.
- Los siete registros de metadatos, bindings, política y conteos de la 3.1 coincidieron antes y después. `pedidos.notificaciones` mantuvo 0 listos y `pedidos.notificaciones.dlq` mantuvo 1 listo. Ambas tuvieron 0 sin ACK y 0 consumidores. No se inspeccionó el contenido de sus mensajes.
- El primer intento del auxiliar omitió el autoload de Composer y terminó antes de publicar. El siguiente envío de CP01 fue confirmado, pero el contador tardó en reflejarlo. Se amplió la espera de la comprobación y se procesó ese mismo envío sin republicarlo. No hubo cambios de código. La prueba no incluyó caídas deliberadas, por lo que no verifica reintentos reales.

## Integración con eventos reales · Etapa 4

`CrearPedidoDesdeCarrito` y `CambiarEstadoPedido` delegan en `PedidoRepositorioEloquent`, que despacha `PedidoCreado` y `EstadoPedidoCambiado` dentro de sus transacciones en la conexión predeterminada. `CrearAvisos` sigue ejecutándose en ese punto. El listener `PublicarEventoPedidoTrasCommit` construye el DTO al recibir el evento y registra exclusivamente la publicación mediante `Connection::afterCommit()` sobre esa conexión. Sin transacción activa no programa un envío. Laravel descarta el callback al revertir la transacción y espera el commit externo si está anidada.

| Evento | Estado | Tipo |
|---|---|---|
| `PedidoCreado` | `PENDIENTE` | `pedido.creado` |
| `EstadoPedidoCambiado` | `EN_PREPARACION` | `pedido.en_preparacion` |
| `EstadoPedidoCambiado` | `LISTO` | `pedido.listo` |
| `EstadoPedidoCambiado` | `ENTREGADO` | `pedido.entregado` |

Cada evento lleva un UUID nuevo como `message_id`. Conserva `X-Correlation-ID` si es un UUID válido o genera uno. Usa versión 1, prioridad 0 y una fecha UTC tomada al recibir el evento. El payload solo contiene el pedido y su estado.

El callback usa el publicador de `pedidos.eventos.entrada`. Si el envío falla, registra `pedidos.eventos.fallo_publicacion_post_commit` con los dos UUID, el pedido, el tipo y la clase de excepción. El fallo de publicación no se propaga al cliente ni provoca un rollback posterior. La confirmación AMQP ocurre de forma síncrona después del commit, por lo que puede añadir latencia a la respuesta.

Una caída entre el commit de PostgreSQL y la confirmación AMQP puede dejar el pedido persistido sin evento publicado. Si hay timeout, también puede quedar incierto si RabbitMQ recibió el mensaje. Esta etapa no incorpora Transactional Outbox ni persistencia para reintentar el envío.

**Comprobado en aislamiento:** 86 casos y 271 aserciones con PDO y transporte simulados. Las pruebas verifican commit externo, rollback, correlación, compatibilidad con `CrearAvisos` y publicación a la cola de entrada.

## Verificación con PostgreSQL · 2026-11-25

La configuración efectiva apuntó a `testing`, `pgsql`, `127.0.0.1:5432` y `nexocommerce_practica_individual_test`. La consulta de identidad confirmó el destino y el catálogo registró las ocho migraciones del repositorio. Se usó el esquema existente.

`backend/tests/Integracion/Pedidos/EventosPedidoPostCommitTest.php` verifica la configuración y la identidad física de ambas conexiones antes de crear fixtures. Usa usuarios, producto y categoría identificados por un UUID, toma los roles existentes como referencia de solo lectura y limpia por las claves de los fixtures. La segunda conexión observa el pedido y los avisos cuando se invoca el publicador simulado.

| Grupo ejecutado | Casos | Aserciones |
|---|---:|---:|
| Unitarias aisladas de la 3.2 | 86 | 271 |
| Integración con commits físicos y publicador simulado | 6 | 188 |
| Regresión de confirmaciones síncrona y asíncrona de la 3.1 | 14 | 61 |
| **Total aprobado** | **106** | **520** |

La integración verificó el alta y las tres transiciones, la correlación, la ausencia de publicación antes del commit externo, la visibilidad desde una segunda sesión cuando se invoca el publicador, y la reversión del alta y de un cambio de estado. Ante un fallo simulado, el alta devolvió HTTP 201 y se comprobaron la persistencia del pedido y los avisos, además del registro estructurado. Las validaciones y operaciones rechazadas no añadieron eventos ni avisos.

`PedidosTest`, `TraduccionPedidosHttpTest`, `NotificacionesTest`, `PagosTest` y `ResumenPedidoLaboratorioTest` se excluyeron de esta ejecución porque `RefreshDatabase` invoca `migrate:fresh` al inicializar la base. Las clases de concurrencia quedaron fuera por sus requisitos de `DatabaseMigrations` y `pcntl_fork`. Las pruebas automatizadas sustituyen AMQP por dobles. La demostración manual usa Postman, PostgreSQL de pruebas y RabbitMQ real, y queda fuera del total de PHPUnit.

## Archivos de la práctica

| Ruta | Archivos y responsabilidades |
|---|---|
| `backend/app/Aplicacion/Pedidos/Contratos/` | `PublicadorEventosPedidoInterface.php` define la publicación de origen y de salida. |
| `backend/app/Aplicacion/Pedidos/DTOs/` | `MensajeEventoPedidoDTO.php` serializa el contrato. `DecisionFiltroMensajePedidoDTO.php` representa la decisión y su motivo. |
| `backend/app/Aplicacion/Pedidos/Excepciones/` | `MensajeEventoPedidoInvalido.php` y `PublicacionEventoPedidoFallida.php` distinguen rechazos del contrato y fallos de publicación. |
| `backend/app/Aplicacion/Pedidos/Listeners/` | `PublicarEventoPedidoTrasCommit.php` captura y publica el evento después del commit. |
| `backend/app/Aplicacion/Pedidos/Servicios/` | `ValidadorMensajeEventoPedido.php`, `FiltroMensajePedido.php`, `EnrutadorMensajePedido.php` y `ProcesadorEntradaEventosPedido.php` ejecutan el flujo de entrada. `ManejadorEventoOperativoPedido.php` y los manejadores `ManejadorEventoProduccionPedido.php`, `ManejadorEventoEntregaPedido.php` y `ManejadorEventoAuditoriaPedido.php` procesan y registran cada destino. |
| `backend/app/Infraestructura/Servicios/` | `TopologiaEventosPedido.php` declara los objetos. `ConexionCanalEventosPedido.php` y `ConexionEventosPedidoRabbitMq.php` gestionan el canal. `PublicadorEventosPedidoRabbitMq.php` y `ConfirmarPublicacionEventoPedido.php` publican con confirmación. `ConsumidorEventosPedidoRabbitMq.php` y `LiquidarEntregaEventoPedido.php` consumen y liquidan cada entrega. |
| `backend/app/Console/Commands/` | `DeclararTopologiaEventosPedidoCommand.php` declara la topología. `ComandoConsumirEventosPedido.php` comparte la ejecución de `ConsumirEntradaEventosPedidoCommand.php`, `ConsumirProduccionEventosPedidoCommand.php`, `ConsumirEntregaEventosPedidoCommand.php` y `ConsumirAuditoriaEventosPedidoCommand.php`. |
| `backend/app/Dominio/Pedidos/Servicios/EstadosPedido.php` | Expone estados reutilizables y valida su pertenencia al dominio. |
| `backend/app/Providers/AppServiceProvider.php` | Registra el publicador y el listener post-commit de la 3.2. |
| `backend/tests/Unitarias/Pedidos/` | Pruebas de contrato, filtro, enrutador, flujo de entrada, manejadores, publicación, ACK, topología y post-commit con dobles. |
| `backend/tests/Integracion/Pedidos/EventosPedidoPostCommitTest.php` | Pruebas con commits físicos, segunda conexión y publicador simulado. |
| `backend/ROADMAP.md`, `docs/09-bitacora/bitacora-backend.md`, `docs/practica-3-2/` | Seguimiento, documentación y copias sanitizadas de la demostración. |
