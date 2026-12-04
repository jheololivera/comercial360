<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class PeriodoReporte
{
    public const ZONA = 'America/La_Paz';

    public function __construct(public CarbonImmutable $inicio, public CarbonImmutable $fin) {}

    public static function desde(array $filtros, string $predeterminado = 'mes'): self
    {
        $hoy = CarbonImmutable::today(self::ZONA);
        $periodo = $filtros['periodo'] ?? (isset($filtros['desde']) ? 'personalizado' : $predeterminado);
        [$inicio, $fin] = match ($periodo) {
            'hoy' => [$hoy, $hoy->addDay()],
            'ayer' => [$hoy->subDay(), $hoy],
            'semana' => [$hoy->startOfWeek(CarbonImmutable::MONDAY), $hoy->addDay()],
            'mes' => [$hoy->startOfMonth(), $hoy->addDay()],
            'anterior' => [$hoy->startOfMonth()->subMonth(), $hoy->startOfMonth()],
            'personalizado' => [
                CarbonImmutable::parse($filtros['desde'], self::ZONA),
                CarbonImmutable::parse($filtros['hasta'], self::ZONA)->addDay(),
            ],
        };
        if ($inicio->diffInDays($fin) > 366) {
            throw ValidationException::withMessages(['hasta' => 'El período admite hasta 366 días.']);
        }

        return new self($inicio, $fin);
    }

    public function anterior(): self
    {
        return new self($this->inicio->subDays((int) $this->inicio->diffInDays($this->fin)), $this->inicio);
    }

    public function limites(): array
    {
        return ['desde' => $this->inicio->toDateString(), 'hasta' => $this->fin->subDay()->toDateString()];
    }

    public function aplicar(Builder $query, string $columna, bool $civil = false): Builder
    {
        $inicio = $civil ? $this->inicio->toDateString() : $this->inicio->utc()->toDateTimeString();
        $fin = $civil ? $this->fin->toDateString() : $this->fin->utc()->toDateTimeString();

        return $query->where($columna, '>=', $inicio)->where($columna, '<', $fin);
    }

    public static function dia(string $columna): string
    {
        return DB::getDriverName() === 'pgsql'
            ? "CAST({$columna} AT TIME ZONE 'America/La_Paz' AS date)"
            : "date({$columna}, '-4 hours')";
    }
}
