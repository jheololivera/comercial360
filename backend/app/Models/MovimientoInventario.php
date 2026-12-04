<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoInventario extends Model
{
    protected $table = 'movimientos_inventario';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['registrado_en' => 'datetime'];
}
