<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(77);
require_once __DIR__.'/AcceptanceBatch.php';

/**
 * Companion to recheck_acceptance.php plan. Rechecking existing claims cannot
 * supply gates absent from historical records. This inventory grants no PASS.
 */
final class AcceptanceGaps
{
    private const PREFIX = 'verification/full-acceptance/';

    public static function inventory(array $criteria, iterable $records): array
    {
        $needed = [];
        $summary = [];
        foreach ($criteria as $row) {
            $id = $row['id'] ?? '';
            if (!is_string($id) || $id === '') throw new RuntimeException('Invalid criterion');
            if (!preg_match('~^(service|factor):~', $id)) continue;
            if (!preg_match('~^(service|factor):([A-Za-z0-9_]+):([a-z0-9_]+)$~D', $id, $m))
                throw new RuntimeException("Invalid gate $id");
            [, $kind, $object, $gate] = $m;
            $key = "$kind/$object";
            if (isset($needed[$key][$gate])) throw new RuntimeException("Duplicate gate $id");
            $needed[$key][$gate] = true;
            $summary[$kind] ??= ['required'=>0, 'historical_claims'=>0, 'missing'=>0];
            $summary[$kind]['required']++;
        }
        if (!$needed) throw new RuntimeException('Missing service and factor criteria');
        $seen = [];
        foreach ($records as $key=>$record) {
            if (!isset($needed[$key]) || isset($seen[$key]) || ($record['object'] ?? null) !== $key ||
                !is_array($record['gates'] ?? null)) throw new RuntimeException("Invalid record $key");
            $seen[$key] = true;
            $kind = explode('/', $key)[0];
            foreach ($record['gates'] as $gate=>$claim) {
                $proof = $claim['evidence'] ?? null;
                if (!isset($needed[$key][$gate]) || ($claim['status'] ?? null) !== 'PASS' ||
                    !is_string($proof) || $proof === '' || !isset($record['evidence'][$proof]))
                    throw new RuntimeException("Invalid historical claim $key/$gate");
                unset($needed[$key][$gate]);
                $summary[$kind]['historical_claims']++;
            }
        }
        ksort($needed);
        $missing = [];
        foreach ($needed as $key=>$gates) {
            $summary[explode('/', $key)[0]]['missing'] += count($gates);
            foreach ($gates as $gate=>$_) $missing[$gate][] = $key;
        }
        ksort($missing);
        return [
            'scope'=>'HISTORICAL_GATE_INVENTORY_NOT_ACCEPTANCE',
            'summary'=>$summary,
            'missing_records'=>array_keys(array_diff_key($needed, $seen)),
            'missing_by_gate'=>$missing
        ];
    }

    public static function snapshot(string $target): array
    {
        if (!preg_match('/^(HEAD|[a-f0-9]{7,40})$/D', $target)) throw new InvalidArgumentException('Invalid revision');
        $sha = trim(AcceptanceBatch::command(['git','rev-parse','--verify',$target.'^{commit}']));
        $read = static fn(string $path): string => AcceptanceBatch::command(['git','cat-file','blob',"$sha:$path"]);
        $overlay = json_decode($read('config/local_acceptance_overlay_20261116.json'), true, 512, JSON_THROW_ON_ERROR);
        $baseline = $read($overlay['baseline']);
        if (hash('sha256', $baseline) !== $overlay['baseline_sha256']) throw new RuntimeException('Matrix digest mismatch');
        $matrix = json_decode($baseline, true, 512, JSON_THROW_ON_ERROR);
        $records = static function () use ($sha): Generator {
            $tree = AcceptanceBatch::command(['git','ls-tree','-rz',$sha,'--',self::PREFIX]);
            foreach (explode("\0", $tree) as $entry) {
                if ($entry === '') continue;
                if (!preg_match('~^100(?:644|755) blob ([a-f0-9]+)\t'.self::PREFIX.'((?:factor|service)/[A-Za-z0-9_]+)\.json$~D', $entry, $m))
                    throw new RuntimeException('Unexpected acceptance record path or mode');
                $blob = AcceptanceBatch::command(['git','cat-file','blob',$m[1]]);
                yield $m[2] => json_decode($blob, true, 512, JSON_THROW_ON_ERROR);
            }
        };
        $result = self::inventory($matrix['criteria'], $records());
        if (($result['summary']['service']['required'] ?? 0) !== 350 ||
            ($result['summary']['factor']['required'] ?? 0) !== 1396)
            throw new RuntimeException('Unexpected matrix size');
        return ['target'=>$sha] + $result;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        if ($argc > 2) throw new InvalidArgumentException('Usage: php scripts/acceptance_gaps.php [SHA]');
        chdir(dirname(__DIR__));
        echo json_encode(AcceptanceGaps::snapshot($argv[1] ?? 'HEAD'), JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
    } catch (Throwable $e) {
        fwrite(STDERR,'FAIL '.$e->getMessage()."\n");
        exit(1);
    }
}
