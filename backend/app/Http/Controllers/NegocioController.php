<?php

namespace App\Http\Controllers;

use App\Models\ConfiguracionNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NegocioController extends Controller
{
    public function currency()
    {
        return response()->json(['moneda' => ConfiguracionNegocio::actual()['moneda']]);
    }

    public function show()
    {
        $data = ConfiguracionNegocio::actual();

        return response()->json(Arr::except($data, ['logo', 'logo_tipo']) + ['tiene_logo' => (bool) $data['logo']]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'nit' => ['nullable', 'string', 'max:60'],
            'direccion' => ['nullable', 'string', 'max:250'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'moneda' => ['required', Rule::in(['BOB', 'USD', 'EUR', 'PEN', 'BRL', 'ARS'])],
            'pie' => ['nullable', 'string', 'max:500'],
            'condiciones' => ['nullable', 'string', 'max:1200'],
            'ancho' => ['required', Rule::in([58, 80])],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:512', 'dimensions:max_width=1600,max_height=1600'],
            'quitar_logo' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $data) {
            DB::table('configuracion_negocio')->insertOrIgnore(['id' => 1, 'datos' => '{}']);
            $record = ConfiguracionNegocio::lockForUpdate()->findOrFail(1);
            $updated = array_replace($record->datos, Arr::except($data, ['logo', 'quitar_logo']));
            if ($request->boolean('quitar_logo')) {
                $updated['logo'] = null;
                $updated['logo_tipo'] = null;
            }
            if ($file = $request->file('logo')) {
                $path = $file->store('logos-negocio', config('ventas.logo_disk'));
                abort_unless($path, 503, 'No se pudo guardar el logo.');
                $updated['logo'] = $path;
                $updated['logo_tipo'] = $file->getMimeType();
            }
            $record->update(['datos' => $updated]);
        });

        return $this->show();
    }
}
