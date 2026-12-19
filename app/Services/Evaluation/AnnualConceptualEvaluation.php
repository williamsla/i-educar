<?php

namespace App\Services\Evaluation;

use Illuminate\Support\Facades\DB;
use Throwable;

class AnnualConceptualEvaluation
{
    private static ?bool $enabled = null;

    /**
     * Avaliação conceitual anual: uma única avaliação no ano letivo.
     * No i-Educar o município informa ANNUAL_CONCEPT no .env.
     * Com conexão ao i-Diário, a configuração de lá também vale.
     */
    public static function enabled(): bool
    {
        if (self::$enabled !== null) {
            return self::$enabled;
        }

        self::$enabled = self::fromEnv() || (self::fromIdiario() ?? false);

        return self::$enabled;
    }

    public static function reset(): void
    {
        self::$enabled = null;
    }

    private static function fromEnv(): bool
    {
        return self::truthy(config('app.annual_concept'));
    }

    private static function fromIdiario(): ?bool
    {
        $cfg = config('database.connections.idiario');
        $configured = !empty($cfg['url'])
            || (!empty($cfg['host']) && !empty($cfg['database']) && !empty($cfg['username']));

        if (!$configured) {
            return null;
        }

        try {
            $row = DB::connection('idiario')->selectOne(
                'SELECT annual_conceptual_evaluation FROM public.general_configurations ORDER BY id ASC LIMIT 1'
            );
        } catch (Throwable) {
            return null;
        }

        if ($row === null || !isset($row->annual_conceptual_evaluation)) {
            return null;
        }

        return self::truthy($row->annual_conceptual_evaluation);
    }

    private static function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 't', 'yes', 'on'], true);
    }
}
