<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleCompra extends Model
{
    protected $table = 'detalle_compras';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['series' => 'array', 'costo_unitario' => 'decimal:6', 'subtotal' => 'decimal:2', 'costo_anterior' => 'decimal:6'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
