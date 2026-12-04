# Registro de progreso

## Fase 1 · Base del proyecto

Laravel 12, React 19, Vite, Bootstrap, estructura modular, ruta de salud y proxy local verificados. PostgreSQL quedó configurado por entorno.

## Fase 2 · PostgreSQL, autenticación y usuarios · 3 de diciembre de 2026

- PostgreSQL 16.15 funciona en una instancia local dedicada en `127.0.0.1:55432`. La base `comercial360` tiene las cuatro migraciones aplicadas.
- Sanctum 4.3.2 autentica la SPA con cookies de sesión, CSRF y control de intentos. El administrador puede registrar y editar usuarios, controlar su acceso y asignar roles. La aplicación protege al último administrador y revoca las sesiones al desactivar cuentas.
- El frontend incluye ingreso, áreas protegidas, navegación por rol, gestión de usuarios y cierre de sesión.
- PHPUnit pasó 11 pruebas con 67 aserciones. Vitest pasó 6 pruebas y Vite completó la compilación. La integración HTTP a través del proxy confirmó CSRF, permisos, revocación persistente, protección del último administrador y cierre de sesión.
- Las credenciales generadas para las dos cuentas de desarrollo están en un archivo local excluido por Git. La configuración de cookies HTTPS y la creación inicial del administrador de producción se resolverán al preparar el despliegue.

## Fase 3 · Productos y catálogo comercial · 3 de diciembre de 2026

- Catálogo con productos, categorías, marcas, códigos de barras, características JSONB, búsqueda y filtros. El administrador edita productos y precios. El vendedor consulta productos activos con sus precios y disponibilidad.
- Importación y exportación XLSX y CSV con Laravel Excel, plantilla descargable, vista previa por fila y confirmación transaccional. Los productos nuevos empiezan con stock y costo promedio en cero.
- Escáner ZXing con entrada manual y compatibilidad con lectores USB que actúan como teclado. Pruebas simuladas cubren la supresión de lecturas repetidas y la liberación de la cámara. Queda por verificar con una cámara y un lector físicos.
- La migración quedó aplicada a PostgreSQL local. Una transacción revertida verificó JSONB, códigos textuales, stock inicial y el CHECK de precios. PHPUnit aprobó 22 pruebas con 167 aserciones. Vitest aprobó 13 pruebas y Vite compiló correctamente.
- La comprobación HTTP a través de Vite confirmó la consulta autenticada, la descarga XLSX y CSV del administrador y el rechazo de exportación para el vendedor.
- El inventario inicial se registrará mediante movimientos autorizados en la siguiente fase. El CRUD de catálogo protege el stock y el costo promedio frente a cambios directos.

## Fase 4 · Proveedores, compras e inventario · 3 de diciembre de 2026

- Proveedores con protección de registros vinculados. Recepción física por el vendedor y revisión financiera, confirmación y anulación por el administrador.
- Inventario inicial manual y XLSX con vista previa, ajustes con motivo, valoración, series e historial inmutable. Las compras y operaciones de stock actualizan existencias y costos dentro de transacciones.
- Dos migraciones aditivas aplicadas en PostgreSQL local, con siete migraciones en total. La prueba concurrente verificó una sola entrada para una confirmación duplicada, el stock y costo de compras paralelas, y el rechazo de una edición del historial.
- PHPUnit aprobó 31 pruebas con 288 aserciones. Vitest aprobó 19 pruebas y Vite compiló. La comprobación HTTP verificó rutas, plantilla y permisos de los dos roles.
- Queda pendiente comprobar cámara y lector USB físicos. El siguiente módulo previsto es el punto de venta, que deberá consumir las existencias y unidades mediante movimientos transaccionales.

## Fase 5 · Clientes, punto de venta y notas · 3 de diciembre de 2026

