<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodigoBarra extends Model
{
    protected $table = 'codigos_barras';

    protected $fillable = ['codigo'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
