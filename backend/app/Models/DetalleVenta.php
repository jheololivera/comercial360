<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DetalleVenta extends Model
{
    public $timestamps = false;

    protected $table = 'detalle_ventas';

    protected $guarded = ['id'];

    protected $casts = [
        'precio_lista' => 'decimal:2', 'precio_unitario' => 'decimal:2',
        'subtotal' => 'decimal:2', 'costo_unitario' => 'decimal:6', 'costo_total' => 'decimal:6',
    ];

    public function unidades(): HasMany
    {
        return $this->hasMany(DetalleVentaUnidad::class, 'detalle_venta_id');
    }
}
