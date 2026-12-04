<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnidadProducto extends Model
{
    protected $table = 'unidades_producto';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['costo_adquisicion' => 'decimal:6', 'registrado_en' => 'datetime'];
}
