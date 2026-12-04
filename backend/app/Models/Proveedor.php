<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = ['nombre', 'documento', 'contacto', 'telefono', 'direccion', 'correo', 'observaciones', 'activo'];

    protected $casts = ['activo' => 'boolean'];
}
