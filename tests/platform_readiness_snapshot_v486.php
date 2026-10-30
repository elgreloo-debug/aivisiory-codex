<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ReadinessSnapshot.php';

use AIVisiory\Platform\ReadinessSnapshot;

$root = dirname(__DIR__);
$snapshot = ReadinessSnapshot::load($root);
$auditPath = $root.'/verification/'.$snapshot['version'].'/full_audit_'.$snapshot['version'].'.json';
$latestAudit = json_decode((string)file_get_contents($auditPath), true, 64, JSON_THROW_ON_ERROR);
if (($latestAudit['version'] ?? null) !== $snapshot['version']) throw new RuntimeException('Latest readiness audit version does not match its directory');
if ($snapshot['factor_total'] !== 349 || $snapshot['factor_certified'] !== 0 || $snapshot['factor_blocked'] !== 349) {
    throw new RuntimeException('Factor totals do not match the latest audit matrix');
}
if ($snapshot['service_total'] !== 35 || $snapshot['service_certified'] !== 0 || $snapshot['service_blocked'] !== 35) {
    throw new RuntimeException('Service totals do not match the latest audit matrix');
}
$ids = array_column($snapshot['services'], 'service_id');
if (count(array_unique($ids)) !== 35 || in_array('', $ids, true)) throw new RuntimeException('Service matrix IDs are incomplete or duplicated');
$page = file_get_contents($root.'/public/platform-admin/readiness.php');
if (!is_string($page) || !str_contains($page, 'ReadinessSnapshot::load') || str_contains($page, 'provider_protocols_v478.json')) {
    throw new RuntimeException('Admin readiness page is not wired to the latest validated snapshot');
}
foreach (['owner', 'operator', 'auditor'] as $role) {
    if (!str_contains($page, "'{$role}'")) throw new RuntimeException('Expected platform role missing: '.$role);
}
echo "PASS: readiness uses {$snapshot['version']} matrices (349 factors, 35 services); zero E2E certifications remain explicit\n";
