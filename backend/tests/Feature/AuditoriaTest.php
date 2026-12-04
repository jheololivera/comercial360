<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');
        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->vendedor = User::factory()->create(['role' => UserRole::Seller]);
    }

    private function ingresar(User $usuario): void
    {
        Auth::forgetGuards();
        $this->actingAs($usuario, 'web')->withSession(['user_version' => $usuario->session_version]);
    }

    public function test_compra_venta_nota_reportes_y_auditoria_en_el_mismo_flujo(): void
    {
        $this->ingresar($this->admin);
        $proveedor = $this->postJson('/api/proveedores', ['nombre' => 'Proveedor ficticio', 'activo' => true])
            ->assertCreated()->json('data.id');
        $categoria = Categoria::create(['nombre' => 'Accesorios', 'nombre_normalizado' => 'accesorios']);
        $marca = Marca::create(['nombre' => 'Ficticia', 'nombre_normalizado' => 'ficticia']);
        $producto = $this->postJson('/api/catalogo/productos', [
            'sku' => 'QA-01', 'nombre' => 'Accesorio original', 'categoria_id' => $categoria->id, 'marca_id' => $marca->id,
            'precio_venta' => '100.00', 'precio_minimo' => '80.00', 'stock_minimo' => 1, 'requiere_serie' => false, 'activo' => true,
        ])->assertCreated()->json('data.id');
        $compra = $this->postJson('/api/compras', [
            'proveedor_id' => $proveedor, 'fecha' => now('America/La_Paz')->toDateString(),
            'lineas' => [['producto_id' => $producto, 'cantidad' => 2, 'costo_unitario' => '70.250001']],
        ])->assertCreated()->json('data.id');
        $confirmacion = $this->postJson("/api/compras/{$compra}/confirmar")->assertOk();
        $this->getJson("/api/catalogo/productos/{$producto}")->assertOk()->assertJsonPath('data.stock_actual', 2);
        $cliente = $this->postJson('/api/clientes', ['nombre' => 'Comprador ficticio'])->assertCreated()->json('data.id');
        $pago = ['metodo' => 'EFECTIVO', 'recibido' => '100.00'];
        $venta = $this->postJson('/api/ventas', [
            'clave' => (string) Str::uuid(), 'cliente_id' => $cliente, 'pago' => $pago,
            'lineas' => [['producto_id' => $producto, 'cantidad' => 1, 'precio_unitario' => '85.00']],
        ])->assertCreated()->assertJsonPath('data.pago.importe', '85.00')->assertJsonPath('data.pago.cambio', '15.00')->json('data.id');
        $this->getJson("/api/catalogo/productos/{$producto}")->assertOk()->assertJsonPath('data.stock_actual', 1);
        $nota = $this->get("/api/ventas/{$venta}/nota")->assertOk();
        $this->assertStringStartsWith('%PDF-', $nota->getContent());
        $panel = $this->getJson('/api/dashboard?periodo=hoy')->assertOk()->json();
        $this->assertEquals(85, $panel['indicadores']['ingresos']);
        $this->assertEquals(70.250001, $panel['indicadores']['costo']);
        $this->getJson('/api/reportes/ventas?periodo=hoy')->assertOk()->assertJsonPath('totales.ventas', 1);
        $evento = $this->getJson('/api/auditoria?modulo=compras&accion=COMPRA_CONFIRMADA&usuario_id='.$this->admin->id)
            ->assertOk()->assertJsonPath('filas.total', 1)->assertJsonPath('filas.data.0.antes.estado', 'BORRADOR')
            ->assertJsonPath('filas.data.0.despues.estado', 'CONFIRMADA')->json('filas.data.0');
        $this->assertSame($confirmacion->headers->get('X-Request-ID'), $evento['solicitud_id']);
        $csv = $this->get('/api/auditoria/exportacion?accion=VENTA_CONFIRMADA')->assertOk()->assertDownload('auditoria.csv')->streamedContent();
        $this->assertStringContainsString('VENTA_CONFIRMADA', $csv);
        $this->assertStringNotContainsString('Comprador ficticio', $csv);
        $this->assertStringNotContainsString('COMPRA_CONFIRMADA', $csv);

        DB::table('productos')->where('id', $producto)->update(['nombre' => 'Nombre posterior']);
        $this->patchJson("/api/clientes/{$cliente}", ['nombre' => 'Nombre de cliente posterior'])->assertOk();
        $this->postJson('/api/negocio', ['nombre' => 'Nombre de negocio posterior', 'ancho' => 80])->assertOk();
        $this->getJson("/api/ventas/{$venta}")->assertOk()->assertJsonPath('data.cliente.nombre', 'Comprador ficticio')
            ->assertJsonPath('data.lineas.0.nombre', 'Accesorio original');
        $this->assertNotSame('Nombre de negocio posterior', Venta::findOrFail($venta)->negocio_historico['nombre']);
        $this->get("/api/ventas/{$venta}/nota")->assertOk();
    }

    public function test_acceso_fallido_sin_datos_privados_y_auditoria_inmutable(): void
    {
        $rechazo = $this->postJson('/api/auth/login', ['email' => 'nadie@ejemplo.test', 'password' => 'clave-inexistente'])->assertUnprocessable();
        $exito = $this->postJson('/api/auth/login', ['email' => $this->admin->email, 'password' => 'password'])->assertOk();
        $fallo = DB::table('auditoria')->where('accion', 'LOGIN_FALLIDO')->first();
        $this->assertSame($rechazo->headers->get('X-Request-ID'), $fallo->solicitud_id);
        $this->assertNull($fallo->usuario_id);
        $this->assertNull($fallo->antes);
        $this->assertNull($fallo->despues);
        $this->assertDatabaseHas('auditoria', ['accion' => 'LOGIN_EXITOSO', 'usuario_id' => $this->admin->id,
            'solicitud_id' => $exito->headers->get('X-Request-ID')]);
        $this->putJson('/api/auditoria/1', ['accion' => 'ALTERADA'])->assertNotFound();
        $this->expectException(QueryException::class);
        DB::table('auditoria')->where('id', $fallo->id)->update(['accion' => 'ALTERADA']);
    }

    public function test_vendedor_no_puede_acceder_a_registros_administrativos_y_rol_revoca_sesion(): void
    {
        $this->ingresar($this->vendedor);
        foreach (['users', 'inventario/valoracion', 'reportes/rentabilidad', 'reportes/ventas/exportacion/csv',
            'auditoria', 'auditoria/exportacion', 'negocio'] as $ruta) {
            $this->getJson('/api/'.$ruta)->assertForbidden();
        }
        $this->ingresar($this->admin);
        $this->patchJson('/api/users/'.$this->vendedor->id, [
            'role' => 'ADMINISTRADOR', 'name' => $this->vendedor->name, 'email' => $this->vendedor->email, 'active' => true,
        ])->assertOk();
        $this->assertDatabaseHas('auditoria', ['accion' => 'ROL_CAMBIADO', 'usuario_id' => $this->admin->id]);
        $this->assertGreaterThan($this->vendedor->session_version, $this->vendedor->fresh()->session_version);
    }

    public function test_el_ingreso_de_produccion_exige_el_proxy_y_conserva_el_endpoint_publico_de_salud(): void
    {
        $this->app->instance('env', 'production');
        $secretoPrueba = Str::random(40);
        config(['ingress.proxy_key' => $secretoPrueba]);
        $this->getJson('/api/health')->assertOk();
        $this->getJson('/sanctum/csrf-cookie')->assertForbidden();
        $this->getJson('/api/auth/me')->assertForbidden();
        $this->withHeader('X-Comercial360-Proxy', $secretoPrueba);
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
