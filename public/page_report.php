<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceText.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\LocalAnalysis\WorkspaceText;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;

Security::headers();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); header('Allow: GET'); exit; }
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
$locale = WorkspaceText::locale($_GET['lang'] ?? $_SESSION['locale'] ?? 'en');
$errors = WorkspaceText::reportErrors($locale);
try {
    SessionGuard::touch();
    $identity = Security::requireIdentity($_SESSION);
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (!preg_match('~/dashboard/pages/([1-9][0-9]*)/?$~D', $path, $matches)) throw new InvalidArgumentException('INVALID_REPORT_ID');
    $reportId = filter_var($matches[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($reportId === false) throw new InvalidArgumentException('INVALID_REPORT_ID');
    $db = Db::connect();
    $q = $db->prepare('SELECT r.project_id FROM local_page_reports r JOIN projects p ON p.tenant_id=r.tenant_id AND p.id=r.project_id AND p.archived_at IS NULL JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id AND pm.user_id=r.user_id AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL WHERE r.id=? AND r.tenant_id=? AND r.user_id=? LIMIT 1');
    $q->execute([$reportId, $identity['tenant_id'], $identity['user_id']]);
    $projectId = $q->fetchColumn();
    if ($projectId === false) { http_response_code(404); exit($errors['not_found']); }
    header('Location: /aivisiory/analysis-workspace?'.http_build_query(['project_id'=>(int)$projectId,'report_id'=>$reportId,'lang'=>$locale]), true, 303);
} catch (InvalidArgumentException $e) {
    http_response_code(422); exit($errors['invalid']);
} catch (Throwable $e) {
    $code = Security::errorCode($e);
    http_response_code($code === 500 ? 503 : $code);
    exit($errors[$code === 401 ? 'unauthenticated' : ($code === 403 ? 'denied' : 'unavailable')]);
}
