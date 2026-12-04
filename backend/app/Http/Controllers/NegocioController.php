<?php

namespace App\Http\Controllers;

use App\Models\ConfiguracionNegocio;
use App\Services\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NegocioController extends Controller
{
    public function currency()
    {
        return response()->json(['moneda' => 'BOB']);
    }

    public function show()
    {
        $data = ConfiguracionNegocio::actual();

        return response()->json(Arr::except($data, ['logo', 'logo_tipo']) + ['tiene_logo' => (bool) $data['logo']]);
    }

    public function update(Request $request, Auditoria $auditoria)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'nit' => ['nullable', 'string', 'max:60'],
            'direccion' => ['nullable', 'string', 'max:250'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'moneda' => ['sometimes', Rule::in(['BOB'])],
            'pie' => ['nullable', 'string', 'max:500'],
            'condiciones' => ['nullable', 'string', 'max:1200'],
            'ancho' => ['required', Rule::in([58, 80])],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:512', 'dimensions:max_width=1600,max_height=1600'],
            'quitar_logo' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $data, $auditoria) {
            DB::table('configuracion_negocio')->insertOrIgnore(['id' => 1, 'datos' => '{}']);
            $record = ConfiguracionNegocio::lockForUpdate()->findOrFail(1);
            $anterior = $record->datos;
            $updated = array_replace($anterior, Arr::except($data, ['logo', 'quitar_logo']), ['moneda' => 'BOB']);
            if ($request->boolean('quitar_logo')) {
                $updated['logo'] = null;
                $updated['logo_tipo'] = null;
            }
            if ($file = $request->file('logo')) {
                $updated['logo'] = 'data:'.$file->getMimeType().';base64,'.base64_encode($file->get());
                $updated['logo_tipo'] = $file->getMimeType();
            }
            $record->update(['datos' => $updated]);
            $cambios = array_keys(array_filter($updated, fn ($value, $key) => $value !== ($anterior[$key] ?? null), ARRAY_FILTER_USE_BOTH));
            if ($cambios !== []) {
                $auditoria->registrar('negocio', 'CONFIGURACION_MODIFICADA', 'negocio', 1, $request->user()->id,
                    ['moneda' => $anterior['moneda'] ?? 'BOB', 'ancho' => $anterior['ancho'] ?? 80, 'tiene_logo' => ! empty($anterior['logo'])],
                    ['moneda' => 'BOB', 'ancho' => $updated['ancho'], 'tiene_logo' => ! empty($updated['logo']), 'campos' => $cambios]);
            }
        });

        return $this->show();
    }
}
