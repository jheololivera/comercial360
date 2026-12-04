# Comercial360

- Mantén un monolito modular en Laravel 12 con API REST y frontend independiente en React 19, Vite, Bootstrap 5 y PostgreSQL. Usa Form Requests, políticas, servicios y recursos API cuando corresponda.
- Respeta el alcance de cada fase. Revisa los archivos existentes antes de editar. Ejecuta pruebas y documenta resultados reales. Solicita autorización para commits, push, despliegues o instalaciones globales. Evita operaciones destructivas y `migrate:fresh` sobre bases reales.
- Autoriza en el servidor. El administrador gestiona costos, precios, ajustes y anulaciones. El vendedor opera dentro de sus permisos y nunca recibe costos ni ganancias, incluidas las respuestas API.
- Protege credenciales con hash seguro, Sanctum, rate limiting en autenticación, CORS restringido y HTTPS en producción. Excluye secretos de Git, seeders y auditoría. Desactiva el modo debug en producción.
- Valida importes, permisos, precios mínimos y disponibilidad en el servidor. Usa transacciones y bloqueos de filas en compras, ventas y anulaciones. Impide stock negativo, códigos duplicados y doble venta de unidades serializadas.
- Conserva historial de movimientos, precios y costos. Usa costo real para unidades serializadas y promedio ponderado para el resto. Las anulaciones revierten existencias y los efectos económicos una sola vez, con auditoría y conservación del registro original.
- Las ventas son al contado en efectivo o QR con verificación manual. Exige que el pago coincida con el total. Incorpora pagos combinados solo tras confirmación explícita.
- Emite notas de venta únicas y reproducibles en PDF A4 y térmico, identificadas como comprobantes no fiscales. Usa BOB y presenta fechas en America/La_Paz con almacenamiento UTC.
- Mantén documentación en `docs/` y el arranque local en `README.md`. Verifica compatibilidad antes de instalar dependencias y conserva los archivos de bloqueo.
