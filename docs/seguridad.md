# Auditoría técnica y de seguridad

## Hallazgos y correcciones

| Severidad | Hallazgo | Corrección o estado |
| --- | --- | --- |
| ALTO | Las operaciones clave carecían de un historial central consistente | Auditoría con filas de solo inserción y correlación por solicitud. Las escrituras comerciales y sus eventos comparten la transacción. Vista y exportación exclusivas de administración |
| ALTO | Configurar otra divisa permitía registrar nuevas operaciones fuera de la unidad monetaria prevista | BOB fijado en la validación, el servicio y la configuración del negocio. Se conservan importes y monedas históricas y se excluyen divisas ajenas de los resultados consolidados |
| ALTO | El entorno de publicación carecía de un mecanismo probado para usar las cookies de Sanctum desde un mismo origen | Proxy exclusivo desde Pages y validación de ingreso en Render. HTTP, cookies y CSRF comprobados localmente. La comprobación final en los proveedores y el navegador de destino sigue pendiente |
| ALTO | Faltaba una prueba restaurable que incluyera base y archivos | Copia con manifiesto SHA-256 y restauración transaccional en una base nueva. El laboratorio comparó datos y logo ficticio |
| MEDIO | Un logo actualizado dependía del disco de una instancia y se cargaban logos históricos en listados | Los logos nuevos se guardan en PostgreSQL. El listado selecciona la moneda y el tamaño sin traer la imagen. Compatibilidad conservada con logos legados |
| MEDIO | Un cambio de rol o correo podía transferir privilegios a una sesión existente | Revocación de sesiones y actualización de su versión ante cambios de rol, correo, contraseña y estado |
| MEDIO | Una excepción de base de datos podía incluir parámetros en logs de producción | Registro de clase/código y solicitud, respuesta genérica para errores internos de API y referencia de soporte |
| BAJO | Un envío de recepción podía entrar dos veces antes de deshabilitar visualmente el formulario | Bloqueo inmediato en el componente. Las confirmaciones siguen protegidas por transacción y estado |

## Garantías y alcance

La tabla `auditoria` contiene identidad del actor cuando está disponible, fecha del servidor, módulo, acción, entidad, identificador, motivo codificado y proyecciones explícitas anteriores o posteriores. El UUID es generado por Laravel y se devuelve como `X-Request-ID`. Los intentos inválidos o de credenciales rechazadas que alcanzan el controlador de login quedan registrados sin correo, contraseña, IP ni token. Los rechazos previos del perímetro, CSRF o limitador global se observan en los registros de infraestructura. Los motivos de texto libre permanecen en su registro comercial original y la auditoría indica dónde consultarlos.

Los servicios producen eventos al confirmar operaciones. Los rechazos y reintentos idempotentes conservan la auditoría de la única operación confirmada. Los registros previos a la fase conservan sus historiales comerciales originales. Una escritura administrativa externa directa sobre tablas de negocio queda fuera de la instrumentación del servicio.

La aplicación expone solo lectura y CSV para auditoría. PostgreSQL rechaza `UPDATE`, `DELETE` y `TRUNCATE` con un trigger. Las pruebas SQLite también impiden cambios y borrados ordinarios. El dueño de las tablas o un superusuario puede modificar el esquema, desactivar el trigger o reemplazar la base. Para producción, separa los roles de migración y ejecución, limita permisos de infraestructura y conserva backups bajo control independiente. Una auditoría completa frente a administradores de base requeriría un destino de solo anexado fuera de su control.

Se revisaron Sanctum, cookies de sesión, CSRF, CORS, rate limiting, políticas, acceso directo a identificadores, validación de campos y archivos, SQL parametrizado, salida escapada, exportación y tratamiento de errores. PHPUnit verifica permisos de vendedor para recursos financieros y por propietario. Los avisos de Composer y npm se consultaron contra los archivos bloqueados. Cualquier cambio de dependencias o ambiente requiere repetir estas verificaciones.

## Pendientes para producción

- **ALTO para abrir tráfico real.** Completar aceptación con los dominios finales de Pages y Render, TLS y roles de Neon, expiración y revocación de sesión con navegador real y restauración supervisada.
- **MEDIO.** Revisar privilegios efectivos de Neon, cuotas, política de retención y volumen real de reportes, exportaciones y logos. El contenedor y los perfiles de navegador se validan primero con datos ficticios.
- **BAJO.** Confirmar cámara, lector USB e impresora térmica físicos, además de la experiencia en celulares reales.
