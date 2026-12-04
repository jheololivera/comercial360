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
