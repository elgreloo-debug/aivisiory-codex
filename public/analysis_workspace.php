<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/CabinetAssets.php';
require_once __DIR__.'/../src/Google/ProjectReports.php';
require_once __DIR__.'/../src/Dashboard/HistoryReturn.php';
use AIVisiory\Dashboard\HistoryReturn;
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonView.php';
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/LocalAnalysis/LocalReportStore.php';require_once __DIR__.'/../src/LocalAnalysis/WorkspaceView.php';
require_once __DIR__.'/../src/NetworkAnalysis/NetworkReportStore.php';require_once __DIR__.'/../src/NetworkAnalysis/NetworkText.php';
require_once __DIR__.'/../src/PageSet/PageSetStore.php';require_once __DIR__.'/../src/PageSet/PageSetView.php';
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../src/ServiceWorkbench/MonitoringView.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
require_once __DIR__.'/../src/Finance/MockWorkflow.php';
use AIVisiory\ServiceWorkbench\{Store as ServiceStore,View as ServiceView,Text as ServiceText,Catalog as ServiceCatalog};
use AIVisiory\PageSet\{PageSetStore,PageSetView,PageSetText};
use AIVisiory\NetworkAnalysis\NetworkReportStore as NetworkStore;use AIVisiory\NetworkAnalysis\NetworkText as NetworkText;
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\LocalAnalysis\LocalReportStore as Store;use AIVisiory\LocalAnalysis\WorkspaceText as Text;use AIVisiory\LocalAnalysis\WorkspaceView as View;
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceFilters.php';
use AIVisiory\LocalAnalysis\WorkspaceFilters;
require_once __DIR__.'/../src/Account/WorkspaceReturn.php';
require_once __DIR__.'/../src/Account/SessionTabs.php';
use AIVisiory\Account\WorkspaceReturn;
require_once __DIR__.'/../src/ServiceWorkbench/ReportDetailGrid.php';
use AIVisiory\ServiceWorkbench\ReportDetailGrid;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
$keywordsRequest=isset($_GET['page_keywords']);
if($keywordsRequest&&($_GET['page_keywords']!=='1'||!isset($_GET['project_id'],$_GET['url_id'])
 ||array_diff(array_keys($_GET),['page_keywords','project_id','lang','url_id','pk_snapshot','pk_q','pk_sort','pk_dir','pk_page'])||isset($_SERVER['HTTP_X_WORKSPACE_RETURN']))){
 http_response_code(400);exit;
}
$psiPost=($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_GET['psi']??null)==='1'
 &&isset($_GET['project_id'])&&!array_diff(array_keys($_GET),['psi','project_id','lang'])&&!isset($_SERVER['HTTP_X_WORKSPACE_RETURN']);
$historyPost=($_SERVER['REQUEST_METHOD']??'')==='POST'&&(in_array($_GET['research']??null,['50','73'],true)||isset($_GET['study']))&&isset($_GET['project_id'])&&!isset($_SERVER['HTTP_X_WORKSPACE_RETURN']);
$exportPost=($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_GET['export_preview']??null)==='1'
 &&isset($_GET['project_id'])&&!array_diff(array_keys($_GET),['export_preview','project_id','lang'])&&!isset($_SERVER['HTTP_X_WORKSPACE_RETURN']);
