# Preparación del entorno de pruebas

La topología preparada usa Cloudflare Pages para React, Render para Laravel y Neon para PostgreSQL. Esta preparación es local. La aceptación de la infraestructura requiere verificar el dominio definitivo, HTTPS, cookies reales del navegador y recuperación sobre un entorno de pruebas autorizado.

## Cloudflare Pages

| Campo | Valor |
| --- | --- |
| Directorio raíz | `frontend` |
| Versión Node | `22.14.0` o una versión 22 compatible que cumpla el manifiesto |
| Comando | `npm ci --legacy-peer-deps --engine-strict && npm run build` |
| Salida | `dist` |
| Variable de ejecución | `API_ORIGIN=https://<backend>.onrender.com` |
| Secreto de ejecución | `COMERCIAL360_PROXY_KEY`, aleatorio de al menos 32 caracteres y compartido únicamente con Render |

Deja vacío `VITE_API_BASE_URL` para usar el origen de la SPA. Pages Functions reenvía `/api/*` y `/sanctum/csrf-cookie` a un origen HTTPS fijo, conserva `Origin`, `Referer` y los dos encabezados `Set-Cookie`, deshabilita el caché y rechaza redirecciones del origen. La clave se inyecta en el servidor y jamás usa un prefijo `VITE_`. Usa un dominio público exacto para cada ambiente. Si se habilitan despliegues de vista previa, deben tener backend, secreto y dominio de prueba propios.

La sesión queda asociada al host de Pages. Laravel emite cookies `Secure` y `SameSite=Lax`, con `HttpOnly` para la sesión y el token CSRF accesible a la SPA. Axios envía `X-XSRF-TOKEN`. La clave interna bloquea la API directa de Render, salvo la comprobación pública `/api/health`. Las sesiones, los límites de intentos y el CSRF se aplican también detrás del proxy. [Cloudflare Pages Functions](https://developers.cloudflare.com/pages/functions/routing/) · [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum)

## Render y Neon

El repositorio incluye `render.yaml`, `backend/Dockerfile` y `backend/docker/start.sh`. El contenedor compila las extensiones PHP requeridas y expone únicamente `public/`. Define:

| Variables | Uso |
| --- | --- |
| `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` | URL pública HTTPS de Pages |
| `APP_KEY` | Clave única por instalación, generada con Laravel y guardada de forma segura |
| `SANCTUM_STATEFUL_DOMAINS` | Host público exacto, sin esquema ni rutas |
| `COMERCIAL360_PROXY_KEY` | El valor del binding secreto de Pages de ese ambiente |
| `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Base independiente de Neon en el endpoint directo |
| `DB_SSLMODE=verify-full`, `PGSSLROOTCERT` | Validación del certificado y del nombre del servidor |
| `SESSION_DRIVER=database`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=null`, `SESSION_SAME_SITE=lax` | Sesión de origen único con cookies del host público |
| `CACHE_STORE=database`, `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning` | Contadores compartidos y registros del servicio |
| `CORS_ALLOWED_ORIGINS` | Vacío en esta topología. El navegador usa rutas relativas del mismo origen |

Antes de habilitar tráfico, ejecuta `php artisan migrate --force --no-interaction` mediante el paso previo de Render. Si el tipo de servicio no ofrece comandos previos, ejecuta las migraciones desde un entorno administrativo autorizado antes del arranque. El rol de migración necesita DDL. Con un rol operativo separado, concede solo los permisos requeridos por la aplicación y deja la auditoría en lectura e inserción. La salud HTTP valida el proceso. Verifica además una consulta autenticada para comprobar acceso a PostgreSQL.

Los logos vigentes nuevos y los de las notas históricas viven en PostgreSQL. Los archivos temporales de importaciones y generación de PDF se pueden perder al reiniciar una instancia. Si hay un logo legado en disco, migra su archivo al punto de montaje privado o vuelve a cargarlo desde **Negocio** antes de registrar ventas. [Render Blueprint](https://render.com/docs/blueprint-spec) · [Conexión segura a Neon](https://neon.com/docs/connect/connect-securely)

## Aceptación previa a abrir tráfico

1. Verifica el proceso con `/api/health` en Render y a través de Pages. Completa migraciones y aprovisiona el primer administrador desde una consola autorizada.
2. Con un navegador real, comprueba login, CSRF, cierre de sesión y acceso de vendedor desde Pages. Confirma ambas cookies como host-only y verifica que el acceso directo al API de Render responde 403.
3. Ejecuta los flujos de [aceptación](pruebas-aceptacion.md) con datos ficticios y comprueba que una nota conserva su logo después de reiniciar el contenedor.
4. Restaura una copia ficticia en otra base y compara sus datos. Conserva un procedimiento de reversión que priorice desactivar tráfico y restaurar en una base nueva.
