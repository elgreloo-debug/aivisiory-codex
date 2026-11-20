<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MigrationIntegrity.php';

use AIVisiory\Infrastructure\MigrationIntegrity;

final class SourceGuardPDO extends PDO {
    public function __construct() {}
}

function expectSourceGuard(callable $action, string $expected): void {
    try {
        $action();
    } catch (RuntimeException $e) {
        if ($e->getMessage() === $expected) {
            return;
        }
        throw new RuntimeException('Unexpected guard: '.$e->getMessage(), 0, $e);
    }
    throw new RuntimeException('Expected guard: '.$expected);
}

$dir = sys_get_temp_dir().'/migration-source-'.bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Test directory unavailable');
}
try {
    $a = $dir.'/a';
    $b = $dir.'/b';
    mkdir($a, 0700);
    mkdir($b, 0700);
    file_put_contents($a.'/001.sql', 'SELECT 1;');
    file_put_contents($b.'/001.sql', 'SELECT 2;');
    $db = new SourceGuardPDO();
    expectSourceGuard(
        static fn() => MigrationIntegrity::inspect($db, [$a.'/missing.sql']),
        'MIGRATION_SOURCE_UNREADABLE'
    );
    expectSourceGuard(
        static fn() => MigrationIntegrity::inspect($db, [$a.'/001.sql', $b.'/001.sql']),
        'MIGRATION_DUPLICATE_FILENAME'
    );
    expectSourceGuard(
        static fn() => MigrationIntegrity::inspect($db, [$a]),
        'MIGRATION_SOURCE_UNREADABLE'
    );
    expectSourceGuard(
        static fn() => MigrationIntegrity::inspect($db, [null]),
        'MIGRATION_SOURCE_UNREADABLE'
    );
    expectSourceGuard(
        static fn() => MigrationIntegrity::inspect($db, [42]),
        'MIGRATION_SOURCE_UNREADABLE'
    );
    echo json_encode(['status'=>'PASS', 'assertions'=>5], JSON_THROW_ON_ERROR)."\n";
} finally {
    @unlink($a.'/001.sql');
    @unlink($b.'/001.sql');
    @rmdir($a);
    @rmdir($b);
    @rmdir($dir);
}
