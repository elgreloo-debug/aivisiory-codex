<?php
declare(strict_types=1);

use AIVisiory\Auth\Auth;
use AIVisiory\Infrastructure\Db;

if (PHP_SAPI !== 'cli') exit(77);
require_once __DIR__.'/disposable_mysql.php';
require_once __DIR__.'/../src/Auth.php';
require_once __DIR__.'/../src/Db.php';

/** Only invoked after the launcher has validated a local OAuth Web configuration. */
function prepareGoogleDemo(): array
{
    if (PHP_OS_FAMILY !== 'Linux' || !chdir(dirname(__DIR__))) {
        throw new RuntimeException('Для автоматической MySQL нужен Linux. Для готовой тестовой базы используйте start.');
    }
    umask(0077);
    $dir = sys_get_temp_dir().'/aiv-google-demo-'.bin2hex(random_bytes(8));
    if (!mkdir($dir, 0700)) throw new RuntimeException('Не удалось создать временный каталог.');
    $mysql = null;
    register_shutdown_function(static function () use (&$mysql): void {
        stopLocal($mysql);
    });
    disposableMysql($dir, $mysql);
    putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
    putenv('AIVISIORY_TOKEN_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
    $db = Db::connect();
    $db->beginTransaction();
    $db->exec("INSERT INTO tenants(name) VALUES('AIVisiory localhost')");
    $tenant = (int)$db->lastInsertId();
    $password = bin2hex(random_bytes(16));
    $email = 'local@example.invalid';
    $db->prepare('INSERT INTO users(email,password_hash,email_verified_at) VALUES(?,?,UTC_TIMESTAMP())')
        ->execute([$email, Auth::passwordHash($password)]);
    $user = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")
        ->execute([$tenant, $user]);
    $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant, 'aivisiory.com']);
    $project = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')
        ->execute([$tenant, $project, $user]);
    $url = 'https://aivisiory.com/';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$tenant, $project, $url, hash('sha256', $url, true)]);
    $db->commit();
    return [$project, $email, $password];
}
