<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Finance/DemoQuote.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Finance\DemoQuote;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $selected=$_POST['services']??[];if(!is_array($selected))throw new InvalidArgumentException('INVALID_SERVICES');
 $db=Db::connect();
 $q=$db->prepare('SELECT p.id FROM projects p JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE p.id=:p AND p.tenant_id=:t');
 $q->execute(['u'=>$id['user_id'],'u2'=>$id['user_id'],'p'=>$project,'t'=>$id['tenant_id']]);if(!$q->fetchColumn())throw new RuntimeException('FORBIDDEN');
 $q=$db->prepare('SELECT COUNT(*) FROM project_urls WHERE tenant_id=:t AND project_id=:p');$q->execute(['t'=>$id['tenant_id'],'p'=>$project]);$count=(int)$q->fetchColumn();
 if(!$count)throw new InvalidArgumentException('NO_SAVED_URLS');
 $cat=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');$overrides=DemoQuote::overrides($db,$id['tenant_id'],$selected);
 $quote=DemoQuote::calculate($count,$selected,$cat,$overrides);
 echo json_encode(['project_id'=>$project,'quote'=>$quote,'notice'=>'ДЕМО: это предварительный расчёт по условным затратам; оплатить или запустить анализ нельзя.'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(InvalidArgumentException|DomainException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Demo quote failed: '.get_class($e));http_response_code(503);echo json_encode(['error'=>'QUOTE_UNAVAILABLE']);}
