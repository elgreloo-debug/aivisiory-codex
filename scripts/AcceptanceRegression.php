<?php
declare(strict_types=1);
namespace AIVisiory\Verification;

/** Compare criterion identities. An unrelated new PASS must never hide a regression. */
final class AcceptanceRegression
{
    public static function gates(string $key, array $before, array $after): void
    {
        if (($before['object'] ?? null) !== $key || ($after['object'] ?? null) !== $key
            || !is_array($before['gates'] ?? null) || !is_array($after['gates'] ?? null)) {
            throw new \RuntimeException("Invalid acceptance object $key");
        }
        foreach ($before['gates'] as $id => $gate) {
            if (($gate['status'] ?? null) === 'PASS' && ($after['gates'][$id]['status'] ?? null) !== 'PASS') {
                throw new \RuntimeException("Lost acceptance $key/$id");
            }
        }
    }

    public static function general(array $before, array $after): void
    {
        foreach (['baseline', 'baseline_sha256', 'overrides'] as $field) {
            if (!isset($before[$field], $after[$field])) {
                throw new \RuntimeException("Missing matrix field $field");
            }
        }
        if ($before['baseline'] !== $after['baseline'] || $before['baseline_sha256'] !== $after['baseline_sha256']
            || !is_array($before['overrides']) || !is_array($after['overrides'])) {
            throw new \RuntimeException('Changed acceptance baseline');
        }
        foreach ($before['overrides'] as $id => $entry) {
            if (($entry['status'] ?? null) === 'COMPLETE_LOCAL'
                && ($after['overrides'][$id]['status'] ?? null) !== 'COMPLETE_LOCAL') {
                throw new \RuntimeException("Lost general acceptance $id");
            }
        }
    }
}
