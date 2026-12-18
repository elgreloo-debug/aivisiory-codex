<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

require_once __DIR__.'/Policy.php';

final class ReviewPolicy
{
    // Unix seconds. Reaching the threshold never authorizes a deletion.
    public static function review(string $category, int $created, int $now, bool $hold, bool $protected): string
    {
        $days = Policy::load()['retention_days'][$category] ?? null;
        if (!is_int($days) || $days < 1 || $created < 0 || $created > $now) {
            throw new \InvalidArgumentException('INVALID_RETENTION_INPUT');
        }
        if ($hold) return 'HOLD';
        if ($protected || $category === 'financial_records') return 'PROTECTED';
        return $now - $created >= $days * 86400 ? 'REVIEW_REQUIRED' : 'KEEP';
    }

    public static function recovery(?int $snapshotAgeSeconds, float $elapsedSeconds): array
    {
        $goals = Policy::load()['recovery_objectives'] ?? [];
        foreach (['rpo_hours','rto_hours'] as $key) {
            if (!is_int($goals[$key] ?? null) || $goals[$key] <= 0) {
                throw new \RuntimeException('INVALID_RECOVERY_POLICY');
            }
        }
        if ($snapshotAgeSeconds < 0 || !is_finite($elapsedSeconds) || $elapsedSeconds < 0) {
            throw new \InvalidArgumentException('INVALID_DRILL_TIMES');
        }
        return $goals + [
            'within_rpo' => $snapshotAgeSeconds === null ? null : $snapshotAgeSeconds <= 3600 * $goals['rpo_hours'],
            'within_rto' => $elapsedSeconds <= 3600 * $goals['rto_hours'],
        ];
    }
}
