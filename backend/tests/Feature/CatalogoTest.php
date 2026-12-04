<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\User;
use App\Services\ArchivoCatalogo;
use App\Services\Catalogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CatalogoTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/catalogo';

    private Categoria $category;

    private Marca $brand;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');

        $this->category = Categoria::create(['nombre' => 'Audio', 'nombre_normalizado' => 'audio', 'activo' => true]);
        $this->brand = Marca::create(['nombre' => 'Marca Uno', 'nombre_normalizado' => 'marca uno', 'activo' => true]);
    }

    private function asRole(UserRole $role = UserRole::Administrator): void
    {
        Auth::forgetGuards();
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user, 'web')->withSession(['user_version' => $user->session_version]);
    }

    private function fields(array $changes = []): array
    {
        return array_replace([
            'sku' => 'AUD-01',
            'nombre' => 'Parlante portátil',
            'modelo' => 'Modelo T15',
            'categoria_id' => $this->category->id,
            'marca_id' => $this->brand->id,
            'precio_venta' => '195.90',
            'precio_minimo' => '170.00',
            'stock_minimo' => 2,
            'requiere_serie' => false,
            'activo' => true,
            'caracteristicas' => ['Potencia' => '40 W'],
        ], $changes);
    }

    public function test_administrator_creates_and_edits_products(): void
    {
        $this->asRole();
        $product = $this->postJson(self::ROOT.'/productos', $this->fields(['sku' => ' aud-01 ']))
            ->assertCreated()->assertJsonPath('data.sku', 'AUD-01')
            ->assertJsonPath('data.caracteristicas.Potencia', '40 W')
            ->assertJsonPath('data.stock_actual', 0)
            ->assertJsonPath('data.costo_promedio', '0.000000')->json('data');

        $this->patchJson(self::ROOT.'/productos/'.$product['id'], $this->fields(['precio_venta' => '225.25', 'activo' => false]))
            ->assertOk()->assertJsonPath('data.precio_venta', '225.25')->assertJsonPath('data.activo', false);
    }

    public function test_product_input_rejects_invalid_fields_prices_and_inventory_changes(): void
    {
        $this->asRole();
        $this->postJson(self::ROOT.'/productos', $this->fields([
            'nombre' => '',
            'categoria_id' => 99999,
            'precio_minimo' => '196.00',
            'stock_actual' => 50,
            'costo_promedio' => 9,
            'caracteristicas' => ['nested' => ['x']],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'nombre', 'categoria_id', 'precio_minimo', 'stock_actual', 'costo_promedio', 'caracteristicas',
        ]);

        $item = Producto::create($this->fields());
        $this->patchJson(self::ROOT."/productos/{$item->id}", $this->fields(['stock_actual' => 3, 'costo_promedio' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['stock_actual', 'costo_promedio']);
        $this->assertDatabaseHas('productos', ['id' => $item->id, 'stock_actual' => 0, 'costo_promedio' => 0]);
    }

    public function test_sku_and_barcode_are_unique_and_codes_remain_strings(): void
    {
        $this->asRole();
        $first = Producto::create($this->fields());
        $second = Producto::create($this->fields(['sku' => 'AUD-02']));
        $this->postJson(self::ROOT.'/productos', $this->fields(['sku' => 'aud-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->postJson(self::ROOT."/productos/{$first->id}/codigos", ['codigo' => '0001123'])
            ->assertCreated()->assertJsonPath('data.codigo', '0001123');
        $this->postJson(self::ROOT."/productos/{$second->id}/codigos", ['codigo' => '0001123'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->postJson(self::ROOT."/productos/{$first->id}/codigos", ['codigo' => 123])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $barcode = $first->codigos()->firstOrFail();
        $this->deleteJson(self::ROOT."/productos/{$second->id}/codigos/{$barcode->id}")->assertNotFound();
        $this->deleteJson(self::ROOT."/productos/{$first->id}/codigos/{$barcode->id}")->assertNoContent();
        $this->assertDatabaseMissing('codigos_barras', ['id' => $barcode->id]);
    }

    public function test_search_by_model_and_exact_barcode(): void
    {
        $this->asRole();
        $item = Producto::create($this->fields());
        $item->codigos()->create(['codigo' => '000128']);
        $this->getJson(self::ROOT.'/productos?q=t15')->assertOk()->assertJsonPath('data.0.id', $item->id);
        $this->getJson(self::ROOT.'/productos?q=000128')->assertOk()->assertJsonPath('data.0.id', $item->id);
        $this->getJson(self::ROOT.'/productos/codigo?codigo=000128')->assertOk()->assertJsonPath('data.id', $item->id);
        $this->getJson(self::ROOT.'/productos/codigo?codigo=00128')->assertNotFound();
    }

    public function test_category_brand_availability_filters_and_pagination(): void
    {
        $this->asRole();
        $other = Categoria::create(['nombre' => 'Otra', 'nombre_normalizado' => 'otra', 'activo' => true]);
        foreach (range(1, 21) as $number) {
            Producto::create($this->fields(['sku' => "AUD-{$number}"]));
        }
        $available = Producto::create($this->fields(['sku' => 'STOCK-01', 'categoria_id' => $other->id]));
        $available->forceFill(['stock_actual' => 1])->save();
        $filters = '?categoria_id='.$this->category->id.'&marca_id='.$this->brand->id.'&disponibilidad=agotado';
        $this->getJson(self::ROOT.'/productos'.$filters)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 21);
        $this->getJson(self::ROOT.'/productos'.$filters.'&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::ROOT.'/productos?disponibilidad=bajo')->assertOk()->assertJsonPath('data.0.id', $available->id);
    }

    public function test_seller_sees_only_active_products_and_never_costs(): void
    {
        $this->asRole(UserRole::Seller);
        $active = Producto::create($this->fields());
        $inactive = Producto::create($this->fields(['sku' => 'AUD-02', 'activo' => false]));
        $inactive->codigos()->create(['codigo' => '0007']);
        $active->codigos()->create(['codigo' => '0008']);
        $active->forceFill(['costo_promedio' => '123.456789'])->save();

        $this->getJson(self::ROOT.'/productos')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.costo_promedio');
        $this->getJson(self::ROOT."/productos/{$active->id}")->assertOk()->assertJsonMissingPath('data.costo_promedio');
        $this->getJson(self::ROOT.'/productos/codigo?codigo=0008')->assertOk()->assertJsonMissingPath('data.costo_promedio');
        $this->getJson(self::ROOT.'/productos/codigo?codigo=0007')->assertNotFound();
        $this->getJson(self::ROOT."/productos/{$inactive->id}")->assertForbidden();
        $this->postJson(self::ROOT.'/productos', $this->fields())->assertForbidden();
        $this->patchJson(self::ROOT."/productos/{$active->id}", $this->fields())->assertForbidden();
        $this->postJson(self::ROOT."/productos/{$active->id}/codigos", ['codigo' => '01'])->assertForbidden();
        $this->postJson(self::ROOT.'/marcas', ['nombre' => 'Otra'])->assertForbidden();
        $this->postJson(self::ROOT.'/archivos/vista-previa')->assertForbidden();
        $this->getJson(self::ROOT.'/archivos/exportacion/csv')->assertForbidden();
    }

    public function test_taxonomy_crud_protects_unique_names_and_in_use_records(): void
    {
        $this->asRole();
        $category = $this->postJson(self::ROOT.'/categorias', [
            'nombre' => 'Iluminación', 'descripcion' => 'Interior', 'activo' => true,
        ])->assertCreated()->json('data.id');
        $this->postJson(self::ROOT.'/categorias', ['nombre' => 'iluminación', 'activo' => true])
            ->assertUnprocessable();
        $this->patchJson(self::ROOT."/categorias/{$category}", ['nombre' => 'Iluminación', 'activo' => false])
            ->assertOk()->assertJsonPath('data.activo', false);
        $this->deleteJson(self::ROOT."/categorias/{$category}")->assertNoContent();

        Producto::create($this->fields());
        $this->deleteJson(self::ROOT."/categorias/{$this->category->id}")->assertUnprocessable();
        $this->deleteJson(self::ROOT."/marcas/{$this->brand->id}")->assertUnprocessable();
    }

    public function test_csv_requires_explicit_preview_and_imports_without_inventory(): void
    {
        $this->asRole();
        $row = $this->importRow('FILE-01');
        $this->upload('importacion', $this->csv([$row]), ['digest' => str_repeat('0', 64), 'confirmar' => 1])
            ->assertUnprocessable();
        $preview = $this->upload('vista-previa', $this->csv([$row]))->assertOk()
            ->assertJsonPath('filas.0.errores', [])->json();
        $this->assertDatabaseCount('productos', 0);
        $this->upload('importacion', $this->csv([$row]), ['digest' => $preview['digest']])->assertUnprocessable();
        $this->upload('importacion', $this->csv([$this->importRow('FILE-02')]), ['digest' => $preview['digest'], 'confirmar' => 1])
            ->assertUnprocessable();
        $this->upload('importacion', $this->csv([$row]), ['digest' => $preview['digest'], 'confirmar' => 1])
            ->assertCreated()->assertJsonPath('importados', 1);
        $this->assertDatabaseHas('productos', ['sku' => 'FILE-01', 'stock_actual' => 0, 'costo_promedio' => 0]);
        $this->assertDatabaseHas('codigos_barras', ['codigo' => '00012345']);
        $this->upload('importacion', $this->csv([$row]), ['digest' => $preview['digest'], 'confirmar' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('productos', 1);
        $this->assertDatabaseHas('auditoria', ['accion' => 'IMPORTACION_CONFIRMADA', 'modulo' => 'catalogo']);
    }

    public function test_csv_errors_are_reported_per_row_and_no_products_are_written(): void
    {
        $this->asRole();
        Producto::create($this->fields());
        $valid = $this->importRow('NEW');
        $invalid = $this->importRow('AUD-01');
        $invalid[7] = '400';
        $response = $this->upload('vista-previa', $this->csv([$valid, $invalid]))->assertOk()
            ->assertJsonPath('digest', null)->assertJsonPath('filas.0.errores', [])->json();
        $this->assertCount(3, $response['filas'][1]['errores']);
        $this->assertDatabaseCount('productos', 1);
    }

    public function test_import_rolls_back_earlier_rows_if_a_barcode_conflicts_during_write(): void
    {
        $existing = Producto::create($this->fields());
        $existing->codigos()->create(['codigo' => 'RESERVADO']);
        $rows = [
            ['errores' => [], 'datos' => $this->fields(['sku' => 'IMPORT-01']), 'codigos' => ['000100']],
            ['errores' => [], 'datos' => $this->fields(['sku' => 'IMPORT-02']), 'codigos' => ['RESERVADO']],
        ];

        try {
            app(ArchivoCatalogo::class)->importar($rows, app(Catalogo::class));
            $this->fail('La importación debía rechazar el código reservado.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('codigo', $error->errors());
        }

        $this->assertDatabaseCount('productos', 1);
        $this->assertDatabaseMissing('codigos_barras', ['codigo' => '000100']);
        $this->assertDatabaseMissing('auditoria', ['accion' => 'PRECIO_REGISTRADO']);
    }

    public function test_xlsx_template_import_and_export_preserve_catalog_text(): void
    {
        $this->asRole();
        $this->get(self::ROOT.'/archivos/plantilla/xlsx')->assertOk()->assertDownload('plantilla-catalogo.xlsx');
        $spreadsheet = new Spreadsheet;
        foreach ([ArchivoCatalogo::HEADERS, $this->importRow('000001')] as $rowIndex => $row) {
            foreach ($row as $column => $value) {
                $spreadsheet->getActiveSheet()->setCellValueExplicit([$column + 1, $rowIndex + 1], $value, DataType::TYPE_STRING);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            (new Xlsx($spreadsheet))->save($path);
            $upload = fn () => new UploadedFile($path, 'productos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $preview = $this->upload('vista-previa', $upload())->assertOk()
                ->assertJsonPath('filas.0.sku', '000001')->json();
            $this->upload('importacion', $upload(), ['digest' => $preview['digest'], 'confirmar' => 1])->assertCreated();

            $export = $this->get(self::ROOT.'/archivos/exportacion/xlsx')->assertOk()->assertDownload('catalogo.xlsx');
            $exported = IOFactory::load($export->baseResponse->getFile()->getPathname())->getActiveSheet();
            $this->assertSame('000001', $exported->getCell('A2')->getValue());
            $this->assertSame('["00012345"]', $exported->getCell('M2')->getValue());
        } finally {
            unlink($path);
        }
    }

    private function importRow(string $sku): array
    {
        return [$sku, 'Parlante', 'Modelo', 'Audio', 'Marca Uno', '', '195.90', '100.00', '2', '0', '1', '{"Potencia":"40 W"}', '["00012345"]'];
    }

    private function csv(array $rows): UploadedFile
    {
        $stream = fopen('php://memory', 'r+');
        foreach ([ArchivoCatalogo::HEADERS, ...$rows] as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('productos.csv', $content);
    }

    private function upload(string $action, UploadedFile $file, array $fields = [])
    {
        return $this->post(self::ROOT.'/archivos/'.$action, ['archivo' => $file, ...$fields], ['Accept' => 'application/json']);
    }
}
