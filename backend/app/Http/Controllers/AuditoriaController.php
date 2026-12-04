<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltroAuditoriaRequest;
use App\Services\ExportacionReporte;
use App\Services\PeriodoReporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AuditoriaController extends Controller
{
    public function index(FiltroAuditoriaRequest $request): array
    {
        $filtros = $request->validated();
        $periodo = PeriodoReporte::desde($filtros);
        $filas = $this->consulta($filtros, $periodo)->paginate(25);
        $filas->through(static function (object $fila) {
            foreach (['antes', 'despues'] as $campo) {
                $fila->{$campo} = $fila->{$campo} === null ? null : json_decode($fila->{$campo}, flags: JSON_THROW_ON_ERROR);
            }

            return $fila;
        });

        return ['periodo' => $periodo->limites(), 'filas' => $filas];
    }

    public function exportar(FiltroAuditoriaRequest $request)
    {
        $filtros = $request->validated();
        $consulta = $this->consulta($filtros, PeriodoReporte::desde($filtros));

        return (new ExportacionReporte($consulta, [
            'fecha' => 'Fecha UTC', 'usuario_id' => 'Usuario ID', 'usuario' => 'Usuario', 'modulo' => 'Módulo',
            'accion' => 'Acción', 'entidad' => 'Entidad', 'entidad_id' => 'Registro', 'antes' => 'Anterior',
            'despues' => 'Posterior', 'motivo' => 'Motivo', 'solicitud_id' => 'Solicitud',
        ]))->csv('auditoria.csv');
    }

    private function consulta(array $filtros, PeriodoReporte $periodo): Builder
    {
        $consulta = DB::table('auditoria as a')->leftJoin('users as u', 'u.id', '=', 'a.usuario_id')
            ->select('a.*', 'u.name as usuario')->orderByDesc('a.fecha')->orderByDesc('a.id');
        foreach (['usuario_id', 'modulo', 'accion'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where("a.{$campo}", $filtros[$campo]);
            }
        }

        return $periodo->aplicar($consulta, 'a.fecha');
    }
}
