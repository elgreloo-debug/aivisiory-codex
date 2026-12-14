<?php
declare(strict_types=1);

require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PriceDrafts.php';
require_once __DIR__.'/../../src/Platform/ProviderProfiles.php';
require_once __DIR__.'/../../src/Platform/ProviderVault.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Platform\PriceDrafts;
use AIVisiory\Platform\ProviderProfiles;

if (getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') {
    exit(77);
}
$db = Db::connect();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'aivisiory_integration_test') {
    exit(77);
}

function verify(bool $passed, string $label): void
{
    if (!$passed) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

function expectDenied(callable $action, string $label): void
{
    try {
        $action();
    } catch (RuntimeException $e) {
        verify($e->getMessage() === 'FORBIDDEN', $label);
        return;
    }
    throw new RuntimeException($label);
}

$service = 'test_owner_'.bin2hex(random_bytes(8));
$provider = 'anthropic';
verify((int) $db->query("SELECT COUNT(*) FROM platform_provider_profiles WHERE provider='anthropic'")->fetchColumn() === 0, 'fresh provider fixture');
$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'owner')")
    ->execute([$service.'@example.invalid', 'test-only', 'test-only']);
$id = (int) $db->lastInsertId();
$role = $db->prepare('UPDATE platform_administrators SET role=?,enabled=? WHERE id=?');
$draft = PriceDrafts::validate($service, '0.30', '1.00', [$service]);
$input = ['model' => 'offline-fixture'];
try {
    PriceDrafts::save($db, $draft, $id, 0);
    ProviderProfiles::save($db, $provider, $input, $id);
    foreach ([['operator', 1], ['auditor', 1], ['owner', 0]] as [$name, $enabled]) {
        $role->execute([$name, $enabled, $id]);
        expectDenied(fn() => PriceDrafts::save($db, $draft, $id, 1), "$name/$enabled price denied");
        expectDenied(fn() => ProviderProfiles::save($db, $provider, $input, $id), "$name/$enabled provider update denied");
        expectDenied(fn() => ProviderProfiles::remove($db, $provider, $id), "$name/$enabled provider removal denied");
    }
    $role->execute(['owner', 1, $id]);
    verify(ProviderProfiles::load($db, $provider) === $input, 'profile preserved after denied writes');
    ProviderProfiles::remove($db, $provider, $id);
    $q = $db->prepare('SELECT new_revision FROM platform_price_draft_audit WHERE actor_id=? ORDER BY id');
    $q->execute([$id]);
    verify(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)) === [1], 'only owner price write audited');
    $q = $db->prepare('SELECT action FROM platform_provider_profile_audit WHERE admin_id=? ORDER BY id');
    $q->execute([$id]);
    verify($q->fetchAll(PDO::FETCH_COLUMN) === ['SET', 'REMOVE'], 'only owner provider changes audited');
} finally {
    $db->prepare('DELETE FROM platform_provider_profiles WHERE updated_by=?')->execute([$id]);
    $db->prepare('DELETE FROM platform_provider_profile_audit WHERE admin_id=?')->execute([$id]);
    $db->prepare('DELETE FROM platform_price_draft_audit WHERE actor_id=?')->execute([$id]);
    $db->prepare('DELETE FROM platform_service_price_drafts WHERE updated_by=?')->execute([$id]);
    $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);
}
