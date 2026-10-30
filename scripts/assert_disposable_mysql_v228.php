<?php
declare(strict_types=1);
// Read-only, fail-closed prerequisite BEFORE any migration or write.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once __DIR__.'/../src/Db.php';
if (getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') { fwrite(STDERR,"BLOCKED: explicit disposable DB consent required\n"); exit(77); }
$dsn = (string)(getenv('AIVISIORY_DSN') ?: '');
if (!str_starts_with($dsn,'mysql:') || !preg_match('/(?:^|;)dbname=aivisiory_integration_test(?:;|$)/D',substr($dsn,6))) {
 fwrite(STDERR,"BLOCKED: exact aivisiory_integration_test DSN required\n"); exit(77);
}
try {
 $db = \AIVisiory\Infrastructure\Db::connect();
 $name = (string)$db->query('SELECT DATABASE()')->fetchColumn();
 if ($name !== 'aivisiory_integration_test') throw new RuntimeException('WRONG_DATABASE');
 $db->query('SELECT 1')->fetchColumn();
 echo "PASS disposable MySQL database verified (read-only)\n";
} catch (Throwable $e) {
 fwrite(STDERR,"BLOCKED: database unavailable or not approved (".get_class($e).")\n"); exit(77);
}