- Clientes, registro rápido desde el carrito, precios negociables, efectivo con cambio y QR con confirmación manual. La venta registra pago y descuenta existencias y series en la misma transacción.
- Historial por rol, anulación compensatoria y registro separado del reembolso efectuado. El vendedor consulta sus propias ventas sin costos ni ganancias.
- Configuración del negocio y notas históricas A4 y térmicas de 58 u 80 mm. Las muestras ficticias se renderizaron y revisaron visualmente en los tres formatos.
- La migración aditiva de ventas quedó aplicada a la instancia local. PHPUnit aprobó 39 pruebas con 395 aserciones. Vitest aprobó 25 pruebas y Vite compiló. La prueba concurrente de PostgreSQL verificó una sola salida para la misma serie y una sola venta por clave de confirmación. La comprobación HTTP verificó permisos y filtros.
- Queda por comprobar el flujo con cámara, lector USB e impresora físicos, y el uso de compartir PDF en dispositivos compatibles.

## Fase 6 · Dashboard y reportes comerciales · 4 de diciembre de 2026

- Inicio del administrador con indicadores financieros del período, inventario actual, gráficos responsive y comparación con el intervalo anterior. Inicio del vendedor con ventas propias, alertas de stock y accesos operativos.
- Reportes de ventas, rentabilidad, inventario, compras, cobros y reembolsos. Ventas exporta XLSX, CSV y PDF resumido. Inventario exporta XLSX y CSV. Los archivos respetan los filtros y requieren permiso de administrador.
- PostgreSQL agrega las operaciones con precisión decimal. La rentabilidad usa los costos históricos y reconoce cada reversión en su fecha de anulación. Cobros registra los reembolsos en la fecha de confirmación. Los criterios y permisos están en [Dashboard y reportes](reportes.md).
- Verificación previa con 39 pruebas de backend y 395 aserciones, 25 pruebas de frontend, compilación Vite y cinco comprobaciones PostgreSQL. Verificación final con 45 pruebas de backend y 494 aserciones, 30 pruebas de frontend y compilación Vite exitosa. PostgreSQL verificó las cinco comprobaciones anteriores y las agregaciones, filtros y agrupaciones de reportes en un esquema temporal. La migración de índices se aplicó al PostgreSQL local.
- Las notas de prueba generaron páginas A4 de 595,28 × 841,89 puntos, térmicas de 58 mm con 164,409 puntos de ancho y térmicas de 80 mm con 226,772 puntos de ancho. La impresión física queda pendiente.

## Fase 7 · Auditoría, integridad y preparación operativa · 4 de diciembre de 2026

- Línea base de 45 pruebas backend y 494 aserciones, 30 pruebas frontend y compilación Vite exitosa. Resultado final de 51 pruebas backend y 595 aserciones, 33 pruebas frontend, compilación Vite y comprobación de plataforma Composer aprobadas. Composer Audit y npm audit reportaron cero avisos en los archivos de bloqueo consultados.
- Auditoría transaccional con identificador de solicitud, proyecciones limitadas a datos operativos, protección de escritura mediante disparadores, vista y CSV administrativos. Se fijó BOB y se preservaron comprobantes históricos.
- Las carreras se verificaron en una base de pruebas PostgreSQL independiente. La restauración desde `pg_dump`/ `pg_restore` restauró diez migraciones, configuración, auditoría inmutable y un logo ficticio con hash idéntico.
- Docker local arrancó con PostgreSQL ficticio. Pasaron la comprobación de salud, el bloqueo de acceso directo, las cookies seguras del host, CSRF, login y auditoría. Wrangler compiló Pages Functions localmente. Render y Neon quedaron documentados para un entorno de pruebas autorizado.
- Vite 7.3.8 y Node 22.14.0 generaron un JavaScript inicial de 432,86 kB, 131,78 kB con gzip, frente a 429,62 kB y 130,82 kB en la línea base. El gráfico se carga por separado. Se redujo la consulta de logos en el historial de ventas y se agruparon búsquedas de inventario durante la vista previa. En Docker local, el dashboard vacío tuvo una mediana de 40,1 ms en cinco peticiones HTTP secuenciales.
- Se renderizaron y revisaron los tres formatos de nota. La extracción de texto confirmó que la nota A4 y la térmica de 58 mm regeneradas preservaban los datos originales y que la nueva nota térmica de 80 mm incorporaba la configuración posterior. Quedan pendientes las pruebas en los proveedores y con dispositivos físicos.
