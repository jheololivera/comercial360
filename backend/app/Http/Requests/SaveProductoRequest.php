<?php

namespace App\Http\Requests;

use App\Models\Producto;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(self::normalize($this->all()));
    }

    public static function normalize(array $data): array
    {
        if (is_string($data['sku'] ?? null)) {
            $data['sku'] = mb_strtoupper(trim($data['sku']));
        }

        return $data;
    }

    public function rules(): array
    {
        return self::fields($this->route('producto'));
    }

    public static function fields(?Producto $producto = null): array
    {
        $unique = Rule::unique('productos', 'sku');
        if ($producto) {
            $unique->ignore($producto);
        }

        $money = ['required', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'];

        return [
            'sku' => ['required', 'string', 'max:80', $unique],
            'nombre' => ['required', 'string', 'max:150'],
            'modelo' => ['nullable', 'string', 'max:120'],
            'categoria_id' => ['required', 'integer', 'exists:categorias,id'],
            'marca_id' => ['required', 'integer', 'exists:marcas,id'],
            'descripcion' => ['nullable', 'string', 'max:4000'],
            'precio_venta' => $money,
            'precio_minimo' => [...$money, 'lte:precio_venta'],
            'stock_minimo' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'requiere_serie' => ['required', 'boolean'],
            'activo' => ['required', 'boolean'],
            'stock_actual' => ['missing'],
            'costo_promedio' => ['missing'],
            'caracteristicas' => ['nullable', 'array', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_array($value)) {
                    return;
                }

                foreach ($value as $name => $entry) {
                    if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 80
                        || ! is_string($entry) || trim($entry) === '' || mb_strlen($entry) > 250) {
                        $fail('Cada característica necesita un nombre y un valor de texto válidos.');

                        return;
                    }
                }
            }],
        ];
    }

    public function messages(): array
    {
        return self::fieldMessages();
    }

    public static function fieldMessages(): array
    {
        return [
            'required' => 'Completa el campo :attribute.',
            'exists' => 'El campo :attribute no corresponde a un registro existente.',
            'max.string' => 'El campo :attribute admite hasta :max caracteres.',
            'max.array' => 'El campo :attribute admite hasta :max elementos.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'boolean' => 'El campo :attribute debe indicar sí o no.',
            'sku.unique' => 'El SKU ya está registrado.',
            'precio_minimo.lte' => 'El precio mínimo no puede superar el precio de venta.',
            'precio_venta.regex' => 'Usa un precio de venta no negativo con hasta dos decimales.',
            'precio_minimo.regex' => 'Usa un precio mínimo no negativo con hasta dos decimales.',
            'stock_actual.missing' => 'El stock actual se gestiona mediante movimientos de inventario.',
            'costo_promedio.missing' => 'El costo promedio se gestiona mediante movimientos de inventario.',
        ];
    }
}
