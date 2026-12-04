<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    public $timestamps = false;

    protected $table = 'pagos';

    protected $guarded = ['id'];

    protected $casts = ['importe' => 'decimal:2', 'recibido' => 'decimal:2', 'cambio' => 'decimal:2'];
}
