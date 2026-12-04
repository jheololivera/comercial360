<?php

namespace App\Services;

use Generator;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class ExportacionReporte extends StringValueBinder implements FromGenerator, WithCustomValueBinder, WithHeadings, WithStrictNullComparison
{
    private const NUMERICAS = ['cantidad', 'subtotal', 'descuento', 'total', 'stock_actual', 'stock_minimo', 'valor', 'entradas', 'salidas', 'vendidos'];

    private array $campos;

    public function __construct(private Builder $consulta, private array $columnas)
    {
        $this->campos = array_keys($columnas);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        $campo = $this->campos[Coordinate::columnIndexFromString($cell->getColumn()) - 1] ?? null;
        if ($cell->getRow() > 1 && in_array($campo, self::NUMERICAS, true)
            && preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $value)
            && strlen(ltrim(str_replace(['-', '.'], '', (string) $value), '0')) <= 15) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function headings(): array
    {
        return array_values($this->columnas);
    }

    public function generator(): Generator
    {
        foreach ($this->consulta->cursor() as $fila) {
            yield array_map(fn ($columna) => $fila->{$columna}, $this->campos);
        }
    }

    public function csv(string $nombre)
    {
        return response()->streamDownload(function () {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $this->headings(), escape: '');
            foreach ($this->generator() as $fila) {
                $segura = array_map(static function ($valor, $campo) {
                    if (is_string($valor) && ! in_array($campo, self::NUMERICAS, true) && preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/u', $valor)) {
                        return "'".$valor;
                    }

                    return $valor;
                }, $fila, $this->campos);
                fputcsv($salida, $segura, escape: '');
            }
            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
