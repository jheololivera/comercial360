# Catálogo comercial

## Operación

- **Administrador:** crea y edita productos, activa o desactiva registros, consulta el costo promedio, administra categorías, marcas y códigos, y usa la importación y exportación.
- **Vendedor:** consulta los productos activos, sus precios autorizados y existencias. Puede buscar por texto o código exacto. Las respuestas para este rol omiten el costo.
- **Disponibilidad:** «Con stock» indica existencias mayores a cero. «Stock bajo» indica existencias positivas iguales o inferiores al mínimo. «Agotado» indica cero existencias.
- **Escaneo:** un lector USB puede escribir en el buscador o en los campos de códigos y enviar el formulario con Enter. ZXing usa la cámara en localhost o HTTPS, con permiso del navegador. El escáner acepta una lectura por apertura y libera la cámara al detectar un valor o al cerrarse. El campo manual está disponible durante todo el flujo.

## Importación y exportación

En **Productos → Importar / exportar**, descarga la plantilla XLSX o CSV. Mantén su encabezado y usa una sola hoja con hasta 500 productos. El archivo admite hasta 2 MB. En CSV usa comas como delimitador y comillas para delimitar valores con comas.

- Crea primero las categorías y marcas. En el archivo usa sus nombres.
- Completa SKU, nombre, categoría, marca, ambos precios, stock mínimo, requiere serie y estado. Modelo, descripción, características y códigos son opcionales. Usa `1` o `0` para los booleanos y hasta dos decimales para los precios.
- **Características:** objeto JSON con valores de texto, por ejemplo `{"Capacidad":"250 L","Color":"Blanco"}`.
- **Códigos:** lista JSON de textos, por ejemplo `["00012345","00987654"]`. Conserva las comillas para mantener los ceros iniciales.
- Selecciona **Ver vista previa** y corrige las filas con errores. Después selecciona **Confirmar importación**. La vista previa válida se vincula al archivo y a la sesión durante 15 minutos.
- El servidor vuelve a validar el archivo al confirmar y guarda todo en una transacción. Un SKU o código ya existente impide confirmar el lote. Los productos nuevos comienzan con stock y costo promedio en cero.
- La exportación contiene los campos de la plantilla y los códigos asociados. XLSX conserva los textos explícitamente. CSV antepone un apóstrofo en campos de texto que podrían interpretarse como fórmulas al abrirlos en una hoja de cálculo.

## API

| Método y ruta bajo `/api/catalogo` | Acceso |
| --- | --- |
| GET `/productos` | Catálogo paginado, con parámetros `q`, `categoria_id`, `marca_id`, `disponibilidad` y `page` |
| GET `/productos/{id}`, GET `/productos/codigo?codigo=...` | Detalle y código exacto, según visibilidad por rol |
| POST `/productos`, PATCH `/productos/{id}` | Administrador |
| POST `/productos/{id}/codigos`, DELETE `/productos/{id}/codigos/{codigoId}` | Administrador |
| GET `/categorias`, GET `/marcas` | Usuario autenticado |
| POST `/{tipo}`, PATCH o DELETE `/{tipo}/{id}` | Administrador, para categorías y marcas |
| GET `/archivos/plantilla/{formato}`, GET `/archivos/exportacion/{formato}` | Administrador, XLSX o CSV |
| POST `/archivos/vista-previa`, POST `/archivos/importacion` | Administrador, multipart y confirmación explícita |

El CRUD aplica una lista de campos permitidos y rechaza `stock_actual` y `costo_promedio` si se incluyen en la solicitud.
