# Autenticación y usuarios

La SPA se autentica con sesiones de Laravel Sanctum respaldadas por PostgreSQL. El navegador recibe una cookie de sesión HttpOnly y otra cookie XSRF que Axios usa para enviar la cabecera `X-XSRF-TOKEN`. Antes de iniciar o cerrar sesión, la SPA solicita `GET /sanctum/csrf-cookie`. Laravel regenera el identificador al iniciar la sesión y lo invalida al cerrar. La sesión vence tras 120 minutos de inactividad por defecto.

Las contraseñas se guardan con el hash bcrypt de Laravel. El inicio tiene un límite de 30 solicitudes por minuto por IP y cinco intentos fallidos por minuto por correo e IP. Un correo desconocido, una contraseña incorrecta y una cuenta desactivada reciben la misma respuesta de credenciales inválidas.

| Método y ruta | Acceso |
| --- | --- |
| GET /sanctum/csrf-cookie | Inicializa la sesión y entrega la cookie XSRF |
| POST /api/auth/login | SPA con sesión y CSRF válidos |
| GET /api/auth/me | Cuenta activa autenticada |
| POST /api/auth/logout | Cuenta activa autenticada y CSRF |
| GET, POST /api/users | Administrador activo |
| PATCH /api/users/{user} | Administrador activo |

La política de usuarios valida el rol en el backend. Al desactivar una cuenta o cambiar su contraseña, el servidor elimina sus sesiones registradas y aumenta la versión de sesión. Una sesión iniciada con una versión anterior se rechaza aunque la cuenta se reactive. PostgreSQL serializa las modificaciones de acceso con un bloqueo transaccional y bloquea la fila editada. La aplicación rechaza desactivar o degradar al último administrador activo. La API conserva las cuentas con el mecanismo de activación y desactivación.

## Orígenes y cookies

En desarrollo, usa `http://127.0.0.1:5173`. Vite reenvía `/api` y `/sanctum` a Laravel. Para las solicitudes con sesión, Sanctum debe reconocer el host y puerto del frontend en `SANCTUM_STATEFUL_DOMAINS`.

Para un despliegue futuro, sirve ambos bajo el mismo origen mediante proxy o bajo subdominios del mismo dominio. Con dos subdominios, configura `VITE_API_BASE_URL` con el origen HTTPS del backend, `CORS_ALLOWED_ORIGINS` con el origen HTTPS exacto del frontend, `SANCTUM_STATEFUL_DOMAINS` con el host del frontend y `SESSION_DOMAIN` con el dominio compartido. En producción usa `SESSION_SECURE_COOKIE=true` y `APP_DEBUG=false`. El aprovisionamiento inicial de un administrador de producción queda para la fase de despliegue.
