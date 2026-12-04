# Pruebas de aceptación

Ejecuta las pruebas con datos ficticios. Laravel usa SQLite en memoria en la suite HTTP. El laboratorio PostgreSQL crea una base nueva para concurrencia y otra para recuperación.

| Escenario | Verificación local |
| --- | --- |
| A · Compra y venta | `AuditoriaTest` crea proveedor y producto, confirma compra, comprueba existencias, registra cliente, cobra y genera PDF. Contrasta costos e ingresos y enlaza auditoría con la respuesta HTTP |
| B · Series y reversión | `VentasTest` recibe dos series, vende una, rechaza una segunda venta de la misma serie, restaura stock al anular, confirma reembolso y comprueba el informe y los eventos |
| C · Última unidad | El laboratorio ejecuta dos trabajadores PostgreSQL con vendedores distintos. Solo uno confirma, con una sola salida, un pago, una venta y un evento. También verifica confirmación duplicada de compra, concurrencia de compras e idempotencia de venta |
| D · Restricciones | `AuditoriaTest`, `AccessTest`, `CatalogoTest`, `InventarioTest` y `ReportesTest` verifican rutas administrativas, recursos por propietario, costos, exportaciones y revocación |
| E · Importación y ajuste | `CatalogoTest` e `InventarioTest` importan archivos ficticios, exigen vista previa, rechazan repetir la confirmación y comprueban rollback, ajuste y trazabilidad |
| F · Nota histórica | `AuditoriaTest` modifica producto, cliente y negocio tras vender y comprueba el comprobante. `VentasTest` verifica A4 y térmicas de 58 y 80 mm, además de la moneda histórica |

```powershell
# En backend/
composer test
composer audit --locked
php tests/Integration/postgres_lab.php

# En frontend/
npm.cmd test
npm.cmd audit
npm.cmd run build
```

El laboratorio requiere PostgreSQL local en 127.0.0.1, puerto 55432 o 55433, una cuenta autorizada para crear bases aisladas y las herramientas cliente en el PATH. Acepta la configuración `DB_*` de la sesión. Para seleccionar PowerShell 7, define `COMERCIAL360_QA_POWERSHELL=pwsh.exe`. Su salida identifica las bases nuevas y la carpeta ignorada por Git. Puede usarse sobre un clúster descartable dedicado.

En un entorno de pruebas, repite A, B, D, E y F manualmente desde el navegador como administrador y vendedor. Verifica el foco al navegar por formularios, menús y tablas en anchos de escritorio y móvil. Realiza una impresión física por tamaño, y una lectura con cámara y lector USB reales.
