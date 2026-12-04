<?php

namespace App\Http\Controllers;

use App\Http\Requests\LineasInventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Services\ArchivoCatalogo;
use App\Services\Auditoria;
use App\Services\Inventario;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

class InventarioArchivoController extends Controller
{
    private const HEADERS = ['sku', 'cantidad', 'costo_unitario', 'series'];

    public function template()
    {
        return Excel::download(new class(self::HEADERS) implements FromArray, WithHeadings
        {
            public function __construct(private array $headers) {}

            public function array(): array
            {
                return [];
            }

            public function headings(): array
            {
                return $this->headers;
            }
        }, 'inventario-inicial.xlsx');
    }

    public function preview(Request $request, ArchivoCatalogo $archivo, Inventario $inventario)
    {
        $request->session()->forget('inventario.preview');
        $file = $this->file($request);
        $filas = $this->leer($file, $archivo, $inventario);
        $digest = null;
        if (! collect($filas)->contains(fn ($fila) => $fila['errores'] !== [])) {
            $digest = hash_file('sha256', $file->getRealPath());
            $request->session()->put('inventario.preview', ['digest' => $digest, 'vence' => now()->addMinutes(15)->timestamp]);
        }

        return response()->json(['digest' => $digest, 'filas' => $filas]);
    }

    public function import(Request $request, ArchivoCatalogo $archivo, Inventario $inventario, Auditoria $auditoria)
    {
        $request->validate(['confirmar' => ['accepted'], 'digest' => ['required', 'string', 'size:64']]);
        $file = $this->file($request);
        $preview = $request->session()->get('inventario.preview');
        if (! $preview || now()->timestamp >= $preview['vence'] || ! hash_equals($preview['digest'], $request->input('digest'))
            || ! hash_equals($preview['digest'], hash_file('sha256', $file->getRealPath()))) {
            throw ValidationException::withMessages(['archivo' => 'Genera una vista previa del mismo archivo antes de confirmar.']);
        }

        $filas = $this->leer($file, $archivo, $inventario);
        if (collect($filas)->contains(fn ($fila) => $fila['errores'] !== [])) {
            throw ValidationException::withMessages(['archivo' => 'El archivo contiene filas que ya no son válidas. Genera otra vista previa.']);
        }

        DB::transaction(function () use ($filas, $inventario, $auditoria, $request) {
            $actor = $request->user()->id;
            $lote = $inventario->operacion(array_column($filas, 'datos'), 'INVENTARIO_INICIAL', 'Importación de inventario inicial', $actor);
            $auditoria->registrar('inventario', 'IMPORTACION_CONFIRMADA', 'lote_inventario', $lote, $actor,
                despues: ['filas' => count($filas)]);
        });
        $request->session()->forget('inventario.preview');

        return response()->json(['importados' => count($filas)], 201);
    }

    private function file(Request $request): UploadedFile
    {
        return $request->validate(['archivo' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:2048']])['archivo'];
    }

    private function leer(UploadedFile $file, ArchivoCatalogo $archivo, Inventario $inventario): array
    {
        $rows = $archivo->leer($file, self::HEADERS);
        if (count($rows) > 200) {
            throw ValidationException::withMessages(['archivo' => 'La plantilla admite hasta 200 filas.']);
        }
        $skus = array_map(fn (array $row) => mb_strtoupper(trim((string) ($row[0] ?? ''))), $rows);
        $productos = Producto::whereIn('sku', array_unique($skus))->get();
        $historial = MovimientoInventario::whereIn('producto_id', $productos->modelKeys())
            ->distinct()->pluck('producto_id')->flip();
        $productos = $productos->keyBy('sku');
        $reglas = LineasInventario::reglas(true);
        // El identificador viene de la consulta por SKU, no de un campo del archivo.
        $reglas['lineas.*.producto_id'] = ['required', 'integer'];
        $filas = [];
        $seen = [];
        foreach ($rows as $index => $cells) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (count(array_filter($cells, fn ($cell) => $cell !== '')) === 0) {
                continue;
            }
            [, $cantidad, $costo, $series] = array_pad($cells, 4, '');
            $sku = $skus[$index];
            $producto = $productos->get($sku);
            $linea = [
                'producto_id' => $producto?->id, 'cantidad' => $cantidad,
                'costo_unitario' => str_replace(',', '.', $costo),
                'series' => $series === '' ? [] : json_decode($series),
            ];
            $validator = Validator::make(['lineas' => [$linea]], $reglas);
            $errors = $validator->errors()->all();
            if (! $producto?->activo) {
                $errors[] = 'El SKU no corresponde a un producto activo.';
            } elseif ($producto->stock_actual !== 0 || $historial->has($producto->id)) {
                $errors[] = 'El producto ya tiene historial de inventario.';
            } elseif ($errors === []) {
                try {
                    $inventario->validarSeries($producto, $linea);
                } catch (ValidationException $error) {
                    $errors[] = $error->getMessage();
                }
            }
            if (isset($seen[$sku])) {
                $errors[] = 'El SKU está repetido en el archivo.';
            }
            $seen[$sku] = true;
            $filas[] = [
                'fila' => $index + 2, 'sku' => $sku, 'cantidad' => $cantidad, 'errores' => $errors,
                'datos' => $errors === [] ? $linea : null,
            ];
        }
        if ($filas === []) {
            throw ValidationException::withMessages(['archivo' => 'La hoja no contiene filas.']);
        }

        return $filas;
    }
}
