<?php
declare(strict_types=1);
// A single disposable tenant owned by customer_routes.php. No test hook in the web root.
if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_ENV') !== 'test'
    || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES'
    || !preg_match('/^mysql:host=127\.0\.0\.1;port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D', (string)getenv('AIVISIORY_DSN'))) exit(77);
require_once __DIR__.'/../../src/Auth.php';
require_once __DIR__.'/../../src/Db.php';
$db=AIVisiory\Infrastructure\Db::connect();
$stmt=$db->prepare("SELECT u.id,u.email,p.tenant_id FROM projects p
    JOIN tenant_memberships m ON m.tenant_id=p.tenant_id JOIN users u ON u.id=m.user_id
    WHERE p.id=? AND p.hostname='large.example' AND u.email LIKE 'large-owner-%@example.invalid'");
$stmt->execute([(int)($argv[1]??0)]);
$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows)!==1) exit(77);
$user=$rows[0];
$password=bin2hex(random_bytes(16));
$db->prepare('UPDATE users SET password_hash=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')
    ->execute([AIVisiory\Auth\Auth::passwordHash($password),$user['id']]);
$identity=AIVisiory\Auth\Auth::login($db,$user['email'],$password,(int)$user['tenant_id']);
if ((int)$identity['user_id']!==(int)$user['id']) exit(1);
echo json_encode([$user['email'],$password], JSON_THROW_ON_ERROR);