if($exportPost||($keywordsRequest&&$_FILES)){
 require_once __DIR__.'/../src/Http/TemporaryStorageGate.php';
 \AIVisiory\Http\TemporaryStorageGate::check($_GET['lang']??'en');
}
if(!($keywordsRequest&&$_SERVER['REQUEST_METHOD']==='POST')&&!$psiPost&&!$historyPost&&!$exportPost&&($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
if(isset($_SERVER['HTTP_X_WORKSPACE_RETURN'])){
 // A visibility check must not extend an idle session or return any report data.
 $status=403;
 try{
  $token=WorkspaceReturn::token($_SESSION,$_SERVER['HTTP_X_WORKSPACE_RETURN']);
  if($token!==''){
   $scope=$_SESSION['workspace_returns'][$token];
   $db=SessionGuard::touchAndConnect();
   if($scope[0]===$_SESSION['user_id'] && $scope[1]===$_SESSION['tenant_id']
       && ProjectRepository::activeProject($db,$scope[1],$scope[0],$scope[2]))$status=204;
  }
 }catch(Throwable $error){$status=Security::errorCode($error)===401?401:503;}
 session_abort();
 http_response_code($status);
 exit;
}
try {
 SessionGuard::touch();$id=Security::requireIdentity($_SESSION);$db=Db::connect();$lang=Text::locale($_GET['lang']??$_SESSION['locale']??'en');$t=Text::get($lang);$actions=Text::actions($lang);$metricLabels=Text::metrics($lang);
 if(isset($_GET['geo_fragment'])||isset($_GET['alerts_fragment'])){
  $geo=isset($_GET['geo_fragment']);
  $fields=$geo?['research','version','before','view','market','device','term','rival','depth','geo_view','geo_run']:['study','version','before','from_tool'];
  $prefix=$geo?'geo_':'alerts_';
  foreach(['fragment','q','page','sort','dir','max','blocks'] as $field)$fields[]=$prefix.$field;
  if($_SERVER['REQUEST_METHOD']!=='GET'||$_GET[$prefix.'fragment']!=='1'||!isset($_GET['project_id'])
    ||array_diff(array_keys($_GET),['lang','project_id',...$fields])
    ||($geo?($_GET['research']??'')!=='73':!in_array($_GET['study']??'',['11','13','14'],true)))
    throw new InvalidArgumentException('INVALID_REQUEST');
 }
 $integer=static function(string $key,int $default=1):int {$v=filter_var($_GET[$key]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000000]]);if(!$v)throw new InvalidArgumentException('INVALID_REQUEST');return $v;};
 $projectPage=ProjectRepository::activePage($db,$id['tenant_id'],$id['user_id'],$integer('project_page'));
 $project=isset($_GET['project_id'])?$integer('project_id'):(int)($projectPage['items'][0]['id']??0);$active=$project>0?ProjectRepository::activeProject($db,$id['tenant_id'],$id['user_id'],$project):null;
 if($project&&!$active)throw new RuntimeException('FORBIDDEN');
 if(isset($_GET['detail_fragment'])||isset($_GET['detail_only'])||isset($_GET['overlap_fragment'])||isset($_GET['hosts_fragment'])){
  $prefix=isset($_GET['hosts_fragment'])?'hosts_':(isset($_GET['overlap_fragment'])?'overlap_':'detail_');
  $route=$prefix==='detail_'&&isset($_GET['detail_only'])?'detail_only':$prefix.'fragment';
  if($_SERVER['REQUEST_METHOD']!=='GET'||!$active||!isset($_GET['project_id'],$_GET['service_report_id'])
   ||$_GET[$route]!=='1'||array_diff(array_keys($_GET),['lang','project_id','service_report_id',$route,
      'detail_set','detail_mode',$prefix.'sort',$prefix.'dir',$prefix.'q',$prefix.'page',$prefix.'blocks'])||($_GET[$prefix.'blocks']??'1')!=='1')
    throw new InvalidArgumentException('INVALID_REQUEST');
  session_write_close();
  echo ReportDetailGrid::render($db,$id['tenant_id'],$id['user_id'],$project,$integer('service_report_id'),$lang,$_GET);
  exit;
 }
 if(isset($_GET['factor_index'])){
  if($_SERVER['REQUEST_METHOD']!=='GET'||$_GET['factor_index']!=='1'||!isset($_GET['project_id'])||!$project)
   throw new InvalidArgumentException('INVALID_SELECTION');
  session_write_close();
  require_once __DIR__.'/../src/Seo/FactorCatalogPage.php';
  $directory=\AIVisiory\Seo\FactorCatalogPage::directory($db,$id['tenant_id'],$project,
   isset($_GET['url_id'])?$integer('url_id'):0,$_GET,$lang);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($directory,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  exit;
 }
 if($keywordsRequest){
  require_once __DIR__.'/../src/Seo/PageKeywordPanel.php';
  \AIVisiory\Seo\PageKeywordPanel::respond($db,$id['tenant_id'],$id['user_id'],$project,$integer('url_id'),$active['hostname'],$lang);
 }
 if($exportPost){
  Security::requireCsrf($_POST['csrf']??null);
  session_write_close();
  require_once __DIR__.'/../src/Google/ExportReport.php';
  require_once __DIR__.'/../src/LocalAnalysis/SynchronousAnalysisGate.php';
  $admission=\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::acquire($db,$id['tenant_id'],$id['user_id'],$project);
  try{
   \AIVisiory\Google\ExportReport::upload($active['hostname'],$lang,$db,$id['tenant_id'],$id['user_id'],$project);
  }finally{
   \AIVisiory\LocalAnalysis\SynchronousAnalysisGate::release($db,$admission);
  }
  exit;
 }
 require_once __DIR__.'/../src/Google/PageSpeedPanel.php';
 if($project)$psiClient=new \AIVisiory\Google\ClientPageSpeed($db,$id['tenant_id'],$id['user_id'],$project);
 if($psiPost)\AIVisiory\Google\PageSpeedPanel::post($psiClient,$project,$lang);
 if(isset($_GET['client_directory'])){
  if(!$active||!isset($_GET['project_id'])||$_GET['client_directory']!=='1'||$_SERVER['REQUEST_METHOD']!=='GET')throw new InvalidArgumentException('INVALID_REQUEST');
  require_once __DIR__.'/../src/Research/Menu.php';
  header('Content-Type: application/json; charset=UTF-8');
  echo json_encode(\AIVisiory\Research\Menu::directory($lang),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  exit;
 }
 if(isset($_GET['study'])){
  if(!$active||!isset($_GET['project_id'])||isset($_GET['research']))throw new InvalidArgumentException('INVALID_REQUEST');
  require_once __DIR__.'/../src/Research/History.php';
  $store=new \AIVisiory\Research\History($db,$id['tenant_id'],$id['user_id'],$project,$active['hostname']);
  require __DIR__.'/../src/Research/StudyView.php';
  exit;
 }
 if(isset($_GET['research'])){
  if(!$active||!isset($_GET['project_id']))throw new InvalidArgumentException('INVALID_REQUEST');
  require_once __DIR__.'/../src/Research/Page.php';
  $history=null;
  if(in_array($_GET['research'],['50','73'],true)){
   require_once __DIR__.'/../src/Research/History.php';
   $kind=$_GET['research']==='50'?1:2;
   $store=new \AIVisiory\Research\History($db,$id['tenant_id'],$id['user_id'],$project,$active['hostname']);
   $historyFragment=isset($_GET['geo_fragment'])||isset($_GET['saved_fragment'])||isset($_GET['versions_fragment']);
   if($historyFragment&&($_SERVER['REQUEST_METHOD']!=='GET'||isset($_GET['site_fragment'])))throw new InvalidArgumentException('INVALID_REQUEST');
   $invalid=false;
   if($historyPost){
    Security::requireCsrf($_POST['csrf']??null);
    $location='/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'research'=>$_GET['research']]);
    if(($_GET['view']??'')==='history')$location.='&view=history';
    foreach(['market'=>1,'device'=>1,'term'=>8,'rival'=>1,'depth'=>100] as $filter=>$max){
     $value=$_GET[$filter]??null;
     if(is_string($value)&&preg_match('/^(0|[1-9][0-9]{0,2})$/D',$value)&&(int)$value<=$max
         &&($filter!=='depth'||in_array($value,['10','20','100'],true)))$location.='&'.$filter.'='.$value;
    }
    try{
     if($kind===2&&isset($_POST['interval'])){
      if(!in_array($_POST['interval'],['0','7','14','28'],true))throw new InvalidArgumentException();
      $store->schedule((int)$_POST['interval']);
     }else{
      $upload=$_FILES['snapshot']??null;
      if($upload!==null){
       if($upload['error']!==UPLOAD_ERR_OK||$upload['size']>1048576||!is_uploaded_file($upload['tmp_name']))throw new InvalidArgumentException();
       $body=file_get_contents($upload['tmp_name']);
      }else $body=$_POST['selection']??null;
      $label=$_POST['label']??'';
      if($upload===null){
       if($kind!==1)throw new InvalidArgumentException();
       $label='DEMO · '.$label;
      }
      $version=$store->save($kind,$label,$body,$_POST['nonce']??'');
      $location.='&version='.$version;
     }
     header('Location: '.$location.'#private-history',true,303);exit;
    }catch(InvalidArgumentException|JsonException|TypeError){$invalid=true;http_response_code(422);}
   }
   if($historyFragment)session_write_close();
   $history=$store->livePage($kind,isset($_GET['version'])?$integer('version'):0,isset($_GET['before'])?$integer('before'):0,$_GET,$lang);
   if($historyFragment){echo $history['fragment'];exit;}
   $history['csrf']=Security::csrfToken();
   $history['invalid']=$invalid;
  }
  \AIVisiory\Research\Page::render($project,$active['hostname'],$lang,$_GET,$history);
  exit;
 }
 if($active&&!in_array((int)$active['id'],array_map(static fn(array $p):int=>(int)$p['id'],$projectPage['items']),true))$projectPage['items'][]=$active;
 $string=static function(string $key,string $default=''):string {$v=$_GET[$key]??$default;if(!is_string($v))throw new InvalidArgumentException('INVALID_REQUEST');return $v;};
 $empty=['items'=>[],'total'=>0,'page'=>1,'pages'=>1];
 $listFilters=[];
 foreach(['url','report','network'] as $kind)$listFilters[$kind]=WorkspaceFilters::read($kind,$_GET);
 $urls=$project?Store::page($db,$id['tenant_id'],$id['user_id'],$project,'urls',$integer('url_page'),...$listFilters['url']):$empty;
 $reports=$project?Store::page($db,$id['tenant_id'],$id['user_id'],$project,'reports',$integer('report_page'),...$listFilters['report']):$empty;
 $saved=isset($_GET['report_id'])&&$project?Store::get($db,$id['tenant_id'],$id['user_id'],$project,$integer('report_id')):null;
 if(count(array_intersect(['network_report_id','report_id','set_report_id','service_report_id'],array_keys($_GET)))>1)throw new InvalidArgumentException('AMBIGUOUS_REPORT');
 $networkReports=$project?NetworkStore::page($db,$id['tenant_id'],$id['user_id'],$project,$integer('network_page'),...$listFilters['network']):$empty;$nt=NetworkText::get($lang);
 if(isset($_GET['network_report_id'])&&$project)$saved=NetworkStore::get($db,$id['tenant_id'],$id['user_id'],$project,$integer('network_report_id'));
 $savedLink=static fn(string $locale):string=>isset($_GET['network_report_id'])?NetworkText::link($project,$locale,(int)($saved['id']??0)):View::link($project,$locale,(int)($saved['id']??0));
 $setSaved=isset($_GET['set_report_id'])&&$project?PageSetStore::get($db,$id['tenant_id'],$id['user_id'],$project,$integer('set_report_id')):null;
 $setReports=$project?PageSetStore::page($db,$id['tenant_id'],$id['user_id'],$project,$integer('set_page'),$string('set_search'),$string('set_state','all'),$string('set_sort','newest')):$empty;$st=PageSetText::get($lang);
 if(isset($_GET['set_report_id']))$savedLink=static fn(string $locale):string=>PageSetText::link($project,$locale,(int)($setSaved['id']??0));
 require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
 $serviceSaved=isset($_GET['service_report_id'])&&$project?\AIVisiory\ServiceWorkbench\ServiceJourney::read($db,$id['tenant_id'],$id['user_id'],$project,$integer('service_report_id'),$lang,'html'):null;if($serviceSaved&&(int)($serviceSaved['url_id']??0)>0)$selected=['id'=>(int)$serviceSaved['url_id'],'url'=>(string)($serviceSaved['page_url']??($serviceSaved['result']['url']??''))];
 $detailGrid=ReportDetailGrid::eligible($serviceSaved)?
  ReportDetailGrid::render($db,$id['tenant_id'],$id['user_id'],$project,(int)$serviceSaved['id'],$lang,$_GET):null;
 $historyFilters=['service'=>$string('service_filter','all'),'state'=>$string('service_state','all'),
  'sort'=>$string('service_sort','newest'),'q'=>$string('service_search')];
 $serviceReports=$project?ServiceStore::page($db,$id['tenant_id'],$id['user_id'],$project,$integer('service_page'),
  $historyFilters['service'],$historyFilters['state'],$historyFilters['sort'],$historyFilters['q'],null,$lang):$empty;
 $wt=ServiceText::get($lang);$catalog=ServiceCatalog::all();$historyText=ServiceText::history($lang);
 if(isset($_GET['service_report_id']))$savedLink=static fn(string $locale):string=>ServiceText::link($project,$locale,(int)($serviceSaved['id']??0));
 require_once __DIR__.'/../src/ServiceWorkbench/ServicePageCopy.php';
 $focus=$serviceSaved['service_id']??($_GET['focus_service']??'page_seo');
 if(!is_string($focus)||!isset($catalog[$focus]))throw new InvalidArgumentException('INVALID_SERVICE');
 if(isset($_GET['url_id'])&&$project&&!$serviceSaved&&!$saved&&!$setSaved){
  $lookup=$db->prepare('SELECT id,url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');
  $lookup->execute([$integer('url_id'),$id['tenant_id'],$project]);$selected=$lookup->fetch(PDO::FETCH_ASSOC);
  if(!$selected)throw new InvalidArgumentException('INVALID_PAGE_SCOPE');
 }
 $selected=$saved?['id'=>$saved['url_id'],'url'=>$saved['url']]:($selected??($urls['items'][0]??['id'=>0,'url'=>'']));$csrf=Security::csrfToken();
 if((isset($_GET['focus_service'])||isset($_GET['url_id']))&&!$serviceSaved&&!$saved&&!$setSaved)$savedLink=static fn(string $locale):string=>\AIVisiory\ServiceWorkbench\ServicePageCopy::serviceUrl($project,$locale,$focus,(int)$selected['id']);
 $diagRules=[];foreach(\AIVisiory\Audit\RuleBook::codes() as $code)$diagRules[$code]=\AIVisiory\Audit\RuleBook::rule($code,$lang);
 $csvTemplateText=match($lang){'ru'=>'Скачать пустой CSV-шаблон','uk','ua'=>'Завантажити порожній CSV-шаблон',default=>'Download blank CSV template'};
 $config=['identity_user'=>$id['user_id'],'mock_enabled'=>\AIVisiory\Finance\MockWorkflow::enabled($db),'diagnostic_rules'=>$diagRules,'diagnostic_text'=>\AIVisiory\Audit\RuleBook::text($lang),'diagnostic_labels'=>\AIVisiory\Audit\RuleBook::labels($lang),'project'=>$project,'lang'=>$lang,'csrf'=>$csrf,'text'=>$t,'report_errors'=>Text::reportErrors($lang),'actions'=>$actions,'metrics'=>$metricLabels,'recommendation_text'=>Text::recommendationDetails($lang),'urls'=>array_diff_key($urls,['items'=>true]),'reports'=>array_diff_key($reports,['items'=>true]),'network_reports'=>array_diff_key($networkReports,['items'=>true]),'network_text'=>$nt,'metric_text'=>\AIVisiory\ServiceWorkbench\MetricText::labels($lang),'monitor_text'=>\AIVisiory\ServiceWorkbench\MonitoringView::text($lang),'factor_presentation'=>\AIVisiory\Seo\FactorPresentation::dictionary($lang),'service_text'=>$wt,'service_import_checks'=>\AIVisiory\ServiceWorkbench\ImportedNextChecks::dictionary($lang),'service_daily_decrease'=>\AIVisiory\ServiceWorkbench\DailyDecrease::labels($lang),'service_sustained_decline'=>\AIVisiory\ServiceWorkbench\SustainedDecline::labels($lang),'service_decline_labels'=>\AIVisiory\ServiceWorkbench\DeclineObservations::labels($lang),'service_errors'=>ServiceText::errors($lang),'service_form_labels'=>ServiceText::formLabels($lang),'service_rec_labels'=>ServiceText::recommendationLabels($lang),'service_form_schemas'=>\AIVisiory\ServiceWorkbench\FormSchemas::all(),'service_catalog'=>$catalog,'service_template_text'=>$csvTemplateText,'set_text'=>$st,'set_graph_text'=>\AIVisiory\PageSet\PageSetText::graphLabels($lang),'set_reports'=>array_diff_key($setReports,['items'=>true]),'initialPlan'=>$saved&&!isset($saved['result']['diagnostics'])?implode("\n",array_map(static fn(array $r):string=>$r['priority'].' — '.($actions[$r['action_code']]??$r['action_code']),$saved['result']['recommendations'])):''];
 require_once __DIR__.'/../src/Research/Menu.php';
 require_once __DIR__.'/../src/Seo/IssueLinks.php';
 $config['issue_links']=\AIVisiory\Seo\IssueLinks::routes();
 $config['live_report_details']=true;
 $config['journey_report']=$serviceSaved['id']??null;
 $config['service_journey']=$serviceSaved['journey']??null;
 $config['service_page_copy']=\AIVisiory\ServiceWorkbench\ServicePageCopy::all($lang);
 $config['service_page_labels']=\AIVisiory\ServiceWorkbench\ServicePageCopy::labels($lang);
 $config['service_code_labels']=\AIVisiory\ServiceWorkbench\ServicePageCopy::codeLabels($lang);
 require_once __DIR__.'/../src/ServiceWorkbench/BillingPolicy.php';
 // No provider credentials, internal costs or unverified prices in the browser.
 if($config['mock_enabled']){
  require_once __DIR__.'/../src/Finance/ConfirmedJobReservation.php';
  $config['demo_batch_services']=\AIVisiory\Finance\ConfirmedJobReservation::batchServices();
 }
 $config['batch_prices']=[];
 foreach(array_keys($catalog) as $sid){
  $preview=\AIVisiory\ServiceWorkbench\BillingPolicy::describe($sid);
  if($preview['state']==='QUOTE_REQUIRED')$config['batch_prices'][$sid]=$preview['quote']['client_price_cents'];
 }
 $config['service_help']=array_combine(array_keys($catalog),array_map(fn($key)=>\AIVisiory\Research\Help::about($lang,$key),array_keys($catalog)));
 $config['help_labels']=\AIVisiory\Research\Help::labels($lang);
 $config['decline_context_labels']=\AIVisiory\ServiceWorkbench\DeclineContentContext::labels($lang);
 foreach(['USER_SUPPLIED_DATA','USER_SUPPLIED_HTML','USER_IMPORTED','USER_IMPORTED_DATA','USER_IMPORTED_AI_OBSERVATIONS','PROJECT_STORED_REPORTS','DEMO'] as $sourceCode){
  $config['service_sources'][$sourceCode]=ServiceText::source($sourceCode,$lang);
 }
 if($saved&&isset($saved['result']['diagnostics']))$config['initialPlan']=\AIVisiory\Audit\DiagnosticView::plan($saved['result']['diagnostics']+['recommendations'=>$saved['result']['recommendations']],$lang);
}catch(InvalidArgumentException $e){http_response_code(422);$errorLocale=Text::locale($_GET['lang']??$_SESSION['locale']??'en');exit(Text::reportErrors($errorLocale)['invalid']);}
catch(Throwable $e){
 $code=$e->getMessage()==='LOCAL_REPORT_NOT_FOUND'?404:Security::errorCode($e);
 http_response_code($code===500?503:$code);
 if($code===401){
  $locale=Text::locale(is_string($_GET['lang']??null)?$_GET['lang']:'en');
  $projectId=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $token='';
  if($projectId&&isset($_SESSION['user_id'],$_SESSION['tenant_id'])){
   $token=array_search([$_SESSION['user_id'],$_SESSION['tenant_id'],$projectId],$_SESSION['workspace_returns']??[],true)?:'';
  }
  $login='/aivisiory/login?'.http_build_query(['lang'=>$locale]+($token!==''?['resume'=>$token]:[]));
  $title=ServiceText::errors($locale)['unauthenticated'];
  $label=match($locale){'ru'=>'Войти снова','ua','uk'=>'Увійти знову',default=>'Sign in again'};
  echo '<!doctype html><html lang="'.View::e($locale).'"><head><meta charset="utf-8">'
   .'<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
   .'<title>'.View::e($label).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/account.css"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head>'
   .'<body><main class="card"><h1>AIVisiory</h1><p>'.View::e($title).'</p>'
   .'<a id="workspace-sign-in" class="button" href="'.View::e($login).'">'.View::e($label).'</a></main></body></html>';
  exit;
 }
 $errorLocale=Text::locale($_GET['lang']??$_SESSION['locale']??'en');$errorText=Text::reportErrors($errorLocale);
 exit($errorText[$code===403?'denied':($code===404?'not_found':'unavailable')]);
}
$resume=WorkspaceReturn::issue($_SESSION,$project);
$filters=$serviceSaved?HistoryReturn::filters($_GET):[];
$dashboard='/aivisiory/dashboard?'.http_build_query(['lang'=>$lang]+($project?['project_id'=>$project]:[])+$filters).($serviceSaved?'#service-history':'');
$context=$serviceSaved?(($filters?'&'.http_build_query($filters):'').'#service-content'):'';
$e=static fn(mixed $v):string=>View::e($v);
$listContext=['project_id'=>$project,'lang'=>$lang]+$_GET;
if(!$saved&&!$serviceSaved&&!$setSaved&&!empty($selected['id']))$listContext['url_id']=(int)$selected['id'];
$listForm=static fn(string $kind)=>WorkspaceFilters::render($kind,$listFilters[$kind],$lang,$t,$listContext);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><?=\AIVisiory\Ui\CabinetAssets::preload($lang)?><title><?=$e($t['title'])?> | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/analysis-workspace.css"><link rel="stylesheet" href="/aivisiory/assets/css/monitoring.css?v=<?=substr(hash_file('sha256',__DIR__.'/assets/css/monitoring.css'),0,12)?>"><link rel="stylesheet" href="/aivisiory/assets/css/project-audit.css"><link rel="stylesheet" href="/aivisiory/assets/css/client-launch.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><link rel="stylesheet" href="/aivisiory/assets/css/page-keywords.css?v=<?=substr(hash_file('sha256',__DIR__.'/assets/css/page-keywords.css'),0,12)?>"><link rel="stylesheet" href="/aivisiory/assets/css/cabinet.css"><script src="/aivisiory/assets/js/cabinet.js" defer></script><?=\AIVisiory\Account\SessionTabs::script($resume)?><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><link rel="stylesheet" href="/aivisiory/assets/css/workspace-filters.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body class="analysis-client"><?php require_once __DIR__.'/../src/Navigation/ClientRail.php';
echo \AIVisiory\Navigation\ClientRail::html('audit',$lang,$project,$active['hostname']??'');?><main>
<a id="workspace-sign-in" hidden href="/aivisiory/login?lang=<?=$e($lang)?>&amp;resume=<?=$e($resume)?>"><?=$e(WorkspaceReturn::label($lang))?></a>
<header><a class="brand" href="/aivisiory/dashboard">AIVisiory<span>.com</span></a><nav><a href="<?=$e($dashboard)?>"><?=$e($t['dashboard'])?></a><?php foreach(['en'=>'EN','ru'=>'RU','uk'=>'UA'] as $l=>$name):?><a href="<?=$e($project?$savedLink($l).$context:'/aivisiory/analysis-workspace?lang='.$l)?>"><?=$e($name)?></a><?php endforeach;?></nav><section class="panel project-tools"><form method="get" action="/aivisiory/analysis-workspace"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label for="project-selector"><?=$e($t['project'])?></label><div class="line"><select id="project-selector" name="project_id" required><?php foreach($projectPage['items'] as $p):?><option value="<?=(int)$p['id']?>"<?=(int)$p['id']===$project?' selected':''?>><?=$e($p['hostname'])?></option><?php endforeach;?></select><button type="submit"<?=$projectPage['items']?'':' disabled'?>><?=$e($t['choose'])?></button></div></form>
<?php if($projectPage['pages']>1):?><nav class="pagination"><?php foreach([[$projectPage['page']-1,'previous'],[$projectPage['page']+1,'next']] as [$p,$key]):if($p<1||$p>$projectPage['pages'])continue;?><a href="<?=$e('/aivisiory/analysis-workspace?'.http_build_query(['lang'=>$lang,'project_page'=>$p]))?>"><?=$e($t[$key])?> (<?=$p?>)</a><?php endforeach;?></nav><?php endif;?>
<details<?=$project?'':' open'?>><summary><?=$e($t['create'])?></summary><form method="post" action="/aivisiory/project-create"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="return_to" value="analysis-workspace"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t['domain'])?><input name="hostname" required maxlength="253" placeholder="example.com"></label><button><?=$e($t['create'])?></button><?=\AIVisiory\Google\ProjectReports::createButton($lang)?></form></details></section>
</header>
<h1><?=$e($t['title'])?></h1>
<p class="page-purpose"><?=$saved||$serviceSaved||$setSaved?(match($lang){'ru'=>'Здесь собраны результаты проверки и рекомендации. Начните с критических ошибок, затем переходите к задачам высокого приоритета.','uk'=>'Тут зібрано результати перевірки та рекомендації. Почніть із критичних помилок, потім перейдіть до завдань високого пріоритету.',default=>'Review the findings and recommendations. Start with critical issues, then tackle high-priority tasks.'}):(match($lang){'ru'=>'Проверьте страницу и узнайте, какие ошибки мешают поисковым системам понять её содержание. В рекомендациях вы найдёте порядок исправлений.','uk'=>'Перевірте сторінку й дізнайтеся, що заважає пошуковим системам зрозуміти її зміст. Рекомендації підкажуть порядок виправлень.',default=>'Check a page for issues that make it harder for search engines to understand. Use the recommendations to prioritize fixes.'})?></p>
<?php if($project):?><details class="workspace-help"><summary><?=match($lang){'ru'=>'Как начать анализ','uk'=>'Як почати аналіз',default=>'How to start an analysis'}?></summary><?php endif?>
<p class="lead"><?=$e($t['intro'])?></p><?php if($project):?></details><?php endif?>
<?php if(!$saved&&!$serviceSaved&&!$setSaved):
 $publicText=match($lang){
  'ru'=>['Проверить страницу конкурента','Укажите публичный HTTPS-адрес без параметров. Для нового домена создадим отдельный проект. Выберите «Проверить URL и запустить 12 анализов». Доступ к Google не нужен. Продажи, трафик и закрытые данные конкурента останутся неизвестны.','Адрес страницы','Открыть для проверки'],
  'uk'=>['Перевірити сторінку конкурента','Вкажіть публічну HTTPS-адресу без параметрів. Для нового домену створимо окремий проєкт. Виберіть перевірку URL із запуском 12 аналізів. Доступ до Google не потрібен. Продажі, трафік і закриті дані конкурента залишаться невідомими.','Адреса сторінки','Відкрити для перевірки'],
  default=>['Check a competitor page','Enter a public HTTPS URL without query parameters. A new domain gets its own project. Choose the URL check with 12 analyses. No Google access is needed. Sales, traffic and private competitor data remain unknown.','Page URL','Open for analysis']
 };
?>
<details class="panel" id="public-page"<?=in_array($focus,['competitor_analysis','content_gaps'],true)?' open':''?>>
<summary><?=$e($publicText[0])?></summary>
<p><?=$e($publicText[1])?></p>
<form method="post" action="/aivisiory/project-create" class="line">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>">
<label><?=$e($publicText[2])?><input name="public_url" type="url" required maxlength="2048" autocomplete="off" placeholder="https://example.com/catalog/"></label>
<button type="submit"><?=$e($publicText[3])?></button>
</form></details>
<?php endif?>
<p id="workflow-message" role="status" aria-live="polite"><?=$project?'':$e($t['no_projects'])?></p>
<?php if($project):?>
<?php require_once __DIR__.'/../src/Research/ProjectAudit.php';
$jump=static fn(string $ru,string $uk,string $en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
$destinations=[
 'project-audit'=>$jump('Аудит','Аудит','Audit'),
 'seo-menu'=>$jump('Сервисы по приоритету','Сервіси за пріоритетом','Services by priority'),
 'page-factor-index'=>$jump('Все факторы страницы','Усі фактори сторінки','All page factors'),
 'page-intake'=>$jump('Добавить страницы','Додати сторінки','Add pages'),
 'page-keywords'=>$jump('Ключевые слова','Ключові слова','Keywords'),
 'project-pages'=>$jump('Мои страницы','Мої сторінки','My pages'),
 'saved-report'=>$jump('Отчёт страницы','Звіт сторінки','Page report'),
 'project-reports'=>$jump('История','Історія','History'),
 'service-workbench'=>$jump('Анализ данных','Аналіз даних','Analyze data'),
 'pagespeed-connect'=>'Google PageSpeed Insights',
 'monitor-panel'=>$jump('Мониторинг','Моніторинг','Monitoring')
];
$googleEnabled=(bool)\AIVisiory\Google\ProjectReports::client();
$destinations['google-sources']='GSC · GA4';
?>
<?php if(!$saved&&!$serviceSaved&&!$setSaved):?>
<nav class="line" aria-label="<?=$jump('Порядок работы','Порядок роботи','Workflow')?>">
<?php if(!$selected['id']&&$googleEnabled):?>
<a href="/aivisiory/analysis-workspace?google=1&amp;project_id=<?=$project?>&amp;lang=<?=$e($lang)?>"><?=$jump('Выбрать сайт в Google (по желанию)','Вибрати сайт у Google (за бажанням)','Choose your site in Google (optional)')?></a>
<?php endif?>
<a class="button" href="<?=$selected['id']?'#check-page':'#page-intake'?>"><?=$selected['id']?$jump('Проверить страницу','Перевірити сторінку','Check a page'):$jump('Добавить первую страницу','Додати першу сторінку','Add the first page')?></a>
<a href="#page-keywords"><?=$jump('Ключевые слова','Ключові слова','Keywords')?></a>
<a href="/aivisiory/seo-action-workspace?plan=1&amp;project_id=<?=$project?>&amp;lang=<?=$e($lang)?>"><?=$jump('Задачи и подтверждённые исправления','Завдання й підтверджені виправлення','Tasks and verified fixes')?> →</a>
</nav>
<?php endif?>
<details id="project-jump">
<summary><?=$jump('Разделы проекта','Розділи проєкту','Project sections')?> · <?=$e($active['hostname'])?></summary>
<nav aria-label="<?=$jump('Разделы проекта','Розділи проєкту','Project sections')?>">
<?php foreach($destinations as $targetId=>$targetName):?><a href="#<?=$targetId?>"><?=$e($targetName)?></a><?php endforeach?>
</nav></details>
<?php \AIVisiory\Research\Menu::display($project,$lang,$catalog,(int)$selected['id']);
?><p class="study-access"><a class="button" href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>&amp;study=10"><?=$jump('Расширенный анализ и импорт','Розширений аналіз та імпорт','Advanced analysis and import')?></a></p><?php
\AIVisiory\Research\ProjectAudit::render($project,$active['hostname'],$lang); ?>
<?php \AIVisiory\Google\PageSpeedPanel::render($psiClient,$project,$selected,$csrf,$lang,$focus==='pagespeed'); ?>
<section class="panel" id="google-sources"><h2><?=$jump('Данные Google','Дані Google','Google data')?></h2>
<?php if($googleEnabled):
 $googleHref='/aivisiory/analysis-workspace?google=1&project_id='.$project.'&lang='.$lang;?>
<div class="line"><a href="<?=$e($googleHref)?>"><?=$e(match($lang){'ru'=>'Подключить Google и посмотреть статистику проекта','uk'=>'Підключити Google і переглянути статистику проєкту',default=>'Connect Google and view project statistics'})?></a>
<a id="google-page" data-host="<?=$e($active['hostname'])?>" data-base="<?=$e($googleHref)?>" href="<?=$e($googleHref)?>&amp;url_id=<?=(int)$selected['id']?>" <?=($selected['id'] && parse_url($selected['url'],PHP_URL_HOST)===$active['hostname'])?'':'hidden'?>><?=$e(match($lang){'ru'=>'Статистика выбранной страницы','uk'=>'Статистика вибраної сторінки',default=>'Selected page statistics'})?></a></div>
<?php else:?>
<p><?=$jump('Прямое подключение Google недоступно. Скачайте шаблон CSV в выбранном сервисе и заполните его данными из выгрузки.',
'Пряме підключення Google недоступне. Завантажте шаблон CSV у вибраному сервісі та заповніть його даними з експорту.',
'Direct Google access is unavailable. Download the CSV template in the selected tool and fill it with your exported data.')?></p>
<?php endif;?>
<nav class="line" aria-label="<?=$jump('Импорт данных Google','Імпорт даних Google','Import Google data')?>">
<?php foreach(['gsc'=>'Search Console','ga4'=>'GA4'] as $sourceId=>$sourceName):
 $params=['project_id'=>$project,'lang'=>$lang,'focus_service'=>$sourceId];
 if($selected['id'])$params['url_id']=(int)$selected['id'];?>
<a data-google-import="<?=$sourceId?>" href="/aivisiory/analysis-workspace?<?=$e(http_build_query($params))?>#service-workbench"><strong><svg aria-hidden="true" focusable="false" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V3m-5 5 5-5 5 5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg><?=$sourceName?></strong><span><?=$jump('Импорт CSV','Імпорт CSV','Import CSV')?></span></a>
<?php endforeach;?>
</nav>
<details id="standard-google-export">
<summary><?=$jump('Открыть отчёты Google без шаблона','Відкрити звіти Google без шаблону','Open Google reports without templates')?></summary>
<p><?=$jump('Выберите файлы для этого домена. До 2 МБ каждый. Отчёт откроется в новой вкладке. По умолчанию история не меняется.',
'Виберіть файли для цього домену. До 2 МБ кожен. Звіт відкриється в новій вкладці. За замовчуванням історія не змінюється.',
'Choose files for this domain, up to 2 MB each. A new tab opens. Saving is optional.')?></p>
<form action="/aivisiory/analysis-workspace?export_preview=1&amp;project_id=<?=(int)$project?>&amp;lang=<?=$e($lang)?>" method="post" enctype="multipart/form-data" target="_blank" rel="noopener">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<?php if(class_exists(ZipArchive::class)): ?>
<label>Search Console · <?=$jump('Результаты поиска','Результати пошуку','Search results')?> (ZIP)<input type="file" name="gsc" accept=".zip"></label>
<label><input type="checkbox" name="full_gsc_preview" value="1"> <?=$jump('Открыть весь ZIP Search Console в предпросмотре. По умолчанию до 20 строк на таблицу.',
'Відкрити весь ZIP Search Console у попередньому перегляді. Зазвичай до 20 рядків у таблиці.',
'Show the entire Search Console ZIP in preview. By default, each table shows up to 20 rows.')?></label>
<p><?=$jump('Для подсказок по ключевым словам выберите в Search Console точный URL страницы из проекта. Экспортируйте веб-поиск за нужные даты без других фильтров и сохраните отчёт в истории.',
'Для підказок щодо ключових слів виберіть у Search Console точну URL-адресу сторінки з проєкту. Експортуйте вебпошук за потрібні дати без інших фільтрів і збережіть звіт в історії.',
'For keyword suggestions, select an exact page URL from this project in Search Console. Export web search for the dates you need without other filters and save the report to history.')?></p>
<?php endif ?>
<label>GA4 · <?=$jump('Заголовок страницы и класс экрана','Назва сторінки й клас екрана','Page title and screen class')?> (CSV)<input type="file" name="ga4" accept=".csv"></label>
<label>GA4 · <?=$jump('Целевая страница','Цільова сторінка','Landing page')?> (CSV)<input type="file" name="landing" accept=".csv"></label>
<input type="hidden" name="export_key" value="<?=bin2hex(random_bytes(16))?>">
<?php if(class_exists(ZipArchive::class)): ?>
<label><input type="checkbox" name="save_conversion" value="1"> <?=$jump('Сохранить итоги «Трафик без результата» без адресов страниц. Нужны ZIP Search Console и CSV целевых страниц за один период.','Зберегти підсумки «Трафік без результату» без адрес сторінок. Потрібні ZIP Search Console і CSV цільових сторінок за один період.','Save traffic and conversion totals without page paths. Use a Search Console ZIP and a landing page CSV for the same dates.')?></label>
<label><input type="checkbox" name="save_search" value="1"> <?=$jump('Сохранить итоги по дням, запросы и проверки Search Console','Зберегти підсумки за днями, запити й перевірки Search Console','Save Search Console daily totals, queries and checks')?></label>
<div class="page-days" id="confirm-page-days">
<label><input type="checkbox" name="confirm_page_days" value="1" autocomplete="off" aria-describedby="page-days-hint">
<span><?=$jump('Проверить снижение кликов на одной странице','Перевірити спад кліків на одній сторінці','Check one page for a decline in clicks')?>
<small><?=$jump('Подтверждаю, что выгрузка содержит полные данные без выборки за все указанные дни.',
'Підтверджую, що експорт містить повні дані без вибірки за всі вказані дні.',
'I confirm the export contains complete, unsampled data for every day in the range.')?></small></span></label>
<p id="page-days-hint"><?=$jump('Сохраните итоги Search Console для точного URL. Сравним последние 5 дней выгрузки. Нужны дни подряд, завершившиеся по тихоокеанскому времени США.',
'Збережіть підсумки Search Console для точної URL-адреси. Порівняємо останні 5 днів експорту. Потрібні дні поспіль, які завершилися за тихоокеанським часом США.',
'Save Search Console results for an exact page URL. We compare the last 5 days in the export. Days must be consecutive and complete in US Pacific time.')?></p>
</div>
<?php endif ?>
<label><input type="checkbox" name="save_ga4" value="1"> <?=$jump('Сохранить сводку GA4 без названий страниц','Зберегти підсумки GA4 без назв сторінок','Save GA4 totals without page titles')?></label>
<p class="muted"><?=$jump('Исходные файлы не сохраняются.','Вихідні файли не зберігаються.','Source files are not saved.')?></p>
<button type="submit"><?=$jump('Посмотреть статистику','Переглянути статистику','View statistics')?></button>
</form></details>
<?php if(class_exists(ZipArchive::class)): ?>
<details id="gsc-table">
<summary>Search Console · <?=$jump('Поиск по вкладкам отчёта','Пошук за вкладками звіту','Search report tabs')?></summary>
<p><?=$jump('Выберите ZIP с результатами веб-поиска по проекту без дополнительных фильтров. До 2 МБ и 1 000 строк на вкладке.',
'Виберіть ZIP із результатами вебпошуку за проєктом без додаткових фільтрів. До 2 МБ і 1 000 рядків на вкладці.',
'Choose the project Web search results ZIP with no extra filters. Up to 2 MB and 1,000 rows per tab.')?></p>
<form action="/aivisiory/analysis-workspace?export_preview=1&amp;project_id=<?=(int)$project?>&amp;lang=<?=$e($lang)?>" method="post" enctype="multipart/form-data" target="_blank" rel="noopener">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="export_key" value="<?=bin2hex(random_bytes(16))?>">
<label>Search Console · ZIP<input type="file" name="gsc_table" accept=".zip" required aria-describedby="gsc-consent"></label>
<p id="gsc-consent"><?=$jump('В личной истории проекта сохранятся URL с параметрами, запросы, даты и другие вкладки с показателями. Удалите персональные данные до загрузки. Сам ZIP не сохраняется. Срок хранения отчёта пересматривается через 180 дней.',
'В особистій історії проєкту збережуться URL з параметрами, запити, дати й інші вкладки з показниками. Видаліть персональні дані перед завантаженням. Сам ZIP не зберігається. Строк зберігання звіту переглядають через 180 днів.',
'Your private project history will include URLs with parameters, queries, dates and other data tabs. Remove personal data before uploading. The ZIP is discarded. Report retention is reviewed after 180 days.')?></p>
<button type="submit" name="save_gsc_table" value="1"><?=$jump('Сохранить строки и открыть вкладки','Зберегти рядки й відкрити вкладки','Save rows and open tabs')?> →</button>
</form></details>
<?php endif ?>
<details id="ga4-table">
<summary>GA4 · <?=$jump('Таблица с поиском и сортировкой','Таблиця з пошуком і сортуванням','Searchable, sortable table')?></summary>
<p><?=$jump('Выберите один CSV из отчёта «Заголовок страницы и класс экрана» или «Целевая страница». До 2 МБ и 10 000 строк.',
'Виберіть один CSV зі звіту «Назва сторінки й клас екрана» або «Цільова сторінка». До 2 МБ і 10 000 рядків.',
'Choose one Page title and screen class or Landing page CSV. Up to 2 MB and 10,000 rows.')?></p>
<form action="/aivisiory/analysis-workspace?export_preview=1&amp;project_id=<?=(int)$project?>&amp;lang=<?=$e($lang)?>" method="post" enctype="multipart/form-data" target="_blank" rel="noopener">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="export_key" value="<?=bin2hex(random_bytes(16))?>">
<label>GA4 · CSV<input type="file" name="ga_table" accept=".csv" required aria-describedby="ga4-consent"></label>
<p id="ga4-consent"><?=$jump('В личной истории проекта сохранятся заголовки или пути со всеми параметрами и показатели таблицы. Удалите персональные данные до загрузки. Исходный файл не сохраняется. Через 180 дней срок хранения отчёта пересматривается.',
'В особистій історії проєкту збережуться заголовки або шляхи з усіма параметрами та показники таблиці. Видаліть персональні дані перед завантаженням. Початковий файл не зберігається. Через 180 днів строк зберігання звіту переглядають.',
'Your private project history will include titles or paths with all parameters and the table metrics. Remove personal data before uploading. The original file is discarded. Report retention is reviewed after 180 days.')?></p>
<button type="submit" name="save_ga_table" value="1"><?=$jump('Сохранить строки и открыть таблицу','Зберегти рядки й відкрити таблицю','Save rows and open table')?> →</button>
</form></details>
<details id="gsc-external-links">
<summary>Search Console · <?=$jump('Внешние ссылки','Зовнішні посилання','External links')?></summary>
<p><?=$jump('В разделе «Ссылки» экспортируйте последние ссылки и дополнительные примеры. Загрузите один или оба CSV с исходными именами для выбранного домена.',
'У розділі «Посилання» експортуйте останні посилання та додаткові приклади. Завантажте один або обидва CSV з початковими назвами для вибраного домену.',
'In Links, export Latest links and More sample links. Upload one or both CSVs with their original filenames for the selected domain.')?></p>
<form action="/aivisiory/analysis-workspace?export_preview=1&amp;project_id=<?=(int)$project?>&amp;lang=<?=$e($lang)?>" method="post" enctype="multipart/form-data" target="_blank" rel="noopener">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="export_key" value="<?=bin2hex(random_bytes(16))?>">
<input type="hidden" name="link_import" value="1">
<label><?=$jump('Последние ссылки','Останні посилання','Latest links')?> (CSV)<input type="file" name="latest" accept=".csv"></label>
<label><?=$jump('Дополнительные примеры','Додаткові приклади','More sample links')?> (CSV)<input type="file" name="sample" accept=".csv"></label>
<label><input type="checkbox" name="save_links" value="1"> <?=$jump('Сохранить сводку и 10 ведущих хостов без адресов страниц','Зберегти підсумки й 10 провідних хостів без адрес сторінок','Save the summary and top 10 hosts without page URLs')?></label>
<label><input type="checkbox" name="full_link_preview" value="1"> <?=$jump('Показать все строки в предпросмотре. По умолчанию по 20 строк.','Показати всі рядки в попередньому перегляді. Типово по 20 рядків.','Show all rows in the preview. The default is 20 per table.')?></label>
<button type="submit" class="secondary"><?=$jump('Открыть предпросмотр','Відкрити попередній перегляд','Open preview')?></button>
<p id="save-link-note"><?=$jump('Для поиска и сортировки сохраните подробный отчёт. В историю войдут все URL источников, включая параметры адресов, и даты обхода. Проверьте, что в ссылках нет личных данных и ключей.',
'Для пошуку й сортування збережіть докладний звіт. В історію увійдуть усі URL джерел, включно з параметрами адрес, і дати обходу. Перевірте, чи немає в посиланнях особистих даних і ключів.',
'Save a detailed report for search and sorting. History will include all source URLs, including query parameters, and crawl dates. Check the links for personal data and keys first.')?></p>
<button name="save_link_sources" value="1" aria-describedby="save-link-note"><?=$jump('Сохранить все URL и открыть отчёт','Зберегти всі URL і відкрити звіт','Save all URLs and open report')?></button>
</form></details></section>

<section class="panel" tabindex="-1" id="page-intake"><h2><?=$e($t['add'])?></h2><p><?=$e($t['preview_note'])?></p><form id="intake-form" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="project_id" value="<?=$project?>"><label><?=$e($t['urls'])?><textarea name="urls" rows="4" maxlength="200000" placeholder="https://<?=$e($active['hostname'])?>/"></textarea></label><label><?=$e($t['file'])?><input name="file" type="file" accept=".txt,.csv,.xlsx"></label><div class="line"><button type="submit" data-mode="preview"><?=$e($t['preview'])?></button><button id="save-urls" type="button" disabled><?=$e($t['save_urls'])?></button></div></form><p id="intake-preview" role="status"></p></section>
<div class="columns"><section class="panel" tabindex="-1" id="project-pages"><h2><?=$e($t['saved_urls'])?></h2><?=$listForm('url')?><ul id="url-list" class="records"><?=View::rows($urls['items'],'urls',$t,$project,$lang)?></ul><nav id="url-pages" class="pagination" aria-label="<?=$e($t['saved_urls'])?>"><?=View::pagination($urls,'urls',$t)?></nav></section>
<section class="panel" id="check-page" tabindex="-1"><h2><?=$e($t['selected'])?></h2><p id="selected-url"><?=$e($selected['url'])?></p>
<p><?=$jump('Проверим опубликованную страницу и добавим найденные проблемы в план проекта.','Перевіримо опубліковану сторінку й додамо виявлені проблеми до плану проєкту.','Check the published page and add any issues to the project plan.')?></p>
<button type="button" id="check-published" disabled><?=$jump('Проверить на сайте','Перевірити на сайті','Check live page')?></button>
<button type="button" class="secondary" id="check-with-batch" disabled><?=$jump('Проверить URL и запустить 12 анализов','Перевірити URL і запустити 12 аналізів','Check URL and run 12 analyses')?></button>
<p class="batch-hint"><?=$jump("Публичная копия страницы загрузится в форму. Все 12 проверок бесплатны.","Публічна копія сторінки завантажиться у форму. Усі 12 перевірок безплатні.","A public copy of the page will load into the form. All 12 checks are free.")?></p>
<p id="check-feedback"  role="status"></p>
<details id="advanced-copy"><summary><?=$jump('Пакет проверок · HTML и данные','Пакет перевірок · HTML і дані','Batch checks · HTML and data')?></summary>
<p><?=$jump('Для черновиков и расширенной диагностики. Этот отчёт не подтверждает изменения на сайте.','Для чернеток і розширеної діагностики. Цей звіт не підтверджує зміни на сайті.','For drafts and extended diagnostics. This report cannot verify changes on the site.')?></p>
<form id="saved-analysis-form"><input id="selected-url-id" type="hidden" value="<?=(int)$selected['id']?>"><label><?=$e($t['html'])?><textarea id="analysis-html" required rows="10" maxlength="1048576" spellcheck="false"></textarea></label><details><summary><?=$e($config['diagnostic_text']['http_input'])?></summary><p><?=$e($config['diagnostic_text']['http_help'])?></p><label><?=$e($config['diagnostic_text']['http_input'])?><textarea id="http-evidence" rows="4" maxlength="8192" spellcheck="false" placeholder='{"status":200,"observed_at":"2026-10-23T12:00:00Z","headers":{"X-Robots-Tag":"index"}}'></textarea></label></details><details><summary><?=$e($config['diagnostic_text']['crawl_input'])?></summary><p><?=$e($config['diagnostic_text']['crawl_help'])?></p><label><?=$e($config['diagnostic_text']['crawl_input'])?><textarea id="crawl-evidence" rows="5" maxlength="524288" spellcheck="false"></textarea></label></details><p class="muted"><?=$e($t['limit'])?></p><button id="analyze-save"<?=$selected['id']?'':' disabled'?>><?=$e($t['run'])?></button></form><div id="client-launch"></div></details></section></div>
<?php require_once __DIR__.'/../src/Seo/PageKeywordPanel.php';
\AIVisiory\Seo\PageKeywordPanel::render($project,$lang,$csrf); ?>
<section class="panel" id="saved-report"><div id="report-content"><?=View::report($saved,$t,$actions,$metricLabels,$lang,(int)$project)?></div><p><a id="report-permalink"<?=$saved?'':' hidden'?> href="<?=$saved?$e($savedLink($lang)):'#'?>"><?=$e($t['open'])?></a></p><button id="copy-saved-plan" type="button" class="secondary"<?=$saved?'':' hidden'?>><?=$e($t['copy'])?></button></section>
<section class="panel" tabindex="-1" id="project-reports"><h2><?=$e($t['history'])?></h2><?=$listForm('report')?><ul id="report-list" class="records"><?=View::rows($reports['items'],'reports',$t,$project,$lang)?></ul><nav id="report-pages" class="pagination" aria-label="<?=$e($t['history'])?>"><?=View::pagination($reports,'reports',$t)?></nav></section>
<section class="panel" id="network-history"><h2><?=$e($nt['history'])?></h2><p><?=$e($nt['limit'])?></p><?=$listForm('network')?><ul id="network-report-list" class="records"><?php if(!$networkReports['items']):?><li class="empty"><?=$e($t['empty'])?></li><?php endif;?><?php foreach($networkReports['items'] as $nr):?><li data-row="<?=(int)$nr['id']?>"><strong><?=$e($nr['url'])?></strong><small><?=$e($nr['created_at'])?> · <?=$e($nr['source'])?> · <?=$e($t['issues'])?>: <?=(int)$nr['issues']?></small><a href="<?=$e(NetworkText::link($project,$lang,(int)$nr['id']))?>"><?=$e($nt['open'])?></a></li><?php endforeach;?></ul><nav id="network-pages" class="pagination"><?=View::pagination($networkReports,'network',$t)?></nav></section>
<section class="panel" id="page-set-panel"><details<?=isset($_GET['set_report_id'])?' open':''?>><summary><?=$e($st['title'])?></summary><p><?=$e($st['intro'])?></p><p class="muted"><?=$e($st['limit'])?></p><button type="button" id="set-add-page" class="secondary"><?=$e($st['add'])?></button><form id="page-set-form"><label><?=$e($st['file'])?><input id="set-csv-file" type="file" accept=".csv,text/csv,.json,application/json" aria-describedby="set-csv-hint"></label><small id="set-csv-hint"><?=$e($st['csv_hint'])?></small><button type="button" id="set-csv-template" class="secondary"><?=$e($st['csv_template'])?></button><div id="page-set-inputs"></div><button id="set-run" disabled><?=$e($st['run'])?></button></form><p id="set-message" role="status" aria-live="polite"></p><div id="page-set-content"><?=PageSetView::render($setSaved,$lang)?></div><a id="set-permalink"<?=$setSaved?'':' hidden'?> href="<?=$setSaved?$e(PageSetText::link($project,$lang,(int)$setSaved['id'])):'#'?>"><?=$e($st['open'])?></a><h3><?=$e($st['history'])?></h3><form id="set-filter" class="filters"><label><?=$e($st['search'])?><input type="search" name="q" maxlength="200" value="<?=$e($_GET['set_search']??'')?>"></label><label><?=$e($st['issues'])?><select name="state"><?php foreach(['all','issues','clear'] as $value):?><option value="<?=$value?>"<?=($_GET['set_state']??'all')===$value?' selected':''?>><?=$e($st[$value==='issues'?'with_issues':$value])?></option><?php endforeach;?></select></label><label><?=$e($st['sort'])?><select name="sort"><?php foreach(['newest','oldest','most_issues','fewest_issues'] as $value):?><option value="<?=$value?>"<?=($_GET['set_sort']??'newest')===$value?' selected':''?>><?=$e($st[$value])?></option><?php endforeach;?></select></label><button><?=$e($st['filter'])?></button></form><ul id="set-report-list" class="records"><?=PageSetView::history($setReports['items'],$project,$lang)?></ul><nav id="set-pages" class="pagination"><?=View::pagination($setReports,'page_set',$t)?></nav></details></section>
<?php require_once __DIR__.'/../src/ServiceWorkbench/JobIdField.php'; ?>
<section class="panel" id="offline-job-lookup"><h2><?= $e(['en'=>'Offline job status','ru'=>'Статус автономного задания','uk'=>'Статус автономного завдання'][$lang]) ?></h2><form id="offline-job-form"><?= \AIVisiory\ServiceWorkbench\JobIdField::render('offline-job-id',$lang) ?><button type="submit"><?= $e(['en'=>'Check status','ru'=>'Проверить статус','uk'=>'Перевірити статус'][$lang]) ?></button></form><pre id="offline-job-result" role="status" aria-live="polite"></pre></section>
<section class="panel" id="offline-billing-panel"><h2><?= $e(['en'=>'Confirm analysis price','ru'=>'Подтверждение стоимости анализа','uk'=>'Підтвердження вартості аналізу'][$lang]) ?></h2><p><?= $e(['en'=>'Only a server-verified price can be reserved. No charge is made at confirmation.','ru'=>'Резервируется только проверенная сервером цена. При подтверждении деньги не списываются.','uk'=>'Резервується лише перевірена сервером ціна. Під час підтвердження кошти не списуються.'][$lang]) ?></p><form id="offline-billing-form"><?= \AIVisiory\ServiceWorkbench\JobIdField::render('billing-job-id',$lang) ?><button type="submit" id="billing-quote-button"><?= $e(['en'=>'Get price','ru'=>'Узнать стоимость','uk'=>'Дізнатися вартість'][$lang]) ?></button></form><div id="billing-quote-details" hidden><p id="billing-price" aria-live="polite"></p><label><input id="billing-consent" type="checkbox"> <?= $e(['en'=>'I confirm the displayed price and authorize reservation of this amount.','ru'=>'Подтверждаю указанную стоимость и разрешаю резервирование этой суммы.','uk'=>'Підтверджую вказану вартість і дозволяю резервування цієї суми.'][$lang]) ?></label><button type="button" id="billing-confirm-button" disabled><?= $e(['en'=>'Confirm and reserve','ru'=>'Подтвердить и зарезервировать','uk'=>'Підтвердити та зарезервувати'][$lang]) ?></button></div><p id="billing-status" role="status" aria-live="polite"></p></section>
<?php if($project){require_once __DIR__.'/../src/AI/GroqImportView.php';echo \AIVisiory\AI\GroqImportView::render($lang);require_once __DIR__.'/../src/AI/GroqJobView.php';echo \AIVisiory\AI\GroqJobView::render($lang);}?><script src="/aivisiory/assets/js/groq-job.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/groq-job.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/groq-import.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/groq-import.js'),0,12)?>" defer></script><?php if($project):?><p><a href="/aivisiory/batch-imports?<?=$e(http_build_query(['project_id'=>$project,'lang'=>$lang]))?>"><?=$e(match($lang){'ru'=>'Пакетный импорт больших CSV/JSON','uk'=>'Пакетний імпорт великих CSV/JSON',default=>'Batch import large CSV/JSON'})?></a></p><?php endif;?><section class="panel" id="service-workbench"><details<?=(isset($_GET['service_report_id'])||isset($_GET['focus_service']))?' open':''?>><summary><?=$e($wt['title'])?></summary><p><?=$e($wt['intro'])?></p><form id="service-form"><label><?=$e($wt['service'])?><select id="service-select"><?php foreach(\AIVisiory\Research\Menu::groups($lang) as [$group,$keys]): if(!$keys)continue;?><optgroup label="<?=$e($group)?>"><?php foreach($keys as $key):$entry=$catalog[$key];?><option value="<?=$e($key)?>"<?=$focus===$key?' selected':''?>><?=$e($entry['title_'.$lang]??$entry['title_ru'])?></option><?php endforeach;?></optgroup><?php endforeach;?></select></label><section id="service-intro" aria-live="polite"><?=\AIVisiory\ServiceWorkbench\ServicePageCopy::intro($focus,$project,$lang)?></section><label id="service-query-field" hidden><?=$e($wt['query'])?><input id="service-query" type="text" maxlength="500" autocomplete="off"><small><?=$e($wt['query_help'])?></small></label><label id="service-html-field" hidden><?=$e($wt['html'])?><textarea id="service-html" rows="5" maxlength="1048576" spellcheck="false"></textarea></label><div id="service-profile-fields"></div><label><?=$e($wt['file'])?><input id="service-data-file" type="file" accept="application/json,.json,text/csv,.csv"></label><button type="button" id="service-csv-template" class="secondary" hidden><?=$e($csvTemplateText)?></button><details><summary id="service-data-label"><?=$e($wt['input'])?></summary><textarea aria-labelledby="service-data-label" id="service-data" rows="6" maxlength="1048576" spellcheck="false"></textarea></details><button id="service-run"><?=$e($wt['run'])?></button></form><p id="service-message" role="status" aria-live="polite"></p><div id="service-content"><?=ServiceView::render($serviceSaved,$lang,$detailGrid)?></div><a id="service-permalink"<?=$serviceSaved?'':' hidden'?> href="<?=$serviceSaved?$e(ServiceText::link($project,$lang,(int)$serviceSaved['id'])):'#'?>"><?=$e($wt['open'])?></a> <a id="service-pdf"<?=$serviceSaved?'':' hidden'?> href="<?=$serviceSaved?$e('/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$project,'report_kind'=>'service','report_id'=>$serviceSaved['id'],'format'=>'pdf','lang'=>$lang])):'#'?>"><?=$e($wt['pdf'])?></a> <a id="service-csv"<?=$serviceSaved?'':' hidden'?> href="<?=$serviceSaved?$e('/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$project,'report_kind'=>'service','report_id'=>$serviceSaved['id'],'format'=>'csv'])):'#'?>">CSV</a><?=\AIVisiory\ServiceWorkbench\DatasetComparisonView::render($lang)?><h3><?=$e($wt['history'])?></h3>
<form id="service-filter" class="filters" role="search" aria-label="<?=$e($wt['history'])?>">
 <label><?=$e($historyText['search'])?><input name="q" type="search" autocomplete="off" maxlength="200" value="<?=$e($historyFilters['q'])?>" placeholder="<?=$e($historyText['hint'])?>" aria-controls="service-report-list"></label>
 <label><?=$e($wt['service'])?><select name="service"><option value="all"><?=$e($wt['all'])?></option>
 <?php foreach($catalog as $key=>$entry):?><option value="<?=$e($key)?>"<?=$historyFilters['service']===$key?' selected':''?>><?=$e(ServiceCatalog::title($key,$lang,$catalog))?></option><?php endforeach;?>
 </select></label>
 <label><?=$e($wt['state'])?><select name="state"><option value="all"><?=$e($wt['all'])?></option>
 <?php foreach($historyText['states'] as $key=>$label):?><option value="<?=$e($key)?>"<?=$historyFilters['state']===$key?' selected':''?>><?=$e($label)?></option><?php endforeach;?>
 </select></label>
 <label><?=$e($wt['sort'])?><select name="sort">
 <?php foreach($historyText['sorts'] as $key=>$label):?><option value="<?=$e($key)?>"<?=$historyFilters['sort']===$key?' selected':''?>><?=$e($label)?></option><?php endforeach;?>
 </select></label>
 <button type="submit"><?=$e($wt['apply'])?></button>
</form>
<ul id="service-report-list" class="records" data-none="<?=$e($historyText['none'])?>"><?=ServiceView::rows($serviceReports['items'],$project,$lang)?></ul>
<nav id="service-pages" class="pagination" aria-label="<?=$e($wt['history'])?>" data-snapshot="<?=(int)($serviceReports['snapshot']??0)?>"><?=View::pagination($serviceReports,'service',$t)?></nav></details></section>
<?=\AIVisiory\ServiceWorkbench\MonitoringView::render($lang)?>
<?php endif;?>
<script type="application/json" id="workspace-config"><?=json_encode($config,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?></script><script src="/aivisiory/assets/js/pending-request.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/pending-request.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/page-keywords.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/page-keywords.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/analysis-workspace.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/analysis-workspace.js'),0,12)?>" defer></script><?php foreach(['client-batch','client-insights','client-launch'] as $asset):?>
<script defer src="/aivisiory/assets/js/<?=$asset?>.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/'.$asset.'.js'),0,12)?>"></script>
<?php endforeach?><script src="/aivisiory/assets/js/network-history.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/network-history.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/workspace-filters.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/workspace-filters.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/page-set.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/page-set.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/service-workbench.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/service-workbench.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/dataset-comparison.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/dataset-comparison.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/monitoring.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/monitoring.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/job-id-fields.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/job-id-fields.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/offline-billing.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/offline-billing.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/offline-job-status.js?v=<?=substr(hash_file('sha256',__DIR__.'/assets/js/offline-job-status.js'),0,12)?>" defer></script><script src="/aivisiory/assets/js/job-history.js" defer></script></main></body></html>
