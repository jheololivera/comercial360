# Comercial360

Sistema de gestión comercial en BOB para negocios en Bolivia. Incluye una API Laravel 12, un frontend React 19 con Bootstrap, catálogo, compras, inventario, ventas, reportes y auditoría.

## Arranque local en PowerShell

Requisitos de desarrollo: PHP 8.2 con `pdo_pgsql`, `bcmath`, `zip` y `gd`, Composer 2, PostgreSQL 16 y Node.js 22.12 o superior en la rama 22. Si PHP está instalado en XAMPP, agrega su directorio al PATH de la sesión con `$env:Path = "C:\xampp\php;$env:Path"`.

En este equipo, activa ZIP y GD en la terminal de Laravel desde la raíz del repositorio con `$env:PHP_INI_SCAN_DIR = (Resolve-Path .local/php-conf).Path`. Para reproducir esa configuración en otra instalación de XAMPP, crea `.local/php-conf/catalog.ini` con una línea `extension=zip` y otra `extension=gd` para las extensiones que falten. Verifica con `php -m`.

En el entorno configurado se usa una instancia independiente de PostgreSQL en `127.0.0.1:55432`, con los datos en `.local/postgres` y la configuración en `backend/.env`. Desde la raíz, comprueba que la instancia esté activa:

```powershell
pg_isready -h 127.0.0.1 -p 55432 -d comercial360
```

Si el clúster del proyecto ya existe y está apagado, arráncalo con:

```powershell
pg_ctl -D .local/postgres -l .local/postgres.log -o '-h 127.0.0.1 -p 55432' -w start
```

Para otro entorno, crea una base independiente llamada `comercial360` y completa los campos `DB_*` de `backend/.env` con su host, puerto y credenciales. Conserva `SESSION_DRIVER=database`. Ajusta `DB_SSLMODE` según la instancia.

Primera terminal, desde la raíz:

```powershell
Set-Location backend
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Select-String -Quiet -LiteralPath .env -Pattern '^APP_KEY=base64:')) { php artisan key:generate }
php artisan migrate --no-interaction
php artisan serve --host=127.0.0.1 --port=8000
```

Segunda terminal, desde la raíz:

```powershell
Set-Location frontend
npm.cmd ci --legacy-peer-deps --engine-strict
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
npm.cmd run dev
```

Abre [Comercial360](http://127.0.0.1:5173) e ingresa con una cuenta de desarrollo. Como administrador, crea una categoría y una marca y luego registra un producto desde **Productos**. Desde su detalle puedes asociar un código y buscarlo por escaneo, lector USB o entrada manual. Como vendedor, comprueba que aparecen solo productos activos y que el detalle omite el costo. Para comprobar que la API responde, ejecuta `Invoke-RestMethod http://127.0.0.1:5173/api/health`.

### Cuentas de desarrollo

En este equipo las contraseñas generadas están en `.local/credenciales-desarrollo.txt`. Las cuentas son `admin@comercial360.test` y `vendedor@comercial360.test`. Desde `backend/`, usa `php artisan comercial360:usuarios-locales` para crearlas en una instalación local nueva y consultar las contraseñas en el momento de generarlas. El comando conserva las cuentas existentes y solo funciona con `APP_ENV=local` y una base PostgreSQL local llamada `comercial360`.

## Verificaciones

```powershell
# Desde backend/
composer validate --strict
composer check-platform-reqs
composer test
composer audit --locked
php artisan migrate:status

# Desde frontend/
npm.cmd test
npm.cmd audit
npm.cmd run build
```

Consulta [dashboard y reportes](docs/reportes.md), [punto de venta y notas](docs/ventas.md), [compras e inventario](docs/inventario.md), [catálogo e importación](docs/catalogo.md), [autenticación](docs/auth.md), [modelo de datos](docs/database.md), [progreso](docs/progreso.md) y [reglas del repositorio](AGENTS.md).

Para una instalación independiente, sigue la [guía de nuevo negocio](docs/instalacion-nuevo-negocio.md) y los manuales de [administrador](docs/manual-administrador.md) y [vendedor](docs/manual-vendedor.md). La [preparación de despliegue](docs/despliegue.md) incluye la topología de origen único. Consulta también [seguridad](docs/seguridad.md), [copias y recuperación](docs/backups.md) y [pruebas de aceptación](docs/pruebas-aceptacion.md).
