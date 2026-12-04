<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    public $timestamps = false;

    protected $table = 'ventas';

    protected $guarded = ['id'];

    protected $casts = [
        'fecha' => 'datetime', 'anulado_en' => 'datetime', 'reembolsado_en' => 'datetime',
        'cliente_historico' => 'array', 'negocio_historico' => 'array',
        'subtotal' => 'decimal:2', 'descuento' => 'decimal:2', 'total' => 'decimal:2',
        'importe_revertido' => 'decimal:2', 'importe_reembolsado' => 'decimal:2',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleVenta::class)->orderBy('id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }
}
