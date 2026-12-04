<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Support\LazyCollection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class ExportacionCatalogo extends StringValueBinder implements FromGenerator, WithCustomValueBinder, WithHeadings
{
    public function __construct(private bool $plantilla = false, private bool $csv = false) {}

    public function headings(): array
    {
        return ArchivoCatalogo::HEADERS;
    }

    public function generator(): \Generator
    {
        $products = $this->plantilla ? LazyCollection::empty() : Producto::with(['categoria', 'marca', 'codigos'])->lazyById();

        foreach ($products as $product) {
            yield [
                $this->text($product->sku),
                $this->text($product->nombre),
                $this->text($product->modelo),
                $this->text($product->categoria->nombre),
                $this->text($product->marca->nombre),
                $this->text($product->descripcion),
                $product->precio_venta,
                $product->precio_minimo,
                (string) $product->stock_minimo,
                $product->requiere_serie ? '1' : '0',
                $product->activo ? '1' : '0',
                json_encode($product->caracteristicas ?? (object) [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $product->codigos->pluck('codigo')->toJson(JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ];
        }
    }

    private function text(?string $value): string
    {
        $value ??= '';
        if ($this->csv && preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
