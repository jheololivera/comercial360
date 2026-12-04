# Registro de progreso

## Fase 1 · Base del proyecto

Laravel 12, React 19, Vite, Bootstrap, estructura modular, ruta de salud y proxy local verificados. PostgreSQL quedó configurado por entorno.

## Fase 2 · PostgreSQL, autenticación y usuarios · 3 de diciembre de 2026

- PostgreSQL 16.15 funciona en una instancia local dedicada en `127.0.0.1:55432`. La base `comercial360` tiene las cuatro migraciones aplicadas.
- Sanctum 4.3.2 autentica la SPA con cookies de sesión, CSRF y control de intentos. El administrador puede registrar y editar usuarios, controlar su acceso y asignar roles. La aplicación protege al último administrador y revoca las sesiones al desactivar cuentas.
- El frontend incluye ingreso, áreas protegidas, navegación por rol, gestión de usuarios y cierre de sesión.
- PHPUnit pasó 11 pruebas con 67 aserciones. Vitest pasó 6 pruebas y Vite completó la compilación. La integración HTTP a través del proxy confirmó CSRF, permisos, revocación persistente, protección del último administrador y cierre de sesión.
- Las credenciales generadas para las dos cuentas de desarrollo están en un archivo local excluido por Git. La configuración de cookies HTTPS y la creación inicial del administrador de producción se resolverán al preparar el despliegue.
