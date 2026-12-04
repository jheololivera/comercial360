<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'productos';

    protected $fillable = [
        'sku', 'nombre', 'modelo', 'categoria_id', 'marca_id', 'descripcion',
        'precio_venta', 'precio_minimo', 'stock_minimo', 'requiere_serie', 'activo', 'caracteristicas',
    ];

    protected $casts = [
        'precio_venta' => 'decimal:2',
        'precio_minimo' => 'decimal:2',
        'costo_promedio' => 'decimal:6',
        'stock_actual' => 'integer',
        'stock_minimo' => 'integer',
        'requiere_serie' => 'boolean',
        'activo' => 'boolean',
        'caracteristicas' => 'object',
    ];

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function codigos(): HasMany
    {
        return $this->hasMany(CodigoBarra::class)->orderBy('id');
    }
}
