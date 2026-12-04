# Dashboard y reportes comerciales

## Acceso y verificación local

1. Arranca PostgreSQL, Laravel y Vite desde el [README](../README.md). Aplica las migraciones aditivas con `php artisan migrate` desde `backend/` si faltan.
2. Ingresa como administrador. En **Inicio**, elige un período y revisa los indicadores, los gráficos y el inventario actual. En **Reportes**, abre Ventas, Rentabilidad, Inventario, Compras o Cobros y reembolsos.
3. Con operaciones ficticias de desarrollo, registra una venta en efectivo y otra por QR. Filtra por vendedor o SKU, abre una nota desde Ventas y descarga el CSV, XLSX y PDF. Comprueba que los archivos conservan el filtro aunque cambies de página.
4. Anula una venta y consulta **Cobros y reembolsos** antes y después de registrar un reembolso efectuado. Usa días distintos si quieres comprobar la reversión y el reembolso en períodos diferentes.
5. Ingresa como vendedor. **Inicio** muestra las ventas propias confirmadas de hoy, sus unidades y ticket, hasta cinco ventas propias recientes, disponibilidad y alertas de productos activos, más accesos a nueva venta e inventario.

| Ruta GET bajo `/api` | Permisos |
| --- | --- |
| `/dashboard` | Administrador |
| `/dashboard/operativo` | Usuario autenticado. Consulta limitada a su propio identificador |
| `/reportes/ventas`, `/reportes/rentabilidad`, `/reportes/inventario`, `/reportes/compras`, `/reportes/cobros` | Administrador |
| `/reportes/ventas/exportacion/{xlsx,csv,pdf}` | Administrador |
| `/reportes/inventario/exportacion/{xlsx,csv}` | Administrador |
| `/ventas/{venta}` | Administrador o vendedor propietario |

Sanctum y la sesión activa protegen todas las rutas. La política de ventas aplica los permisos financieros en el servidor. La consulta operativa solo selecciona importes propios de venta y datos de existencias sin valoración ni costos.

## Períodos y filtros

- Hoy, ayer, esta semana desde el lunes, este mes, mes anterior y rango personalizado de hasta 366 días. Semana y mes en curso llegan hasta hoy. El período anterior comparable tiene la misma cantidad de días y termina justo antes del seleccionado.
- Los días civiles se interpretan en **America/La_Paz**. Las marcas de tiempo se filtran desde la medianoche local inicial incluida hasta la medianoche siguiente al último día excluida, con límites UTC. La fecha comercial de compra ya es un día civil.
- El reporte de ventas filtra por vendedor y cliente históricos, nombre histórico o SKU del producto, categoría, marca, método de pago y estado actual de la venta. Producto, categoría y marca deben coincidir en una misma línea. Cuando coincide, se cuentan la operación y todas sus líneas.
- El dashboard y los reportes de ventas, rentabilidad y cobros consolidan operaciones denominadas en **BOB** según el comprobante histórico. Las operaciones en otras monedas se consultan en el historial general de ventas con su moneda original.
- La paginación de la pantalla es de 20 filas. CSV y XLSX exportan todas las filas filtradas. El PDF A4 de ventas contiene el período, los filtros y el resumen de importes, unidades, descuentos y ticket. En XLSX, los códigos y nombres se conservan como texto. Los valores que superan la precisión de Excel también se conservan como texto.

## Fórmulas y fechas de reconocimiento

| Indicador | Criterio |
| --- | --- |
| Ingresos netos por ventas | Total negociado de cada venta en su fecha original menos el importe revertido en la fecha de anulación |
| Costo de mercadería vendida | Costo histórico de las líneas de venta menos el mismo costo en la fecha de anulación. Usa el costo guardado de la salida, calculado con el promedio de entonces o con la suma de costos de las series vendidas |
| Ganancia y margen bruto | Ingresos netos menos costo histórico. El margen es ganancia bruta dividida entre ingresos netos por 100, redondeada a dos decimales. Con ingresos netos iguales a cero el margen figura como **No aplicable** |
| Ventas, unidades y ticket en Inicio | Recuento de ventas registradas. Las unidades se presentan netas de anulaciones en el período. El ticket es el promedio del total de las ventas registradas en el período |
| Ventas anuladas | Recuento por fecha de anulación. En el reporte de historial se conserva la venta original y sus importes para consultar y exportar |
| Cobros en efectivo y QR | Suma de `pagos.importe` por método original y por fecha de registro del pago. En efectivo, el importe ya descuenta el cambio |
| Reembolsos confirmados y cobros netos | Las devoluciones se suman por fecha de confirmación y por el método con el que se devolvió el dinero. Los cobros netos restan esas devoluciones de los cobros del período |
| Reembolsos pendientes | Suma de importes revertidos hasta el cierre del período cuyo reembolso todavía no se había confirmado a ese corte, incluidas anulaciones de períodos previos |

Una venta de 100 BOB registrada el día 1, anulada el día 2 y reembolsada el día 3 produce un ingreso y cobro de 100 BOB el día 1, una reversión de ingresos y costos el día 2 y un egreso de 100 BOB el día 3. El original permanece en el historial. La anulación y el reembolso usan las marcas registradas por el flujo transaccional de ventas, cada una una sola vez. El reporte de cobros refleja movimientos registrados de cobros y devoluciones. El saldo de caja requiere apertura, cierre y otros movimientos.

Rentabilidad agrupa por producto, categoría, marca, vendedor o día. Los nombres y asignaciones del catálogo corresponden a la fecha de consulta. La vista de pérdidas brutas muestra las ventas cuyo costo histórico excedió sus ingresos, incluidas las operaciones a precio cero con margen no aplicable. Las cifras son ganancia bruta y excluyen gastos operativos e impuestos.

## Inventario y compras

- La valoración corresponde a las existencias actuales. Para productos serializados suma el costo de adquisición de las series disponibles. Para productos no serializados multiplica stock actual por costo promedio ponderado vigente. Incluye existencias de productos inactivos con stock. Las tarjetas de disponibilidad y alertas cuentan solo productos activos. Stock bajo significa stock positivo igual o inferior al mínimo. Agotado significa stock cero.
- Las entradas y salidas provienen de los movimientos de inventario dentro del período. La rotación ordena las unidades de ventas originadas en el período y vigentes a su cierre. **Sin ventas en el período** muestra productos sin ninguna venta de ese tipo.
- Compras agrupa las operaciones que siguen confirmadas por fecha comercial de compra y proveedor. El detalle conserva cantidades y costos históricos de las recepciones, incluidas las anuladas. La vista de anulaciones usa su propia fecha y muestra el importe original. Las adquisiciones son entradas de mercadería. El costo de mercadería vendida se reconoce desde el detalle histórico de las ventas. Los gastos operativos quedan fuera de estos reportes.

PostgreSQL realiza las agregaciones con columnas decimales e índices de fechas. Cada vista JSON usa una instantánea de solo lectura para que sus indicadores y tablas compartan el mismo estado. Recharts recibe totales y agrupaciones del servidor, con valores alternativos en tabla y estados vacíos. Los gráficos de categorías, productos y vendedores muestran hasta diez grupos. El reporte de rentabilidad permite consultar todos los grupos paginados.
