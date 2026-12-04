<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Inventario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VentasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private Producto $normal;

    private Producto $serial;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');
        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->seller = User::factory()->create(['role' => UserRole::Seller, 'name' => 'Vendedor de prueba']);
        $this->asUser($this->seller);
        $category = Categoria::create(['nombre' => 'Accesorios', 'nombre_normalizado' => 'accesorios', 'activo' => true]);
        $brand = Marca::create(['nombre' => 'Marca de prueba', 'nombre_normalizado' => 'marca de prueba', 'activo' => true]);
        $fields = ['categoria_id' => $category->id, 'marca_id' => $brand->id, 'precio_venta' => '100.00', 'precio_minimo' => '80.00'];
        $this->normal = Producto::create($fields + ['sku' => 'A-1', 'nombre' => 'Cable reforzado', 'modelo' => 'CR-20']);
        $this->serial = Producto::create($fields + ['sku' => 'B-1', 'nombre' => 'Equipo portátil', 'modelo' => 'EP-500', 'requiere_serie' => true]);
        app(Inventario::class)->operacion([
            ['producto_id' => $this->normal->id, 'cantidad' => 5, 'costo_unitario' => '40.125000'],
            ['producto_id' => $this->serial->id, 'cantidad' => 2, 'costo_unitario' => '55.250000', 'series' => ['00001', '00002']],
        ], 'INVENTARIO_INICIAL', 'Prueba', $this->admin->id);
    }

    private function asUser(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->withSession(['user_version' => $user->session_version]);
    }

    private function item(?Producto $product = null, int $quantity = 1, string $price = '90.25', array $series = []): array
    {
        return ['producto_id' => ($product ?? $this->normal)->id, 'cantidad' => $quantity, 'precio_unitario' => $price, 'series' => $series];
    }

    private function payload(array $items = [], ?array $payment = null): array
    {
        return [
            'clave' => (string) Str::uuid(), 'lineas' => $items ?: [$this->item()],
            'pago' => $payment ?? ['metodo' => 'EFECTIVO', 'recibido' => '500.00'],
        ];
    }

    public function test_customer_registration_search_and_admin_edit(): void
    {
        $id = $this->postJson('/api/clientes', ['nombre' => 'Cliente Uno', 'documento' => 'ci001', 'telefono' => '75510000'])
            ->assertCreated()->assertJsonPath('data.documento', 'CI001')->json('data.id');
        foreach (['cliente', 'ci001', '7551'] as $term) {
            $this->getJson('/api/clientes?q='.$term)->assertOk()->assertJsonPath('data.0.id', $id);
        }
        $this->postJson('/api/clientes', ['nombre' => 'Cliente repetido', 'documento' => 'CI001'])->assertUnprocessable();
        $this->patchJson("/api/clientes/{$id}", ['nombre' => 'Otro'])->assertForbidden();
        $this->asUser($this->admin);
        $this->patchJson("/api/clientes/{$id}", ['nombre' => 'Cliente Dos'])->assertOk()->assertJsonPath('data.nombre', 'Cliente Dos');
    }

    public function test_cash_negotiation_change_historical_cost_and_idempotency(): void
    {
        $payload = $this->payload();
        $venta = $this->postJson('/api/ventas', $payload)->assertCreated()
            ->assertJsonPath('data.subtotal', '100.00')->assertJsonPath('data.descuento', '9.75')
            ->assertJsonPath('data.total', '90.25')->assertJsonPath('data.pago.importe', '90.25')
            ->assertJsonPath('data.pago.cambio', '409.75')->assertJsonPath('data.cliente.nombre', 'Consumidor final')
            ->assertJsonMissingPath('data.lineas.0.costo_total')->assertJsonMissingPath('data.ganancia_bruta')->json('data');
        $this->postJson('/api/ventas', $payload)->assertOk()->assertJsonPath('data.id', $venta['id']);
        $payload['pago']['recibido'] = '600.00';
        $this->postJson('/api/ventas', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 1);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('clientes', 0);
        $this->assertDatabaseHas('movimientos_inventario', ['tipo' => 'SALIDA_VENTA', 'referencia' => $venta['numero'], 'cantidad' => -1]);
        $this->assertSame(4, $this->normal->refresh()->stock_actual);
        $this->normal->forceFill(['costo_promedio' => '55'])->save();
        $this->asUser($this->admin);
        $this->getJson("/api/ventas/{$venta['id']}")->assertOk()
            ->assertJsonPath('data.lineas.0.costo_unitario', '40.125000')->assertJsonPath('data.ganancia_bruta', '50.125000');
    }

    public function test_multiple_products_serials_and_qr_manual_confirmation(): void
    {
        $items = [$this->item($this->normal, 2, '90'), $this->item($this->serial, 1, '100', ['00001'])];
        $this->postJson('/api/ventas', $this->payload($items, ['metodo' => 'QR', 'confirmado' => false]))->assertUnprocessable();
        $this->postJson('/api/ventas', $this->payload($items, ['metodo' => 'QR', 'confirmado' => true, 'referencia' => 'Q001']))
            ->assertCreated()->assertJsonPath('data.total', '280.00')->assertJsonPath('data.pago.referencia', 'Q001')
            ->assertJsonPath('data.lineas.1.series.0', '00001');
        $this->assertDatabaseHas('detalle_venta_unidades', ['serie' => '00001', 'costo_adquisicion' => 55.25]);
        $this->assertDatabaseHas('unidades_producto', ['serie' => '00001', 'estado' => 'VENDIDA']);
        $this->postJson('/api/ventas', $this->payload([$this->item($this->serial, 1, '100', ['00001'])]))->assertUnprocessable();
        $this->assertSame(1, $this->serial->refresh()->stock_actual);
    }

    public function test_rejects_price_below_minimum_stock_shortage_and_insufficient_cash(): void
    {
        $this->postJson('/api/ventas', $this->payload([$this->item(price: '79.99')]))->assertUnprocessable();
        $this->postJson('/api/ventas', $this->payload([$this->item(quantity: 6)]))->assertUnprocessable();
        $this->postJson('/api/ventas', $this->payload(payment: ['metodo' => 'EFECTIVO', 'recibido' => '90.24']))->assertUnprocessable();
        $this->postJson('/api/ventas', $this->payload() + ['total' => '0'])->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame(5, $this->normal->refresh()->stock_actual);
    }

    public function test_rolls_back_previous_line_when_serial_validation_fails(): void
    {
        $this->postJson('/api/ventas', $this->payload([$this->item(), $this->item($this->serial, 1, '100', ['NO-EXISTE'])]))
            ->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('detalle_ventas', 0);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseMissing('movimientos_inventario', ['tipo' => 'SALIDA_VENTA']);
        $this->assertSame(5, $this->normal->refresh()->stock_actual);
    }

    public function test_void_restores_units_and_weighted_cost_refund_is_separate(): void
    {
        $id = $this->postJson('/api/ventas', $this->payload([$this->item(), $this->item($this->serial, 1, '100', ['00001'])]))->assertCreated()->json('data.id');
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Error', 'confirmar' => true])->assertForbidden();
        $this->asUser($this->admin);
        app(Inventario::class)->operacion([
            ['producto_id' => $this->normal->id, 'cantidad' => 1, 'costo_unitario' => '46.125000'],
        ], 'AJUSTE_ENTRADA', 'Reposición de prueba', $this->admin->id);
        $this->postJson("/api/ventas/{$id}/reembolso", ['metodo' => 'QR', 'confirmar' => true])->assertUnprocessable();
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Error'])->assertUnprocessable();
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Error', 'confirmar' => true])->assertOk()
            ->assertJsonPath('data.estado', 'ANULADA')->assertJsonPath('data.importe_revertido', '190.25')
            ->assertJsonPath('data.reembolsado_en', null);
        $this->assertSame('41.125000', $this->normal->refresh()->costo_promedio);
        $this->assertSame(6, $this->normal->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => '00001', 'estado' => 'DISPONIBLE']);
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Otra vez', 'confirmar' => true])->assertUnprocessable();
        $this->postJson("/api/ventas/{$id}/reembolso", ['metodo' => 'EFECTIVO', 'confirmar' => true])->assertOk()
            ->assertJsonPath('data.importe_reembolsado', '190.25')->assertJsonPath('data.metodo_reembolso', 'EFECTIVO');
        $this->postJson("/api/ventas/{$id}/reembolso", ['metodo' => 'QR', 'confirmar' => true])->assertUnprocessable();
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseHas('pagos', ['venta_id' => $id, 'importe' => 190.25]);
    }

    public function test_sales_roles_and_history_filters(): void
    {
        $id = $this->postJson('/api/ventas', $this->payload())->assertCreated()->json('data.id');
        $this->getJson('/api/ventas?cliente=consumidor&estado=CONFIRMADA')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/ventas?estado=ANULADA')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/negocio')->assertForbidden();
        $this->postJson('/api/negocio')->assertForbidden();
        $this->asUser(User::factory()->create(['role' => UserRole::Seller]));
        $this->getJson("/api/ventas/{$id}")->assertForbidden();
        $this->getJson("/api/ventas/{$id}/nota")->assertForbidden();
        $this->getJson('/api/ventas')->assertOk()->assertJsonCount(0, 'data');
        $this->asUser($this->admin);
        $this->getJson('/api/ventas?vendedor=prueba&numero=V-')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_moneda_operativa_bob_conserva_historial_previo_sin_sumar_divisas(): void
    {
        $id = $this->postJson('/api/ventas', $this->payload())->assertCreated()->json('data.id');
        $anterior = Venta::findOrFail($id);
        $anterior->update(['negocio_historico' => array_replace($anterior->negocio_historico, ['moneda' => 'USD'])]);
        \App\Models\ConfiguracionNegocio::updateOrCreate(['id' => 1], ['datos' => ['moneda' => 'USD']]);
        $this->getJson('/api/negocio/moneda')->assertOk()->assertJsonPath('moneda', 'BOB');
        $this->postJson('/api/ventas', $this->payload() + ['moneda' => 'USD'])->assertUnprocessable();
        $this->postJson('/api/ventas', $this->payload())->assertCreated()->assertJsonPath('data.moneda', 'BOB');
        $this->getJson("/api/ventas/{$id}")->assertOk()->assertJsonPath('data.moneda', 'USD')->assertJsonPath('data.total', '90.25');
        $this->asUser($this->admin);
        $this->getJson('/api/dashboard?periodo=hoy')->assertOk()->assertJsonPath('indicadores.ventas', 1);
        $this->getJson('/api/reportes/ventas?periodo=hoy')->assertOk()->assertJsonPath('totales.ventas', 1);
    }

    public function test_recepcion_serie_venta_anulacion_y_reembolso_con_auditoria_atomicamente(): void
    {
        $this->asUser($this->admin);
        $proveedor = $this->postJson('/api/proveedores', ['nombre' => 'Proveedor QA', 'activo' => true])->assertCreated()->json('data.id');
        $compra = $this->postJson('/api/compras', [
            'proveedor_id' => $proveedor, 'fecha' => now('America/La_Paz')->toDateString(),
            'lineas' => [['producto_id' => $this->serial->id, 'cantidad' => 2, 'costo_unitario' => '60.00', 'series' => ['QA1', 'QA2']]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/compras/{$compra}/confirmar")->assertOk();
        $this->asUser($this->seller);
        $linea = $this->item($this->serial, 1, '90.00', ['QA1']);
        $id = $this->postJson('/api/ventas', $this->payload([$linea]))->assertCreated()->json('data.id');
        $this->postJson('/api/ventas', $this->payload([$linea]))->assertUnprocessable();
        $this->assertSame(3, $this->serial->refresh()->stock_actual);
        $this->asUser($this->admin);
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Prueba de devolución', 'confirmar' => true])->assertOk();
        $this->postJson("/api/ventas/{$id}/reembolso", ['metodo' => 'QR', 'confirmar' => true])->assertOk();
        $this->assertSame(4, $this->serial->refresh()->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => 'QA1', 'estado' => 'DISPONIBLE']);
        $this->getJson('/api/reportes/cobros?periodo=hoy')->assertOk()->assertJsonPath('neto', '0.00');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('auditoria')->where('accion', 'VENTA_CONFIRMADA')->count());
        $this->assertDatabaseHas('auditoria', ['accion' => 'VENTA_ANULADA', 'entidad_id' => (string) $id]);
        $this->assertDatabaseHas('auditoria', ['accion' => 'REEMBOLSO_CONFIRMADO', 'entidad_id' => (string) $id]);
    }

    public function test_pdf_formats_and_historical_note_data(): void
    {
        $this->asUser($this->admin);
        Storage::fake('local');
        $this->post('/api/negocio', [
            'nombre' => 'Comercio de prueba', 'moneda' => 'BOB', 'ancho' => '58',
            'logo' => UploadedFile::fake()->image('logo.png', 100, 50), 'pie' => 'Gracias por su compra.',
            'condiciones' => 'Conserve esta nota para consultas.',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('tiene_logo', true);
        $cliente = Cliente::create(['nombre' => 'Cliente histórico', 'documento' => '099']);
        $id = $this->postJson('/api/ventas', $this->payload([$this->item(), $this->item($this->serial, 1, '99', ['00001'])])
            + ['cliente_id' => $cliente->id])->assertCreated()->json('data.id');

        $this->postJson('/api/negocio', ['nombre' => 'Nuevo nombre', 'moneda' => 'USD', 'ancho' => 80])->assertUnprocessable();
        $this->postJson('/api/negocio', ['nombre' => 'Nuevo nombre', 'moneda' => 'BOB', 'ancho' => 80, 'quitar_logo' => true])->assertOk();
        $cliente->update(['nombre' => 'Nuevo cliente']);
        $this->normal->update(['nombre' => 'Nuevo producto']);
        $venta = Venta::with(['detalles.unidades', 'pagos'])->findOrFail($id);
        $html = view('ventas.nota', ['venta' => $venta, 'thermal' => false])->render();
        $this->assertStringContainsString('Comercio de prueba', $html);
        $this->assertStringContainsString('Cliente histórico', $html);
        $this->assertStringContainsString('Cable reforzado', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Documento comercial interno. No constituye factura fiscal.', $html);
        $this->assertStringNotContainsString('Nuevo nombre', $html);
        foreach (['a4', 'termico'] as $format) {
            $response = $this->get("/api/ventas/{$id}/nota?formato={$format}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            if ($output = getenv('VENTAS_PDF_QA_DIR')) {
                file_put_contents($output.'/nota-'.$format.'.pdf', $response->getContent());
            }
        }
        $id80 = $this->postJson('/api/ventas', $this->payload())->assertCreated()->json('data.id');
        $pdf80 = $this->get("/api/ventas/{$id80}/nota?formato=termico")->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf80->getContent());
        if ($output = getenv('VENTAS_PDF_QA_DIR')) {
            file_put_contents($output.'/nota-termico80.pdf', $pdf80->getContent());
        }
        $this->postJson("/api/ventas/{$id}/anular", ['motivo' => 'Prueba', 'confirmar' => true])->assertOk();
        $venta->refresh();
        $this->assertStringContainsString('VENTA ANULADA', view('ventas.nota', ['venta' => $venta, 'thermal' => true])->render());
    }
}
