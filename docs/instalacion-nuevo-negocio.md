# Instalación para un negocio nuevo

1. Prepara PHP, Composer, Node y PostgreSQL siguiendo el [README](../README.md). Usa una base vacía, un `APP_KEY` exclusivo y variables de conexión del negocio guardadas fuera del repositorio. Cada instalación tiene su propia aplicación, host y base.
2. Instala dependencias desde los archivos de bloqueo y ejecuta `php artisan migrate` en `backend/`.
3. En una terminal interactiva, con PostgreSQL y sin usuarios en la instalación, ejecuta `php artisan comercial360:primer-administrador`. Ingresa nombre, correo y una contraseña única de 16 a 72 bytes de forma oculta. La repetición del comando después de crear un usuario se rechaza.
4. Ingresa como administrador, configura **Negocio** con nombre, NIT si corresponde, dirección, teléfono, condiciones, logo y papel térmico de 58 u 80 mm. La moneda operativa es BOB. Crea cuentas nominales para vendedores desde **Usuarios**.
5. Crea categorías, marcas, proveedores y productos. Importa únicamente archivos revisados. Registra inventario inicial una vez y usa la recepción y ajustes para movimientos posteriores.
6. Prueba antes con datos ficticios en una base separada. `comercial360:usuarios-locales` pertenece al entorno de desarrollo y el aprovisionamiento de producción se hace con el comando del primer administrador. Consulta [despliegue](despliegue.md) y [copias](backups.md).
