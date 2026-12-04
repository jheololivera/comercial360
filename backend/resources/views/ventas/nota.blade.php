<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Nota {{ $venta->numero }}</title>
<style>
    @page { margin: {{ $thermal ? '4mm' : '17mm' }}; }
    body { margin: 0; color: #0f172a; font-family: 'DejaVu Sans', sans-serif; font-size: {{ $thermal ? '8pt' : '10pt' }}; }
    h1 { margin: 0 0 2mm; font-size: {{ $thermal ? '12pt' : '23pt' }}; }
    h2 { font-size: {{ $thermal ? '10pt' : '13pt' }}; margin: 0 0 2mm; overflow-wrap: break-word; }
    p { margin: 0 0 1.4mm; overflow-wrap: break-word; }
    .muted { color: #475569; }
    .logo { max-width: {{ $thermal ? '36mm' : '48mm' }}; max-height: {{ $thermal ? '15mm' : '20mm' }}; margin-bottom: 3mm; }
    .header { border-bottom: 1px solid #94a3b8; padding-bottom: 3mm; margin-bottom: 3mm; }
    .state { color: #9f1239; font-weight: bold; border: 1px solid #9f1239; padding: 2mm; margin: 3mm 0; }
    .lines { width: 100%; border-collapse: collapse; margin: 3mm 0; table-layout: fixed; }
    .lines th, .lines td { padding: 2mm 1mm; vertical-align: top; overflow-wrap: break-word; }
    .lines th { background: #e2e8f0; text-align: left; }
    .lines td { border-bottom: 1px solid #cbd5e1; }
    .lines .number { text-align: right; }
    .thermal-item { border-bottom: 1px solid #cbd5e1; padding: 1.7mm 0; }
    .summary { padding-top: 3mm; page-break-inside: avoid; }
    .total { font-size: {{ $thermal ? '10pt' : '14pt' }}; font-weight: bold; }
    .legal { border-top: 1px solid #94a3b8; margin-top: 4mm; padding-top: 2mm; }
</style>
</head>
<body>
@php($negocio = $venta->negocio_historico)
@php($cliente = $venta->cliente_historico)
@php($pago = $venta->pagos->first())
<div class="header">
    @if($negocio['logo'])<img class="logo" src="{{ $negocio['logo'] }}" alt="Logo">@endif
    <h2>{{ $negocio['nombre'] }}</h2>
    @if($negocio['nit'])<p>NIT {{ $negocio['nit'] }}</p>@endif
    @if($negocio['direccion'])<p>{{ $negocio['direccion'] }}</p>@endif
    @if($negocio['telefono'])<p>{{ $negocio['telefono'] }}</p>@endif
</div>
<h1>NOTA DE VENTA</h1>
<p><strong>{{ $venta->numero }}</strong></p>
<p>{{ $venta->fecha->copy()->timezone('America/La_Paz')->format('d/m/Y H:i') }} · Vendedor: {{ $venta->vendedor }}</p>
@if($venta->estado === 'ANULADA')<p class="state">VENTA ANULADA</p>@endif
<p>Cliente: {{ $cliente['nombre'] }}</p>
@foreach(['documento' => 'CI/NIT', 'telefono' => 'Teléfono', 'correo' => 'Correo', 'direccion' => 'Dirección'] as $key => $label)
    @if(!empty($cliente[$key]))<p>{{ $label }}: {{ $cliente[$key] }}</p>@endif
@endforeach
@if($thermal)
    @foreach($venta->detalles as $linea)
        <div class="thermal-item">
            <p><strong>{{ $linea->nombre }}</strong> {{ $linea->modelo }}</p>
            <p>{{ $linea->cantidad }} × {{ $linea->precio_unitario }} = {{ $linea->subtotal }} {{ $negocio['moneda'] }}</p>
            @if($linea->unidades->isNotEmpty())<p>Series: {{ $linea->unidades->pluck('serie')->join(', ') }}</p>@endif
        </div>
    @endforeach
@else
    <table class="lines">
        <thead><tr><th style="width: 48%">Producto, modelo y series</th><th class="number" style="width: 10%">Cant.</th><th class="number" style="width: 20%">Precio</th><th class="number" style="width: 22%">Subtotal</th></tr></thead>
        <tbody>
        @foreach($venta->detalles as $linea)
            <tr><td><strong>{{ $linea->nombre }}</strong><br><span class="muted">{{ $linea->sku }} {{ $linea->modelo }}</span></td>
                <td class="number">{{ $linea->cantidad }}</td><td class="number">{{ $linea->precio_unitario }}</td><td class="number">{{ $linea->subtotal }}</td></tr>
            @foreach($linea->unidades->pluck('serie')->chunk(8) as $series)
                <tr><td colspan="4">Series: {{ $series->join(', ') }}</td></tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
@endif
<div class="summary">
    <p>Subtotal de lista: {{ $venta->subtotal }} {{ $negocio['moneda'] }}</p>
    <p>Descuento: {{ $venta->descuento }} {{ $negocio['moneda'] }}</p>
    <p class="total">Total: {{ $venta->total }} {{ $negocio['moneda'] }}</p>
    <p>Pago: {{ $pago->metodo }}</p>
    @if($pago->referencia)<p>Referencia: {{ $pago->referencia }}</p>@endif
</div>
@if($negocio['condiciones'])<p>{{ $negocio['condiciones'] }}</p>@endif
@if($negocio['pie'])<p>{{ $negocio['pie'] }}</p>@endif
<p class="legal">Documento comercial interno. No constituye factura fiscal.</p>
</body>
</html>
