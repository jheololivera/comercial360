<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Venta;
use App\Services\GestionCompras;
use App\Services\GestionVentas;
use App\Services\Inventario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private Producto $cable;

    private Producto $equipo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 21:00:00 UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->seller = User::factory()->create(['role' => UserRole::Seller, 'name' => 'Operador Uno']);
        $categoria = Categoria::create(['nombre' => 'Accesorios', 'nombre_normalizado' => 'accesorios']);
        $marca = Marca::create(['nombre' => 'Andes', 'nombre_normalizado' => 'andes']);
        $base = ['categoria_id' => $categoria->id, 'marca_id' => $marca->id, 'precio_venta' => '100.00', 'precio_minimo' => '0.00', 'stock_minimo' => 2];
        $this->cable = Producto::create($base + ['sku' => '0010', 'nombre' => 'Cable']);
        $this->equipo = Producto::create($base + ['sku' => '0020', 'nombre' => 'Equipo', 'requiere_serie' => true]);
        app(Inventario::class)->operacion([
            ['producto_id' => $this->cable->id, 'cantidad' => 3, 'costo_unitario' => '40.125000'],
            ['producto_id' => $this->equipo->id, 'cantidad' => 1, 'costo_unitario' => '55.25', 'series' => ['001']],
        ], 'INVENTARIO_INICIAL', 'Prueba', $this->admin->id);
        app(Inventario::class)->operacion([
            ['producto_id' => $this->equipo->id, 'cantidad' => 1, 'costo_unitario' => '77.75', 'series' => ['002']],
        ], 'AJUSTE_ENTRADA', 'Prueba', $this->admin->id);
    }

    private function ingresar(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->withSession(['user_version' => $user->session_version]);
    }

    private function venta(string $instante, ?Producto $producto = null, string $precio = '90.25', ?User $usuario = null): Venta
    {
        $this->travelTo(CarbonImmutable::parse($instante.' UTC'));
        $producto ??= $this->cable;

        return app(GestionVentas::class)->vender([
            'clave' => (string) Str::uuid(),
            'lineas' => [['producto_id' => $producto->id, 'cantidad' => 1, 'precio_unitario' => $precio, 'series' => $producto->requiere_serie ? ['001'] : []]],
            'pago' => $producto->requiere_serie ? ['metodo' => 'QR', 'confirmado' => true] : ['metodo' => 'EFECTIVO', 'recibido' => '100.00'],
        ], $usuario ?? $this->seller);
    }

    private function filtro(string $dia): string
    {
        return "?periodo=personalizado&desde={$dia}&hasta={$dia}";
    }

    public function test_dashboard_uses_local_boundaries_and_historical_costs(): void
    {
        $this->venta('2026-12-04 03:59:59');
        $this->venta('2026-12-04 04:00:00', $this->equipo, '80.00');
        $this->venta('2026-12-04 05:00:00');
        $this->cable->forceFill(['costo_promedio' => '20.00'])->save();
        $this->ingresar($this->admin);

        $datos = $this->getJson('/api/dashboard'.$this->filtro('2026-12-04'))->assertOk()
            ->assertJsonPath('indicadores.ventas', 2)
            ->assertJsonPath('indicadores.cantidad', 2)
            ->assertJsonPath('anterior.indicadores.ventas', 1)
            ->assertJsonPath('graficos.evolucion.0.nombre', '2026-12-04')
            ->assertJsonPath('inventario.bajos', 2)->json();
        foreach (['ingresos' => 170.25, 'costo' => 95.375, 'ganancia' => 74.875, 'margen' => 43.98, 'ticket' => 85.13] as $campo => $valor) {
            $this->assertEquals($valor, $datos['indicadores'][$campo]);
        }
        $this->assertEquals(97.75, $datos['inventario']['valor']);
        $this->assertEquals(90.25, $datos['cobros']['metodos'][0]['cobros']);
        $this->assertEquals(80, $datos['cobros']['metodos'][1]['cobros']);
        $this->getJson('/api/dashboard?periodo=personalizado&desde=2026-12-02&hasta=2026-12-01')->assertUnprocessable();
        $this->getJson('/api/dashboard?periodo=personalizado&desde=2020-01-01&hasta=2026-01-01')->assertUnprocessable();
    }

    public function test_void_and_cash_refund_are_reported_once_in_their_own_period(): void
    {
        $venta = $this->venta('2026-12-03 23:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-04 05:00:00 UTC'));
        app(GestionVentas::class)->anular($venta->id, $this->admin, 'Prueba');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 05:00:00 UTC'));
        app(GestionVentas::class)->reembolsar($venta->id, $this->admin, 'QR');
        $this->ingresar($this->admin);
        $original = $this->getJson('/api/dashboard'.$this->filtro('2026-12-03'))->assertOk()->json();
        $anulacion = $this->getJson('/api/dashboard'.$this->filtro('2026-12-04'))->assertOk()->assertJsonPath('indicadores.anuladas', 1)->json();
        $reembolso = $this->getJson('/api/reportes/cobros'.$this->filtro('2026-12-05'))->assertOk()->json();
        $this->assertEquals(90.25, $original['indicadores']['ingresos']);
        $this->assertEquals(-90.25, $anulacion['indicadores']['ingresos']);
        $this->assertEquals(-40.125, $anulacion['indicadores']['costo']);
        $this->assertEquals(-50.125, $anulacion['indicadores']['ganancia']);
        $this->assertEquals(90.25, $anulacion['cobros']['pendientes']);
        $this->assertEquals(0, $anulacion['cobros']['reembolsos']);
        $this->assertEquals(0, $reembolso['pendientes']);
        $this->assertEquals(90.25, $reembolso['metodos'][1]['reembolsos']);
        $this->assertEquals(-90.25, $reembolso['neto']);
        $this->getJson('/api/reportes/ventas'.$this->filtro('2026-12-03').'&estado=ANULADA')->assertOk()
            ->assertJsonPath('filas.data.0.numero', $venta->numero);
    }

    public function test_filter_sales_and_export_reports(): void
    {
        $venta = $this->venta('2026-12-04 05:00:00');
        $this->venta('2026-12-04 06:00:00', $this->equipo, '80.00');
        $this->ingresar($this->admin);
        $filtro = $this->filtro('2026-12-04').'&vendedor=Operador&cliente=final&producto=0010&metodo=EFECTIVO&estado=CONFIRMADA'
            .'&categoria_id='.$this->cable->categoria_id.'&marca_id='.$this->cable->marca_id;
        $datos = $this->getJson('/api/reportes/ventas'.$filtro)->assertOk()->assertJsonPath('totales.ventas', 1)
            ->assertJsonPath('filas.data.0.numero', $venta->numero)->json();
        $this->assertEquals(9.75, $datos['totales']['descuento']);

        $csv = $this->get('/api/reportes/ventas/exportacion/csv'.$filtro.'&page=99')->assertOk()->assertDownload('reporte-ventas.csv')->streamedContent();
        $this->assertStringContainsString($venta->numero, $csv);
        $this->assertStringContainsString('2026-12-04 01:00:00', $csv);
        $this->assertStringNotContainsString('QR', $csv);
        $xlsx = $this->get('/api/reportes/ventas/exportacion/xlsx'.$filtro)->assertOk()->assertDownload('reporte-ventas.xlsx')->baseResponse;
        $sheet = IOFactory::load($xlsx->getFile()->getPathname())->getActiveSheet();
        $this->assertSame($venta->numero, $sheet->getCell('A2')->getValue());
        $this->assertEquals(90.25, $sheet->getCell('J2')->getValue());
        $this->assertSame('n', $sheet->getCell('J2')->getDataType());
        $this->assertSame(2, $sheet->getHighestDataRow());
        $pdf = $this->get('/api/reportes/ventas/exportacion/pdf'.$filtro)->assertOk()->assertDownload('reporte-ventas.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $archivo = $this->get('/api/reportes/inventario/exportacion/xlsx'.$filtro)->assertOk()->assertDownload('reporte-inventario.xlsx')->baseResponse;
        $inventario = IOFactory::load($archivo->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('0010', $inventario->getCell('A2')->getValue());
        $this->assertSame(0, $inventario->getCell('F2')->getValue());
        $csv = $this->get('/api/reportes/inventario/exportacion/csv'.$this->filtro('2026-12-04').'&disponibilidad=sin_ventas')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Cable', $csv);
    }

    public function test_inventory_rotation_low_stock_and_negative_margins(): void
    {
        $venta = $this->venta('2026-12-04 05:00:00', precio: '0.00');
        $this->ingresar($this->admin);
        $filtro = $this->filtro('2026-12-04');
        $datos = $this->getJson('/api/reportes/rentabilidad'.$filtro.'&grupo=venta')->assertOk()
            ->assertJsonPath('totales.margen', null)->assertJsonPath('filas.data.0.id', $venta->id)->json();
        $this->assertEquals(-40.125, $datos['totales']['ganancia']);
        $this->getJson('/api/reportes/rentabilidad'.$this->filtro('2026-12-02'))
            ->assertOk()->assertJsonPath('totales.margen', null)->assertJsonCount(0, 'filas.data');
        $stock = $this->getJson('/api/reportes/inventario'.$filtro.'&disponibilidad=rotacion')
            ->assertOk()->assertJsonPath('filas.data.0.sku', '0010')->assertJsonPath('filas.data.0.vendidos', 1)
            ->assertJsonPath('filas.data.0.salidas', 1)->assertJsonPath('totales.bajos', 2)->json();
        $this->assertEquals(213.25, $stock['totales']['valor']);
        $this->getJson('/api/reportes/inventario'.$filtro.'&disponibilidad=sin_ventas')
            ->assertOk()->assertJsonPath('filas.data.0.sku', '0020')->assertJsonCount(1, 'filas.data');
        $perdida = $this->venta('2026-12-04 06:00:00', precio: '25.00');
        $filas = $this->getJson('/api/reportes/rentabilidad'.$filtro.'&grupo=venta')->assertOk()->json('filas.data');
        $this->assertEquals(-60.50, collect($filas)->firstWhere('id', $perdida->id)['margen']);
    }

    public function test_purchases_preserve_costs_and_show_cancellations_on_their_date(): void
    {
        $proveedor = Proveedor::create(['nombre' => 'Proveedor ficticio', 'activo' => true]);
        $servicio = app(GestionCompras::class);
        $compra = $servicio->guardar([
            'proveedor_id' => $proveedor->id, 'fecha' => '2026-12-03',
            'lineas' => [['producto_id' => $this->cable->id, 'cantidad' => 2, 'costo_unitario' => '20.25']],
        ], $this->admin->id, null, true);
        $servicio->confirmar($compra->id, $this->admin->id);
        $this->ingresar($this->admin);
        $datos = $this->getJson('/api/reportes/compras'.$this->filtro('2026-12-03'))->assertOk()
            ->assertJsonPath('totales.compras', 1)->assertJsonPath('proveedores.data.0.nombre', $proveedor->nombre)->json();
        $this->assertEquals(40.50, $datos['evolucion'][0]['total']);
        $this->assertEquals(20.25, $datos['filas']['data'][0]['costo_unitario']);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 05:00:00 UTC'));
        $servicio->anular($compra->id, $this->admin->id, 'Prueba');
        $this->getJson('/api/reportes/compras'.$this->filtro('2026-12-04'))->assertOk()
            ->assertJsonPath('anuladas.compras', 1)->assertJsonPath('cancelaciones.data.0.id', $compra->id);
    }

    public function test_operational_dashboard_is_personal_and_reports_are_admin_only(): void
    {
        $propia = $this->venta('2026-12-04 04:00:00');
        $ajena = $this->venta('2026-12-04 04:05:00', usuario: $this->admin);
        $this->getJson('/api/dashboard/operativo')->assertUnauthorized();
        $this->ingresar($this->seller);
        $this->getJson('/api/dashboard/operativo')->assertOk()
            ->assertJsonCount(1, 'ultimas')->assertJsonPath('ultimas.0.numero', $propia->numero)
            ->assertJsonMissing(['numero' => $ajena->numero])
            ->assertJsonMissingPath('indicadores.costo')->assertJsonMissingPath('indicadores.ganancia')
            ->assertJsonMissingPath('inventario.valor')->assertJsonMissingPath('alertas.0.costo_promedio')
            ->assertJsonPath('alertas.0.sku', '0010');
        foreach (['dashboard', 'reportes/ventas', 'reportes/compras', 'reportes/cobros', 'reportes/inventario', 'reportes/rentabilidad',
            'reportes/ventas/exportacion/pdf', 'reportes/inventario/exportacion/csv'] as $path) {
            $this->getJson('/api/'.$path)->assertForbidden();
        }
    }
}
