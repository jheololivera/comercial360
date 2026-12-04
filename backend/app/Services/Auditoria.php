<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Auditoria
{
    public static function solicitud(): string
    {
        $atributos = request()->attributes;
        if (! $atributos->has('solicitud_id')) {
            $atributos->set('solicitud_id', (string) Str::uuid());
        }

        return $atributos->get('solicitud_id');
    }

    /**
     * Los productores proyectan campos explícitos. Nunca pasar una solicitud, un modelo
     * completo, texto libre, información de clientes o material de autenticación.
     */
    public function registrar(string $modulo, string $accion, string $entidad, int|string|null $id = null,
        ?int $actor = null, array $antes = [], array $despues = [], ?string $motivo = null): void
    {
        DB::table('auditoria')->insert([
            'usuario_id' => $actor, 'modulo' => $modulo, 'accion' => $accion,
            'entidad' => $entidad, 'entidad_id' => $id === null ? null : (string) $id,
            'antes' => $antes === [] ? null : json_encode($antes, JSON_THROW_ON_ERROR),
            'despues' => $despues === [] ? null : json_encode($despues, JSON_THROW_ON_ERROR),
            'motivo' => $motivo, 'solicitud_id' => self::solicitud(), 'fecha' => now(),
        ]);
    }
}
