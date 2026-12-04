<?php

namespace App\Services;

use App\Http\Requests\SaveProductoRequest;
use App\Models\Categoria;
use App\Models\CodigoBarra;
use App\Models\Marca;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\WithReadFilter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use ZipArchive;

class ArchivoCatalogo implements IReadFilter, WithReadFilter
{
    public const HEADERS = [
        'sku', 'nombre', 'modelo', 'categoria', 'marca', 'descripcion',
        'precio_venta', 'precio_minimo', 'stock_minimo', 'requiere_serie', 'activo', 'caracteristicas', 'codigos_barras',
    ];

    private const MAX_ROWS = 500;

    private bool $overflow = false;

    public function readFilter(): IReadFilter
    {
        return $this;
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if ($row > self::MAX_ROWS + 1 || strlen($columnAddress) > 1 || $columnAddress > 'M') {
            $this->overflow = true;

            return false;
        }

        return true;
    }

    public function leer(UploadedFile $file, array $columnas): array
    {
        $this->overflow = false;
        $format = strtolower($file->getClientOriginalExtension());
        if ($format === 'xlsx') {
            $this->validarContenedor($file);
        }

        try {
            $sheets = Excel::toArray($this, $file, null, $format === 'xlsx' ? 'Xlsx' : 'Csv');
        } catch (ReaderException) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo como '.$format.'.']);
        }

        if ($this->overflow || count($sheets) !== 1 || count($sheets[0]) > self::MAX_ROWS + 1) {
            throw ValidationException::withMessages(['archivo' => 'Usa una sola hoja con hasta 500 productos y las columnas de la plantilla.']);
        }

        $rows = $sheets[0];
        $headings = array_map(fn ($cell) => trim((string) $cell, " \t\n\r\xEF\xBB\xBF"), array_shift($rows) ?? []);
        if ($headings !== $columnas) {
            throw ValidationException::withMessages(['archivo' => 'Las columnas deben coincidir con la plantilla.']);
        }

        return $rows;
    }

    public function analizar(UploadedFile $file): array
    {
        $rows = $this->leer($file, self::HEADERS);

        $categories = Categoria::pluck('id', 'nombre_normalizado');
        $brands = Marca::pluck('id', 'nombre_normalizado');
        $seenSku = [];
        $seenCode = [];
        $results = [];

        foreach ($rows as $offset => $cells) {
            $cells = array_map(fn ($cell) => is_bool($cell) ? (string) (int) $cell : trim((string) $cell), $cells);
            if (! array_filter($cells, fn (string $cell) => $cell !== '')) {
                continue;
            }
            $row = array_combine(self::HEADERS, array_pad($cells, count(self::HEADERS), ''));
            $payload = SaveProductoRequest::normalize([
                ...$row,
                'categoria_id' => $categories->get(mb_strtolower($row['categoria'])),
                'marca_id' => $brands->get(mb_strtolower($row['marca'])),
                'requiere_serie' => $this->booleano($row['requiere_serie']),
                'activo' => $this->booleano($row['activo']),
                'precio_venta' => str_replace(',', '.', $row['precio_venta']),
                'precio_minimo' => str_replace(',', '.', $row['precio_minimo']),
                'modelo' => $row['modelo'] === '' ? null : $row['modelo'],
                'descripcion' => $row['descripcion'] === '' ? null : $row['descripcion'],
                'caracteristicas' => $this->caracteristicas($row['caracteristicas']),
            ]);

            $validator = Validator::make($payload, SaveProductoRequest::fields(), SaveProductoRequest::fieldMessages());
            $validator->fails();
            $errors = $validator->errors();

            if ($row['caracteristicas'] !== '' && $payload['caracteristicas'] === null) {
                $errors->add('caracteristicas', 'Las características deben ser un objeto JSON de textos.');
            }
            if ($payload['sku'] !== '') {
                if (isset($seenSku[$payload['sku']])) {
                    $errors->add('sku', 'SKU repetido en el archivo.');
                }
                $seenSku[$payload['sku']] = true;
            }

            $codes = $row['codigos_barras'] === '' ? [] : json_decode($row['codigos_barras'], false, 4);
            if (! is_array($codes) || count($codes) > 20) {
                $errors->add('codigos_barras', 'Usa una lista JSON con hasta 20 códigos de texto.');
                $codes = [];
            }

            foreach ($codes as $code) {
                if (! is_string($code) || trim($code) === '' || trim($code) !== $code || mb_strlen($code) > 100) {
                    $errors->add('codigos_barras', 'Cada código debe ser texto sin espacios externos y tener hasta 100 caracteres.');

                    continue;
                }
                if (isset($seenCode[$code]) || CodigoBarra::where('codigo', $code)->exists()) {
                    $errors->add('codigos_barras', "Código duplicado: {$code}.");
                }
                $seenCode[$code] = true;
            }

            $results[] = [
                'fila' => $offset + 2,
                'sku' => $payload['sku'],
                'nombre' => $row['nombre'],
                'categoria' => $row['categoria'],
                'marca' => $row['marca'],
                'precio_venta' => $row['precio_venta'],
                'errores' => $errors->all(),
                'datos' => $errors->isEmpty() ? $validator->validated() : [],
                'codigos' => $codes,
            ];
        }

        if ($results === []) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no contiene productos.']);
        }

        return $results;
    }

    public function importar(array $rows, Catalogo $catalogo): int
    {
        if (collect($rows)->contains(fn (array $row) => $row['errores'] !== [])) {
            throw ValidationException::withMessages(['archivo' => 'Corrige las filas incorrectas y genera otra vista previa.']);
        }

        return DB::transaction(function () use ($rows, $catalogo) {
            foreach ($rows as $row) {
                $producto = $catalogo->guardar($row['datos']);
                foreach ($row['codigos'] as $code) {
                    $catalogo->agregarCodigo($producto, $code);
                }
            }

            return count($rows);
        });
    }

    private function booleano(string $value): ?bool
    {
        return match (mb_strtolower($value)) {
            '1', 'true', 'sí', 'si' => true,
            '0', 'false', 'no' => false,
            default => null,
        };
    }

    private function caracteristicas(string $value): ?array
    {
        $object = json_decode($value, false, 4);

        return is_object($object) ? (array) $object : null;
    }

    private function validarContenedor(UploadedFile $file): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['archivo' => 'El archivo XLSX no es válido.']);
        }

        try {
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $size += $zip->statIndex($index)['size'];
            }
            if ($size > 16 * 1024 * 1024) {
                throw ValidationException::withMessages(['archivo' => 'El contenido descomprimido del XLSX supera 16 MB.']);
            }
        } finally {
            $zip->close();
        }
    }
}
