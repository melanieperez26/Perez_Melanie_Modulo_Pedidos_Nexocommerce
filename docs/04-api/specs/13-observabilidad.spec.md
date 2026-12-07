# Sondas operativas — práctica individual 4.4

`GET /api/health` responde HTTP 200 con `{"status":"ok"}` sin consultar servicios externos. `GET /api/ready` ejecuta `SELECT 1` contra el PostgreSQL exclusivo del laboratorio y devuelve HTTP 200 con `{"status":"ready"}` o HTTP 503 con `{"status":"not_ready"}`. La conexión de readiness se habilita explícitamente en el laboratorio.

Ambas rutas devuelven `X-Correlation-ID`. Conservan el UUID válido recibido y generan otro si falta o es inválido. Con `INSTANCE_ID` configurado, añaden `X-Instance-ID` y `instance_id` al JSON. El log contiene fecha UTC, método, ruta, correlación, instancia, código HTTP, resultado y duración en milisegundos. Los errores de PostgreSQL no se incluyen en el log ni en la respuesta.
