<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleVentaUnidad extends Model
{
    public $timestamps = false;

    protected $table = 'detalle_venta_unidades';

    protected $guarded = ['id'];

    protected $casts = ['costo_adquisicion' => 'decimal:6'];
}
