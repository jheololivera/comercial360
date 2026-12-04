<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\UnidadProducto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class InventarioTest extends TestCase
{
    use RefreshDatabase;

    private Proveedor $proveedor;

    private Producto $normal;

    private Producto $serial;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');
        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->seller = User::factory()->create(['role' => UserRole::Seller]);
        $this->loginAs($this->admin);
        $this->proveedor = Proveedor::create(['nombre' => 'Proveedor A', 'activo' => true]);
        $category = Categoria::create(['nombre' => 'Componentes', 'nombre_normalizado' => 'componentes', 'activo' => true]);
        $brand = Marca::create(['nombre' => 'Periferia', 'nombre_normalizado' => 'periferia', 'activo' => true]);
        $data = [
            'nombre' => 'Equipo', 'categoria_id' => $category->id, 'marca_id' => $brand->id,
            'precio_venta' => '100', 'precio_minimo' => '80', 'activo' => true,
        ];
        $this->normal = Producto::create($data + ['sku' => 'NORMAL', 'requiere_serie' => false]);
        $this->serial = Producto::create($data + ['sku' => 'SERIAL', 'requiere_serie' => true]);
    }

    private function loginAs(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->withSession(['user_version' => $user->session_version]);
    }

    private function line(Producto $product, int $quantity, ?string $cost = null, array $serials = []): array
    {
        return ['producto_id' => $product->id, 'cantidad' => $quantity, 'series' => $serials]
            + ($cost === null ? [] : ['costo_unitario' => $cost]);
    }

    private function purchase(array $lines): array
    {
        return ['proveedor_id' => $this->proveedor->id, 'fecha' => '2026-12-03', 'lineas' => $lines];
    }

    private function draft(array $lines): int
    {
        return $this->postJson('/api/compras', $this->purchase($lines))->assertCreated()->json('data.id');
    }

    public function test_supplier_crud_permissions_and_restricted_delete(): void
    {
        $id = $this->postJson('/api/proveedores', ['nombre' => 'Proveedor B', 'activo' => true])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/proveedores')->assertOk()->assertJsonCount(2, 'data');
        $this->patchJson("/api/proveedores/{$id}", ['nombre' => 'Proveedor editado', 'activo' => false])
            ->assertOk()->assertJsonPath('data.activo', false);
        $this->deleteJson("/api/proveedores/{$id}")->assertNoContent();

        $this->draft([$this->line($this->normal, 1, '10')]);
        $this->deleteJson("/api/proveedores/{$this->proveedor->id}")->assertUnprocessable();
        $this->loginAs($this->seller);
        $this->getJson('/api/proveedores')->assertForbidden();
        $this->getJson('/api/proveedores/opciones')->assertOk()->assertJsonStructure(['data' => [['id', 'nombre']]]);
        $this->postJson('/api/proveedores')->assertForbidden();
    }

    public function test_purchase_draft_confirmation_weighted_cost_serials_and_duplicate_confirmation(): void
    {
        $this->postJson('/api/inventario/inicial', ['lineas' => [$this->line($this->normal, 2, '10')]])->assertNoContent();
        $payload = $this->purchase([$this->line($this->normal, 4, '20.000001'), $this->line($this->serial, 2, '30', ['0001', '0002'])]);
        $id = $this->postJson('/api/compras', $payload)->assertCreated()
            ->assertJsonPath('data.estado', 'BORRADOR')->assertJsonPath('data.total', '140.00')->json('data.id');
        $this->assertSame(2, $this->normal->refresh()->stock_actual);
        $this->assertDatabaseCount('unidades_producto', 0);
        $this->postJson("/api/compras/{$id}/confirmar")->assertOk()->assertJsonPath('data.estado', 'CONFIRMADA');
        $this->assertSame(6, $this->normal->refresh()->stock_actual);
        $this->assertSame('16.666667', $this->normal->costo_promedio);
        $this->assertSame(2, $this->serial->refresh()->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => '0001', 'estado' => 'DISPONIBLE', 'costo_adquisicion' => 30]);
        $this->postJson("/api/compras/{$id}/confirmar")->assertUnprocessable();
        $this->patchJson("/api/compras/{$id}", $payload)->assertUnprocessable();
        $this->assertDatabaseCount('movimientos_inventario', 4);
        $this->getJson('/api/inventario/valoracion')->assertOk()->assertJsonPath('valor', '160.00');
    }

    public function test_serials_must_match_quantity_and_be_unique_by_product(): void
    {
        $this->postJson('/api/compras', $this->purchase([$this->line($this->serial, 2, '10', ['A'])]))->assertUnprocessable();
        $this->postJson('/api/compras', $this->purchase([$this->line($this->serial, 2, '10', ['A', 'A'])]))->assertUnprocessable();
        $first = $this->draft([$this->line($this->serial, 1, '10', ['A'])]);
        $this->postJson("/api/compras/{$first}/confirmar")->assertOk();
        $this->postJson('/api/compras', $this->purchase([$this->line($this->serial, 1, '10', ['A'])]))->assertUnprocessable();
        $this->postJson('/api/compras', $this->purchase([$this->line($this->normal, 1, '10', ['A'])]))->assertUnprocessable();
    }

    public function test_initial_and_adjustments_keep_stock_positive_and_identify_units(): void
    {
        $initial = ['lineas' => [$this->line($this->normal, 2, '10'), $this->line($this->serial, 1, '60', ['0004'])]];
        $this->postJson('/api/inventario/inicial', $initial)->assertNoContent();
        $this->postJson('/api/inventario/inicial', $initial)->assertUnprocessable();
        $this->postJson('/api/inventario/ajustes', [
            'tipo' => 'AJUSTE_ENTRADA', 'motivo' => 'Conteo', 'lineas' => [$this->line($this->normal, 2, '30')],
        ])->assertNoContent();
        $this->postJson('/api/inventario/ajustes', [
            'tipo' => 'AJUSTE_SALIDA', 'lineas' => [$this->line($this->normal, 1)],
        ])->assertUnprocessable();
        $result = ['tipo' => 'AJUSTE_SALIDA', 'motivo' => 'Daño'];
        $this->postJson('/api/inventario/ajustes', $result + ['lineas' => [$this->line($this->normal, 5)]])->assertUnprocessable();
        $this->postJson('/api/inventario/ajustes', $result + ['lineas' => [$this->line($this->serial, 1)]])->assertUnprocessable();
        $this->postJson('/api/inventario/ajustes', $result + ['lineas' => [
            $this->line($this->normal, 1), $this->line($this->serial, 1, null, ['0004']),
        ]])->assertNoContent();
        $this->assertSame(3, $this->normal->refresh()->stock_actual);
        $this->assertSame('20.000000', $this->normal->costo_promedio);
        $this->assertSame(0, $this->serial->refresh()->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => '0004', 'estado' => 'BAJA']);
        $this->postJson('/api/inventario/ajustes', [
            'tipo' => 'AJUSTE_ENTRADA', 'motivo' => 'Corrección de conteo',
            'lineas' => [$this->line($this->serial, 1, '0', ['0004'])],
        ])->assertNoContent();
        $this->assertSame(1, $this->serial->refresh()->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => '0004', 'estado' => 'DISPONIBLE', 'costo_adquisicion' => 60]);
    }

    public function test_valid_reversal_restores_prior_stock_and_cost_keeps_serial_history(): void
    {
        $this->postJson('/api/inventario/inicial', ['lineas' => [$this->line($this->normal, 2, '10')]])->assertNoContent();
        $id = $this->draft([$this->line($this->normal, 3, '25'), $this->line($this->serial, 1, '45', ['S01'])]);
        $this->postJson("/api/compras/{$id}/confirmar")->assertOk();
        $this->postJson("/api/compras/{$id}/anular", ['motivo' => 'Comprobante duplicado'])->assertOk()->assertJsonPath('data.estado', 'ANULADA');
        $this->assertSame(2, $this->normal->refresh()->stock_actual);
        $this->assertSame('10.000000', $this->normal->costo_promedio);
        $this->assertSame(0, $this->serial->refresh()->stock_actual);
        $this->assertDatabaseHas('unidades_producto', ['serie' => 'S01', 'estado' => 'BAJA']);
        $this->assertSame(2, MovimientoInventario::where('tipo', 'ANULACION_COMPRA')->count());
        $this->postJson("/api/compras/{$id}/anular", ['motivo' => 'Otra vez'])->assertUnprocessable();
    }

    public function test_reversal_is_atomic_when_a_later_movement_or_sold_unit_blocks_it(): void
    {
        $id = $this->draft([$this->line($this->normal, 2, '25'), $this->line($this->serial, 1, '45', ['S01'])]);
        $this->postJson("/api/compras/{$id}/confirmar")->assertOk();
        UnidadProducto::where('serie', 'S01')->update(['estado' => 'VENDIDA']);
        $this->postJson("/api/compras/{$id}/anular", ['motivo' => 'Error'])->assertUnprocessable();
        $this->assertSame(2, $this->normal->refresh()->stock_actual);
        $this->assertDatabaseMissing('movimientos_inventario', ['tipo' => 'ANULACION_COMPRA']);
        UnidadProducto::where('serie', 'S01')->update(['estado' => 'DISPONIBLE']);
        $this->postJson('/api/inventario/ajustes', ['tipo' => 'AJUSTE_ENTRADA', 'motivo' => 'Conteo', 'lineas' => [
            $this->line($this->normal, 1, '12'),
        ]])->assertNoContent();
        $this->postJson("/api/compras/{$id}/anular", ['motivo' => 'Error'])->assertUnprocessable();
        $this->assertSame(3, $this->normal->refresh()->stock_actual);
    }

    public function test_confirmation_rolls_back_if_a_serial_was_received_in_another_purchase(): void
    {
        $id = $this->draft([$this->line($this->normal, 2, '25'), $this->line($this->serial, 1, '45', ['S01'])]);
        $first = $this->draft([$this->line($this->serial, 1, '10', ['S01'])]);
        $this->postJson("/api/compras/{$first}/confirmar")->assertOk();
        $this->postJson("/api/compras/{$id}/confirmar")->assertUnprocessable();
        $this->assertSame(0, $this->normal->refresh()->stock_actual);
        $this->assertDatabaseHas('compras', ['id' => $id, 'estado' => 'BORRADOR']);
        $this->assertDatabaseCount('movimientos_inventario', 1);
    }

    public function test_seller_records_physical_receipt_without_financial_access(): void
    {
        $this->loginAs($this->seller);
        $this->postJson('/api/compras', $this->purchase([$this->line($this->serial, 1, '55', ['003'])]))
            ->assertUnprocessable();
        $id = $this->draft([$this->line($this->serial, 1, null, ['003'])]);
        $this->getJson("/api/compras/{$id}")->assertOk()->assertJsonMissingPath('data.total')->assertJsonMissingPath('data.lineas.0.costo_unitario');
        $this->postJson("/api/compras/{$id}/confirmar")->assertForbidden();
        $this->postJson("/api/compras/{$id}/anular")->assertForbidden();
        $this->postJson('/api/inventario/inicial')->assertForbidden();
        $this->postJson('/api/inventario/ajustes')->assertForbidden();
        $this->getJson('/api/inventario/valoracion')->assertForbidden();
        $this->getJson('/api/inventario/plantilla')->assertForbidden();

        $this->loginAs($this->admin);
        $this->postJson("/api/compras/{$id}/confirmar")->assertUnprocessable();
        $this->patchJson("/api/compras/{$id}", $this->purchase([$this->line($this->serial, 1, '55', ['003'])]))
            ->assertOk()->assertJsonPath('data.total', '55.00');
        $this->loginAs($this->seller);
        $this->patchJson("/api/compras/{$id}", $this->purchase([$this->line($this->serial, 1, null, ['003'])]))
            ->assertUnprocessable();
        $this->loginAs($this->admin);
        $this->postJson("/api/compras/{$id}/confirmar")->assertOk();
        $this->loginAs($this->seller);
        $this->getJson('/api/inventario/unidades')->assertOk()->assertJsonPath('data.0.serie', '003')->assertJsonMissingPath('data.0.costo_adquisicion');
        $this->getJson('/api/inventario/movimientos')->assertOk()->assertJsonMissingPath('data.0.motivo');
        $this->getJson("/api/compras/{$id}")->assertOk()->assertJsonMissingPath('data.lineas.0.subtotal');
        $other = User::factory()->create(['role' => UserRole::Seller]);
        $this->loginAs($other);
        $this->getJson("/api/compras/{$id}")->assertForbidden();
    }

    public function test_xlsx_initial_preview_import_and_duplicate_protection(): void
    {
        $this->get('/api/inventario/plantilla')->assertOk()->assertDownload('inventario-inicial.xlsx');
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray([
            ['sku', 'cantidad', 'costo_unitario', 'series'], ['SERIAL', '2', '8.123456', '["0007","0008"]'],
        ]);
        $file = tempnam(sys_get_temp_dir(), 'initial-inventory');
        try {
            (new Xlsx($workbook))->save($file);
            $upload = fn () => new UploadedFile($file, 'conteo.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $headers = ['Accept' => 'application/json'];
            $digest = $this->post('/api/inventario/vista-previa', ['archivo' => $upload()], $headers)
                ->assertOk()->assertJsonPath('filas.0.errores', [])->json('digest');
            $this->assertSame(0, $this->serial->refresh()->stock_actual);
            $this->post('/api/inventario/importar', ['archivo' => $upload(), 'digest' => $digest, 'confirmar' => '1'], $headers)
                ->assertCreated()->assertJsonPath('importados', 1);
            $this->post('/api/inventario/importar', ['archivo' => $upload(), 'digest' => $digest, 'confirmar' => '1'], $headers)
                ->assertUnprocessable();
            $this->post('/api/inventario/vista-previa', ['archivo' => $upload()], $headers)
                ->assertOk()->assertJsonPath('digest', null);
            $this->assertSame(2, $this->serial->refresh()->stock_actual);
            $this->assertDatabaseHas('unidades_producto', ['serie' => '0007', 'costo_adquisicion' => 8.123456]);
            $this->postJson('/api/inventario/ajustes', [
                'tipo' => 'AJUSTE_SALIDA', 'motivo' => 'Verificación física', 'lineas' => [$this->line($this->serial, 1, null, ['0007'])],
            ])->assertNoContent();
            $this->assertSame(1, $this->serial->refresh()->stock_actual);
            $this->assertDatabaseHas('auditoria', ['accion' => 'IMPORTACION_CONFIRMADA', 'modulo' => 'inventario']);
            $this->assertDatabaseHas('auditoria', ['accion' => 'AJUSTE_SALIDA', 'modulo' => 'inventario']);
        } finally {
            unlink($file);
        }
    }
}
