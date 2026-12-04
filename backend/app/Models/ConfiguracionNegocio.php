<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionNegocio extends Model
{
    public $timestamps = false;

    protected $table = 'configuracion_negocio';

    protected $fillable = ['id', 'datos'];

    protected $casts = ['datos' => 'array'];

    public static function actual(): array
    {
        return ['moneda' => 'BOB'] + (self::find(1)?->datos ?? []) + [
            'nombre' => config('app.name'), 'nit' => null, 'direccion' => null, 'telefono' => null,
            'pie' => null, 'condiciones' => null, 'ancho' => 80, 'logo' => null,
        ];
    }
}
