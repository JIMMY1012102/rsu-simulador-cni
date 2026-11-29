<?php

namespace App\Services\Dwh;

use Illuminate\Support\Facades\DB;

class DwhConfiguration
{
    private const DEFAULTS = [
        'calidad_min_respuestas' => 20,
        'estabilidad_cv_verde' => 10,
        'estabilidad_cv_amarillo' => 20,
        'caida_brusca_pct' => 20,
    ];

    public function get(string $key): int
    {
        $value = DB::table('dwh_configuracion')->where('clave', $key)->value('valor');

        return (int) ($value ?? (self::DEFAULTS[$key] ?? 0));
    }

    public function all(): array
    {
        return collect(self::DEFAULTS)->mapWithKeys(fn ($default, $key) => [$key => $this->get($key)])->all();
    }

    public function save(array $values, int $userId): void
    {
        foreach ($values as $key => $value) {
            DB::table('dwh_configuracion')->updateOrInsert(
                ['clave' => $key],
                ['valor' => (string) $value, 'actualizado_por' => $userId, 'updated_at' => now()]
            );
        }
    }
}
