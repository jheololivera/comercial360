# Modelo de datos previsto

La fase 7 implementa `auditoria` como un historial de solo inserción, con actor opcional, fecha, módulo, acción, entidad, registro, motivo codificado, proyecciones JSONB y UUID de solicitud. Las claves de usuario restringen borrado. Índices por fecha, usuario, módulo, acción, solicitud y entidad permiten consultar y exportar eventos. PostgreSQL rechaza actualizar, borrar o truncar la tabla mediante un trigger. Las operaciones y eventos comerciales se confirman en la misma transacción. Los cambios administrativos directos de esquema quedan fuera de esa garantía.

La unidad monetaria de las nuevas ventas es BOB. Los importes y denominaciones históricas siguen en las instantáneas de cada venta. La configuración del negocio almacena el logo nuevo en PostgreSQL para que sobreviva reemplazos de instancia. Las notas ya emitidas conservan su propia copia y los logos legados se pueden respaldar por separado.

La fase 6 agrega índices sobre `ventas.fecha`, `ventas.anulado_en`, `ventas.reembolsado_en`, `pagos.registrado_en`, `compras.fecha`, `compras.anulado_en` y `movimientos_inventario.registrado_en`. Los reportes derivan sus resultados de las tablas transaccionales e históricas existentes. PostgreSQL filtra por rangos semiabiertos e interpreta los límites civiles de America/La_Paz en UTC. La rentabilidad usa `detalle_ventas.costo_total`, que conserva el costo promedio registrado al vender o la suma de costos individuales de `detalle_venta_unidades`. La valoración vigente usa `productos.costo_promedio` y las unidades en estado `DISPONIBLE`. Consulta las fórmulas y criterios en [Dashboard y reportes](reportes.md).

La fase 5 implementa `clientes`, `configuracion_negocio`, `ventas`, `detalle_ventas`, `detalle_venta_unidades` y `pagos`. El documento opcional del cliente es único y un cliente nulo representa al consumidor final. La venta conserva instantáneas JSONB del negocio y del cliente, el nombre histórico del vendedor, la clave de idempotencia por usuario, la huella del envío y el número de nota único. Cada detalle conserva precios y costos, y la tabla de unidades guarda la serie y el costo histórico individual. La relación con pagos admite ampliar el diseño cuando se autoricen pagos combinados. Mientras tanto, una restricción única garantiza un pago por venta. Las anulaciones conservan el pago original y guardan por separado la reversión contable y la confirmación del reembolso.

La fase 4 implementa `proveedores`, `compras`, `detalle_compras`, `unidades_producto` y `movimientos_inventario`. La compra refiere al proveedor y a los usuarios responsables. El detalle es único por compra y producto y conserva costo unitario, subtotal y costo promedio anterior. Cada serie es única por producto y apunta al detalle de origen cuando corresponde. El historial registra cantidades con signo, existencias anterior y posterior, responsable, fecha y referencia. PostgreSQL restringe el borrado de registros vinculados y rechaza la edición o eliminación de movimientos. El campo tipo admite incorporar ventas y devoluciones en una fase posterior.

La fase 2 implementa `users` con la tabla de Laravel ya incluida en el proyecto. Corresponde a la entidad `usuarios` del modelo comercial. La migración agrega rol restringido a ADMINISTRADOR o VENDEDOR, estado activo, versión de sesión e índice por rol y estado. PostgreSQL aplica unicidad del correo también al comparar en minúsculas. La tabla `sessions` de Laravel guarda las sesiones y permite revocarlas por `user_id`.

La fase 3 implementa `categorias`, `marcas`, `productos` y `codigos_barras`. Las categorías y marcas tienen un nombre normalizado único. Las claves foráneas impiden eliminar registros en uso. Los productos tienen SKU normalizado único, índices por categoría y marca y un índice compuesto para estado y orden de consulta. El código textual tiene unicidad global y la clave del producto está indexada. Los precios usan `numeric(14,2)` y el costo promedio `numeric(18,6)`. PostgreSQL valida precios y existencias mediante restricciones CHECK.

Las características usan JSONB como objeto de pares nombre–valor. Esto permite reutilizar el catálogo en distintos rubros sin agregar columnas por categoría. La API valida hasta 30 pares, con nombres de hasta 80 caracteres y valores de texto de hasta 250. El catálogo muestra estas características en el detalle. Los filtros se aplican a campos relacionales y de disponibilidad.

Este diseño guía las próximas migraciones. PostgreSQL es el motor de desarrollo y producción. Usa claves primarias bigint, claves foráneas indexadas en relaciones consultadas y borrado restringido para conservar historial. Usa `numeric(14,2)` para importes en BOB y una escala mayor para costos promedio antes del redondeo final. Usa cantidades enteras y restricciones CHECK para cantidades positivas, existencias no negativas y estados válidos. Guarda instantes en UTC con `timestamptz` y presenta fechas en America/La_Paz. Calcula períodos comerciales convirtiendo sus límites locales a UTC.

| Tabla | Campos y restricciones previstos |
| --- | --- |
| usuarios | Nombre, correo único, hash, rol administrador/vendedor, permiso de recepción y estado. |
| configuracion_negocio | Nombre, datos de contacto, dirección y configuración para notas. Una fila activa. |
| categorias | Nombre único y estado. |
| marcas | Nombre único y estado. |
| productos | Categoría y marca, SKU único, nombre, stock, costo promedio, precios de lista y mínimo, indicador de serie y estado. Mínimo menor o igual a lista. Índices por categoría y marca. |
| codigos_barras | Producto y código textual globalmente único, incluyendo ceros iniciales. |
| unidades_producto | Producto, recepción, serie textual, estado y costo real. UNIQUE por producto y serie e índice por producto y estado. |
| proveedores | Nombre, documento, contacto y estado. |
| compras | Proveedor, usuario, fecha, estado y total. Índice por fecha y proveedor. |
| detalle_compras | Compra, producto, cantidad y costo unitario histórico. |
| movimientos_inventario | Producto, usuario, fecha, origen, motivo, variación y stock anterior/posterior con CHECK de consistencia. Índice por producto y fecha. |
| clientes | Nombre, documento y contacto. Índice por documento. |
| ventas | Cliente opcional, usuario, fecha, número único de nota, total, estado, datos históricos del negocio/cliente y datos de anulación. Índice por fecha y estado. |
| detalle_ventas | Venta, producto, descripción histórica, cantidad, precio unitario validado y costo histórico. |
| detalle_venta_unidades | Detalle, unidad y costo histórico. UNIQUE por detalle y unidad. La disponibilidad de la unidad se bloquea y valida en la transacción, permitiendo una nueva venta después de una anulación. |
| pagos | Venta, método EFECTIVO o QR, importe positivo, referencia opcional y datos de registro. Fase de ventas con UNIQUE por venta hasta confirmar pagos combinados. |
| auditoria | Usuario, fecha, módulo, acción, entidad, identificador, motivo codificado, proyecciones JSONB y solicitud. Solo inserción desde la aplicación. |

Compras, ventas y anulaciones actualizan existencias con bloqueos de filas. La anulación se registra con movimientos compensatorios y estado, conservando el pago original y su reversión. Se valida el total pagado dentro de la transacción. La numeración de notas se asigna en el servidor con una secuencia y restricción UNIQUE.

Versiones posteriores incorporarán `cajas`, `sesiones_caja`, `movimientos_caja`, `categorias_gastos`, `gastos`, `garantias` y `reclamos_garantia`.
