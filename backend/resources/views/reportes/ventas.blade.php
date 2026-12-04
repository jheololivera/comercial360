<!doctype html>
<html lang="es">
<meta charset="utf-8">
<title>Reporte resumido de ventas</title>
<style>
body { font-family: DejaVu Sans, sans-serif; color: #18253a; font-size: 12px; }
table { border-collapse: collapse; width: 100%; margin-top: 24px; }
td, th { border-bottom: 1px solid #dce3ec; padding: 10px; text-align: left; }
</style>
<h1>Reporte resumido de ventas</h1>
<p>{{ $periodo['desde'] }} al {{ $periodo['hasta'] }} · America/La_Paz · BOB</p>
@foreach (['vendedor' => 'Vendedor', 'cliente' => 'Cliente', 'producto' => 'Producto', 'categoria_id' => 'Categoría', 'marca_id' => 'Marca', 'metodo' => 'Pago', 'estado' => 'Estado'] as $clave => $etiqueta)
    @if(isset($filtros[$clave])) <p>{{ $etiqueta }} · {{ $filtros[$clave] }}</p> @endif
@endforeach
<table>
    <tr><th>Operaciones</th><td>{{ $totales->ventas }}</td></tr>
    <tr><th>Unidades</th><td>{{ $totales->cantidad }}</td></tr>
    <tr><th>Subtotal</th><td>{{ $totales->subtotal }} BOB</td></tr>
    <tr><th>Descuentos</th><td>{{ $totales->descuento }} BOB</td></tr>
    <tr><th>Total de operaciones filtradas</th><td>{{ $totales->total }} BOB</td></tr>
    <tr><th>Ticket promedio</th><td>{{ $totales->ticket }} BOB</td></tr>
</table>
<p>Los importes corresponden a las operaciones del historial según su fecha de venta. Las anulaciones figuran con su importe original.</p>
</html>
