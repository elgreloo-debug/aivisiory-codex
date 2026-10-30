<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{SessionGuard::touch();$id=Security::requireIdentity($_SESSION);$db=Db::connect();if(!in_array(ProjectRepository::membershipRole($db,$id['tenant_id'],$id['user_id']),['owner','admin'],true))throw new RuntimeException('FORBIDDEN');
$q=$db->prepare('SELECT u.email,e.method,e.event_type,e.created_at FROM login_events e JOIN users u ON u.id=e.user_id WHERE e.tenant_id=:tenant ORDER BY e.id DESC LIMIT 50');$q->execute(['tenant'=>$id['tenant_id']]);
echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>История входов</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><main class="shell">'.\AIVisiory\Navigation\Breadcrumbs::render([['label'=>'Главная','url'=>'/aivisiory/ru/'],['label'=>'Личный кабинет','url'=>'/aivisiory/dashboard'],['label'=>'История входов']]).'<h1>Способы регистрации и входа</h1><a href="/aivisiory/account/admin">Назад</a><table><thead><tr><th>Email</th><th>Способ</th><th>Событие</th><th>Дата</th></tr></thead><tbody>';
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event){echo '<tr>';foreach($event as $value)echo '<td>'.htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</td>';echo '</tr>';}
echo '</tbody></table></main></body></html>';
}catch(Throwable $e){error_log('Login audit: '.get_class($e));http_response_code(403);echo 'Access denied';}
