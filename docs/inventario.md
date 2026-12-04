# Proveedores, compras e inventario

## Flujo de recepción

1. Un administrador registra al proveedor y comprueba que el producto esté activo en el catálogo. Los proveedores con compras pueden desactivarse y conservan el historial.
2. En **Recepción**, el vendedor selecciona al proveedor, ingresa la fecha y agrega productos por código, nombre, modelo o SKU. Cada lectura intencional agrega una unidad. Para una cantidad grande se puede editar el campo Cantidad. En productos serializados, captura una serie diferente por unidad. El código comercial identifica el producto. La serie identifica la unidad.
3. El vendedor guarda un borrador físico y puede consultar sus propios registros. Si se desconoce el producto, solicita su alta al administrador. El administrador puede abrir el catálogo desde el formulario para dar de alta el producto y asociarle el código.
4. En **Compras**, el administrador abre el borrador, completa costos unitarios y guarda la revisión. Desde ese momento, el vendedor ya no puede editar ese borrador. El servidor calcula subtotales y total. Una compra iniciada por el administrador sigue el mismo flujo desde Nueva compra.
5. El administrador confirma la compra. El servidor bloquea la compra, el proveedor y los productos, registra las entradas y cambia el estado en una sola transacción. La compra confirmada conserva cantidades, costos y series.

## Inicial, ajustes y anulaciones

- En **Inventario → Inventario inicial**, registra el conteo físico antes del primer movimiento de cada producto. El ingreso manual y la importación comparten la misma protección contra duplicados.
- Para una carga masiva, descarga la plantilla XLSX. Usa las columnas `sku`, `cantidad`, `costo_unitario` y `series`. Conserva los SKU con ceros iniciales como texto. Para las series usa una lista JSON de textos como `["0001","0002"]`. Usa una hoja de hasta 200 filas y 2 MB. Genera la vista previa, corrige las filas observadas y confirma dentro de 15 minutos con el mismo archivo. El servidor valida otra vez antes de registrar el lote.
- En **Ajustes**, una entrada exige costo y motivo. Una salida exige motivo y comprueba que quede stock no negativo. Si el producto es serializado, se capturan las series concretas. Las unidades retiradas pasan a BAJA y mantienen su historial. Un ajuste de entrada puede corregir una baja previa conservando el costo histórico de la unidad. El costo ingresado se aplica a unidades nuevas.
- Una anulación exige motivo y es compensatoria. Solo procede si el último movimiento de cada producto pertenece a la entrada de esa compra y todas sus unidades siguen disponibles. Una unidad vendida, dada de baja o un movimiento posterior bloquea toda la anulación. El proveedor, la compra original y las unidades conservan su historial.

## Costos, permisos y consistencia

El costo promedio de productos no serializados se calcula con BCMath a seis decimales usando el stock anterior y los costos de entrada. Las salidas conservan el promedio mientras quede stock y lo restablecen a cero al agotarse. Una anulación válida restaura el promedio anterior a la compra. Las unidades serializadas mantienen su costo de adquisición individual. La valoración suma el valor de existencias no serializadas y los costos de las unidades disponibles. Los subtotales se redondean por línea a dos decimales y el total es la suma de esos subtotales.

Los bloqueos de producto siguen el orden de identificadores para reducir interbloqueos. Las operaciones multirenglón se revierten completas al fallar una línea. Cada unidad serializada genera su propio movimiento. Las operaciones iniciales y ajustes generan una referencia común para el lote. La compra vincula cada movimiento a su detalle. PostgreSQL bloquea actualizar o eliminar movimientos registrados, y las correcciones se materializan en movimientos nuevos. El catálogo mantiene el stock y costo fuera del CRUD y bloquea cambiar el control de series una vez que hay historial.

El vendedor consulta disponibilidad, sus recepciones, las series disponibles y los movimientos de productos activos. Las respuestas para ese rol omiten costos, subtotales, totales, valoración y motivos de movimientos. El administrador dispone de vistas financieras y de gestión. Las fechas de compra son fechas civiles y las marcas de tiempo se guardan con zona horaria. La interfaz presenta el historial en America/La_Paz.

## Verificación de PostgreSQL

Desde `backend/`, con las extensiones PHP y la instancia local descritas en el README:

```powershell
php tests/Integration/postgres_lab.php
```

La comprobación crea una base independiente en PostgreSQL local en el puerto 55432 o 55433. En ella crea un esquema temporal, verifica bloqueos reales, confirmaciones duplicadas, cambios de stock e inmutabilidad, y retira ese esquema al terminar. El laboratorio restaura una copia ficticia en una segunda base independiente.
