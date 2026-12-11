<?php

namespace App\Libraries;

/**
 * Détermination des niveaux d'approbation requis.
 * Les seuils sont fournis par l'appelant (lus en base), jamais codés en dur ici.
 */
final class ApprovalPolicy
{
    /**
     * @param list<array{level: int, max_amount: string|null}> $levels
     *
     * @return list<int>
     */
    public static function requiredLevels(array $levels, $amount, bool $cumulative): array
    {
        usort($levels, static fn (array $a, array $b): int => $a['level'] <=> $b['level']);

        if ($levels === []) {
            return [];
        }

        $highest = null;
        foreach ($levels as $level) {
            $max = $level['max_amount'] ?? null;
            if ($max === null || Decimal::compare($amount, $max, Decimal::AMOUNT_SCALE) <= 0) {
                $highest = (int) $level['level'];
                break;
            }
        }

        if ($highest === null) {
            $last    = end($levels);
            $highest = (int) $last['level'];
        }

        $required = [];
        foreach ($levels as $level) {
            if ((int) $level['level'] <= $highest) {
                $required[] = (int) $level['level'];
            }
        }

        if (! $cumulative) {
            return [$highest];
        }

        return $required;
    }

    /**
     * @param list<int> $required
     * @param list<int> $approved
     *
     * @return list<int>
     */
    public static function pendingLevels(array $required, array $approved): array
    {
        return array_values(array_diff($required, $approved));
    }

    /**
     * Le prochain niveau à valider est le plus petit niveau requis non encore approuvé.
     *
     * @param list<int> $required
     * @param list<int> $approved
     */
    public static function nextLevel(array $required, array $approved): ?int
    {
        $pending = self::pendingLevels($required, $approved);
        sort($pending);

        return $pending[0] ?? null;
    }

    /**
     * @param list<int> $required
     * @param list<int> $approved
     */
    public static function isComplete(array $required, array $approved): bool
    {
        return self::pendingLevels($required, $approved) === [];
    }
}
