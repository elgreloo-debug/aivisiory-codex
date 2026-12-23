<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'){http_response_code(404);exit;}
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/__history-fixture'){require __DIR__.'/../../scripts/dev_router.php';return;}
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/SessionGuard.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/View.php';require_once __DIR__.'/../../src/ServiceWorkbench/DatasetComparisonView.php';
use AIVisiory\ServiceWorkbench\{Store,View,Text,Catalog,DatasetComparisonView};
session_start(\AIVisiory\Security\Security::sessionOptions(false));
try{\AIVisiory\Security\SessionGuard::touch();$id=\AIVisiory\Security\Security::requireIdentity($_SESSION);$p=(int)($_GET['project_id']??0);$lang=$_GET['lang']??'en';if(!in_array($lang,['en','ru','uk','ua'],true))throw new RuntimeException('LANG');$db=\AIVisiory\Infrastructure\Db::connect();$page=Store::page($db,$id['tenant_id'],$id['user_id'],$p);}
catch(Throwable $e){http_response_code(403);exit('DENIED');}
$c=['identity_user'=>$id['user_id'],'csrf'=>$_SESSION['csrf'],'mock_enabled'=>false,'project'=>$p,'lang'=>$lang,'service_text'=>Text::get($lang),'text'=>['total'=>'Total'],'service_catalog'=>Catalog::all(),'service_errors'=>Text::errors($lang)];
require_once __DIR__.'/../../src/ServiceWorkbench/FormSchemas.php';
$c['service_form_schemas']=\AIVisiory\ServiceWorkbench\FormSchemas::all();$c['service_form_labels']=Text::formLabels($lang);
if(($_GET['component']??null)==='cap'&&($_GET['bad_limit']??null)==='1')foreach($c['service_form_schemas']['decline_detection']['branches'] as &$branch)unset($branch['properties']['history']['maxItems']);unset($branch);
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html><meta charset="utf-8"><title>Disposable authenticated history fixture</title>
<input id="selected-url-id" value="0"><form id="service-form"><select id="service-select"><option value="decline_detection">Decline</option></select><label id="service-query-field"><input id="service-query"></label><label id="service-html-field"><textarea id="service-html"></textarea></label><div id="service-profile-fields"></div><input id="service-data-file" type="file"><button id="service-csv-template" type="button"></button><details open><summary id="service-data-label">JSON</summary><textarea id="service-data" aria-labelledby="service-data-label"></textarea></details><button id="service-run"></button></form><p id="service-message"></p><div id="service-content"></div><a id="service-permalink"></a><a id="service-pdf"></a><a id="service-csv"></a>
<form id="service-filter"><input name="q"><select name="service"><option value="all">all</option></select><select name="state"><option value="all">all</option></select><select name="sort"><option value="newest">newest</option><option value="oldest">oldest</option></select><button>Filter</button></form>
<ul id="service-report-list"><?=View::rows($page['items'],$p,$lang)?></ul><nav id="service-pages"><button data-page="2" data-append="1">More</button></nav>
<?=DatasetComparisonView::render($lang)?>
<script id="workspace-config" type="application/json"><?=json_encode($c,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
<script src="/aivisiory/assets/js/pending-request.js"></script>
<script src="/aivisiory/assets/js/service-workbench.js"></script><script src="/aivisiory/assets/js/dataset-comparison.js"></script>

<?php if(($_GET['component']??null)==='billing'): ?>
<form id="offline-billing-form"><input id="billing-job-id"><div id="billing-quote-details" hidden><span id="billing-price"></span><input type="checkbox" id="billing-consent"><button id="billing-confirm-button" type="button" disabled>Confirm</button></div><button id="billing-quote-button">Quote</button></form><p id="billing-status" role="status"></p>
<script src="/aivisiory/assets/js/offline-billing.js"></script>
<?php endif; ?>
