# Clientes, punto de venta y notas

## Registrar una venta

1. Arranca PostgreSQL, Laravel y Vite siguiendo el README. Usa una cuenta local y productos activos con stock. Para un producto serializado, primero registra una unidad disponible desde Inventario.
2. En **Punto de venta**, busca por nombre, SKU o modelo, o ingresa el código comercial con teclado o lector USB y pulsa Enter. La cámara está disponible desde **Escanear producto**. El carrito permite modificar cantidades y quitar productos.
3. Ingresa el precio negociado dentro del rango entre el precio mínimo y el de lista. En un producto serializado usa **Ver series disponibles**, selección manual o escaneo de serie. El carrito no reserva existencias. Si la disponibilidad cambió, usa **Actualizar disponibilidad** y corrige las líneas observadas.
4. Usa **Consumidor final** o busca por nombre, documento o teléfono. **Nuevo cliente** registra y selecciona al cliente sin salir del carrito. El administrador tiene además la pantalla Clientes para editar datos.
5. En efectivo, registra el dinero recibido y comprueba el cambio. En QR, verifica el ingreso por tu cuenta y marca **Confirmo que recibí el pago QR**. La referencia es opcional. Selecciona **Confirmar venta**.
6. En caso de confirmación incierta, reintenta desde el mismo navegador. El punto de venta conserva el mismo envío en memoria y, cuando está disponible, en el almacenamiento de sesión por usuario para sobrevivir una recarga. Consulta el historial para comprobar la venta.

## Nota y configuración

El administrador puede editar **Negocio** y subir un logo PNG o JPEG de hasta 512 KB. Define el ancho térmico de 58 u 80 mm. La moneda por defecto es BOB. Cambiar la moneda denomina las nuevas ventas y no convierte importes de catálogo ni historiales. Antes de cambiarla, revisa los importes expresados en la nueva moneda. El almacenamiento del logo usa `VENTAS_LOGO_DISK` y por defecto el disco privado local de Laravel. Usa un disco persistente al desplegar.

Desde la venta confirmada o desde **Ventas → Ver venta**, selecciona **Ver nota** y formato **A4** o **Térmico**. La aplicación permite ver el PDF, descargarlo o imprimirlo. Usa el ancho configurado al elegir el papel en la impresora. El formato térmico pagina si el contenido supera el largo de la página. Si el navegador no imprime desde la vista integrada, usa **Abrir PDF** y la opción de impresión del visor. Si el dispositivo admite compartir archivos, usa **Compartir PDF**. También puedes descargar el archivo para adjuntarlo manualmente en WhatsApp.

El comprobante conserva los datos históricos de negocio, logo, cliente, vendedor, productos, precios, series y pago. Los cambios posteriores se aplican a notas nuevas. Reimprimir una venta anulada agrega una marca de estado. Todas las notas incluyen la aclaración comercial y no fiscal.

## Anulación y reembolso

En el historial, el administrador puede anular una venta indicando motivo y confirmándolo. Se restaura el stock con movimientos nuevos. Para mercadería no serializada, las unidades que regresan se valoran al costo histórico de la salida y se recombinan con el inventario actual. Las series pasan de VENDIDA a DISPONIBLE y mantienen su identidad.

La anulación registra una reversión contable y conserva el pago original. Si corresponde devolver dinero, hazlo por el medio acordado. Luego selecciona **Registrar reembolso efectuado** e indica el método. El importe se toma del total original y el registro solo se permite una vez. La aplicación no envía dinero ni consulta al banco.

## Implementación

- PostgreSQL bloquea productos por identificador y las unidades por identificador dentro de la misma transacción. Inventario, series, venta, pago e historial se confirman o revierten juntos. BCMath calcula importes y costos decimales. El frontend solo estima el total en centavos enteros.
- El bloqueo transaccional por usuario y UUID, la restricción única y la huella del envío impiden duplicados. Un reintento con el mismo contenido devuelve el mismo número. El número de venta se deriva del identificador asignado por la base en la misma transacción.
- El diseño relaciona la venta con pagos. Una restricción única por venta aplica la modalidad actual de un único pago al contado. El efectivo recibido y el cambio son datos informativos. El ingreso registrado es el total de la venta.
- Los vendedores acceden a sus propias ventas y notas. Sus recursos omiten el costo histórico y la ganancia. Los administradores acceden a todas y pueden filtrar por vendedor; los filtros de fecha interpretan días de America/La_Paz.
- DomPDF genera el comprobante con acceso remoto deshabilitado. Cada venta conserva una copia del logo y de la configuración para poder reproducir la nota aunque cambie el archivo vigente.

## Pruebas

Desde `backend/`, ejecuta `composer test` y `php tests/Integration/postgres_inventory.php`. La prueba de concurrencia usa un esquema temporal en el PostgreSQL local aislado y lo retira al finalizar. Desde `frontend/`, ejecuta `npm.cmd test` y `npm.cmd run build`.
