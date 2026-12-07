# Solicitudes — práctica individual 3.4

`POST /api/solicitudes` recibe JSON con `asunto`, obligatorio, de tipo texto y de hasta 255 caracteres. El endpoint académico no requiere autenticación en los entornos `local` y `testing`. Fuera de esos entornos devuelve HTTP 403. Las rutas existentes conservan sus controles de acceso.

- **201 Created**. Devuelve `success: true` y `data` con `id`, `asunto`, `created_at`, `updated_at` y `correlation_id`.
- **422 Unprocessable Content**. Devuelve el formato de errores de validación de la API.

La solicitud se guarda en una transacción SQLite. La demostración usa `backend/database/practica_34.sqlite` y el entorno de pruebas usa una conexión independiente en memoria.

Tras una inserción exitosa, la misma conexión registra un callback `afterCommit`. El callback emite `SolicitudCreada` después del commit externo. El evento contiene `solicitud_id`, `fecha` de creación en UTC con formato ISO 8601 y el UUID `correlation_id` que devuelve la API. Un fallo de inserción o un rollback impide su emisión.

`RegistrarAuditoria` y `NotificarResponsable` son listeners síncronos registrados por separado. Escriben, respectivamente, en `storage/logs/solicitudes-auditoria.log` y `storage/logs/solicitudes-notificaciones.log`. La notificación se simula mediante un registro local. Ninguno necesita el asunto.

Los listeners son independientes en su lógica y se ejecutan en el mismo despacho síncrono. Si uno lanza una excepción, Laravel puede interrumpir el despacho antes de ejecutar al siguiente. Como el commit ya se completó, la fila se conserva aunque la petición termine con un error HTTP. No hay reintento automático ni garantía de entrega ante un fallo posterior al commit.
