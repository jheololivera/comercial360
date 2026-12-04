# Copias y recuperación

PostgreSQL contiene el catálogo, las operaciones, la auditoría y los logos nuevos. Las notas históricas guardan una copia de su logo. En instalaciones previas, el logo vigente puede seguir en `backend/storage/app/private/logos-negocio` o en el disco indicado por `VENTAS_LOGO_DISK`. Incluye esa carpeta con `-LogosLegados` mientras exista una referencia externa, o vuelve a cargar el logo para guardarlo en PostgreSQL.

## Generación

Instala las herramientas cliente de PostgreSQL de la misma versión principal que el servidor, o una compatible más nueva. Define `PGHOST`, `PGPORT`, `PGUSER`, `PGSSLMODE` y, cuando corresponda, `PGSSLROOTCERT`. Usa `PGPASSFILE` fuera del repositorio con acceso restringido a la cuenta ejecutora. En Neon usa el endpoint directo y la verificación TLS. Integra la clave de aplicación y otras variables operativas en el gestor de secretos bajo un procedimiento separado.

```powershell
$fecha = Get-Date -Format 'yyyyMMdd-HHmmss'
./scripts/Backup-Comercial360.ps1 -Base comercial360 -Destino "D:/copias/comercial360/$fecha"
# Si existe un logo legado, agrega -LogosLegados backend/storage/app/private/logos-negocio
```

Cada copia necesita una carpeta nueva. El script comprueba el código de salida de `pg_dump`, abre el catálogo del archivo con `pg_restore --list` y genera un manifiesto SHA-256. Considera completa la copia cuando el script devuelve éxito y existe el manifiesto. Conserva la carpeta en almacenamiento cifrado con acceso restringido y fuera de Git. El manifiesto comprueba integridad accidental. Usa únicamente copias de procedencia autorizada y un canal de almacenamiento confiable.

Para copias diarias, configura una tarea del Programador de tareas de Windows que ejecute este bloque bajo una cuenta dedicada, con el directorio inicial del repositorio y las variables PostgreSQL de esa cuenta. Usa una ruta de salida única por ejecución, conserva códigos de salida y revisa las alertas de fallo. Define la retención y practica la restauración periódicamente.

## Restauración de prueba

```powershell
./scripts/Restore-Comercial360.ps1 -Copia D:/copias/comercial360/20261204-020000 `
  -BaseNueva comercial360_restore_prueba_20261204
# Si la copia incluye logos, agrega -DestinoLogos D:/restauraciones/prueba/logos-negocio
```

El destino debe llamarse `comercial360_restore_…`. Se crea desde cero y se aborta si ya existe. El archivo se restaura en una transacción y se verifica la tabla de migraciones. La copia incluye datos de sesiones y usuarios. Usa una aplicación de prueba aislada con clave y host propios para comprobar una restauración ficticia. Para recuperación productiva, conserva la clave original en el gestor de secretos y revisa la revocación de las sesiones previas antes de abrir el servicio. Los propietarios y permisos de PostgreSQL se configuran aparte.

El laboratorio `php tests/Integration/postgres_lab.php` crea dos bases independientes en PostgreSQL local, ejecuta carreras en la de pruebas, verifica el respaldo y compara los datos y el logo ficticio de la base restaurada. Nunca se usa la base comercial como origen del laboratorio.
