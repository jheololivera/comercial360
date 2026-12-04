<?php

namespace App\Http\Controllers;

use App\Services\ArchivoCatalogo;
use App\Services\Auditoria;
use App\Services\Catalogo;
use App\Services\ExportacionCatalogo;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class CatalogoArchivoController extends Controller
{
    public function template(string $formato)
    {
        return Excel::download(new ExportacionCatalogo(true, $formato === 'csv'), "plantilla-catalogo.{$formato}");
    }

    public function export(string $formato)
    {
        return Excel::download(new ExportacionCatalogo(false, $formato === 'csv'), "catalogo.{$formato}");
    }

    public function preview(Request $request, ArchivoCatalogo $catalogo)
    {
        $request->session()->forget('catalogo.vista_previa');
        $file = $this->archivo($request);
        $rows = $catalogo->analizar($file);
        $digest = hash_file('sha256', $file->getRealPath());
        $valid = ! collect($rows)->contains(fn (array $row) => $row['errores'] !== []);

        if ($valid) {
            $request->session()->put('catalogo.vista_previa', [
                'digest' => $digest,
                'formato' => strtolower($file->getClientOriginalExtension()),
                'vence' => now()->addMinutes(15)->timestamp,
            ]);
        }

        return response()->json([
            'digest' => $valid ? $digest : null,
            'filas' => array_map(fn (array $row) => Arr::except($row, ['datos', 'codigos']), $rows),
        ]);
    }

    public function import(Request $request, ArchivoCatalogo $archivos, Catalogo $catalogo, Auditoria $auditoria)
    {
        $request->validate(['digest' => ['required', 'string', 'size:64'], 'confirmar' => ['accepted']]);
        $file = $this->archivo($request);
        $preview = $request->session()->get('catalogo.vista_previa');

        if (! $preview || now()->timestamp >= $preview['vence']
            || $preview['formato'] !== strtolower($file->getClientOriginalExtension())
            || ! hash_equals($preview['digest'], $request->input('digest'))
            || ! hash_equals($preview['digest'], hash_file('sha256', $file->getRealPath()))) {
            throw ValidationException::withMessages(['archivo' => 'Genera una vista previa válida del mismo archivo antes de confirmar.']);
        }

        $rows = $archivos->analizar($file);
        $count = DB::transaction(function () use ($rows, $archivos, $catalogo, $auditoria, $request) {
            $count = $archivos->importar($rows, $catalogo);
            $auditoria->registrar('catalogo', 'IMPORTACION_CONFIRMADA', 'lote_catalogo', (string) Str::uuid(),
                $request->user()->id, despues: ['filas' => $count]);

            return $count;
        });
        $request->session()->forget('catalogo.vista_previa');

        return response()->json(['importados' => $count], 201);
    }

    private function archivo(Request $request): UploadedFile
    {
        return $request->validate(['archivo' => ['required', 'file', 'extensions:xlsx,csv', 'mimes:xlsx,csv,txt', 'max:2048']])['archivo'];
    }
}
