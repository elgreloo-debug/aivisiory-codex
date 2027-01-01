<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
require_once __DIR__.'/CrawlEvidence.php';require_once __DIR__.'/HttpEvidence.php';require_once __DIR__.'/HtmlAudit.php';require_once __DIR__.'/RuleBook.php';require_once __DIR__.'/../Services/LocalPageAnalyzer.php';
/** Append-only versioned report contract; legacy reports remain readable. */
final class DiagnosticReport {
 public const VERSION='diagnostic-report-20261103-metadata';
 public const CRAWL_VERSION='diagnostic-report-20261103-metadata-crawl';
 public const NETWORK_VERSION='network-diag-20261103-meta';
 public const CONTROLLED_VERSION='controlled-diag-20261103-meta';
 public const FIELDS=['recommendation_id','project_id','url','service','category','factor','problem','evidence','data_source','severity','priority','business_impact','recommended_fix','implementation_steps','suggested_code_or_content','estimated_effort','expected_outcome','confidence','verification_method','current_status','created_at','updated_at','analysis_version'];
 public static function build(?string $html,string $url,int $project=0,string $lang='en',array $httpEvidence=[],array $crawlEvidence=[],?string $captureUrl=null):array {
  if($project<0)throw new \InvalidArgumentException('INVALID_PROJECT');
  $audit=['checks'=>[],'draft_sources'=>['title'=>'','description'=>'','h1'=>''],'limits'=>['HTML_NOT_ANALYZED']];
  if($html!==null){
  $audit=HtmlAudit::run($html,$url);
  $legacy=\AIVisiory\Services\LocalPageAnalyzer::run('page_seo',['url'=>$url,'html'=>$html,'decorative_alt_allowed'=>true]);$issues=array_column($legacy['findings'],'code');
  foreach(['MISSING_TITLE'=>['B01','title'],'MISSING_DESCRIPTION'=>['B02','description'],'H1_COUNT'=>['B03','h1_count'],'MISSING_VIEWPORT'=>['I01','viewport_present'],'NOINDEX_META'=>['A03','robots_meta']] as $code=>[$factor,$metric])$audit['checks'][]=['code'=>$code,'factors'=>[$factor],'status'=>$code==='H1_COUNT'&&$legacy['metrics']['h1_count']>1?'REVIEW':(in_array($code,$issues,true)?'ISSUE':'PASS'),'evidence'=>[$metric=>is_string($legacy['metrics'][$metric])?mb_substr($legacy['metrics'][$metric],0,300,'UTF-8'):$legacy['metrics'][$metric]],'severity'=>$code==='NOINDEX_META'?'high':'medium','source'=>'USER_SUPPLIED_HTML'];
  }
  $httpEvidence=HttpEvidence::normalize($httpEvidence);$audit['checks']=array_merge($audit['checks'],HttpEvidence::checks($httpEvidence,$audit['checks']));
  $crawlEvidence=CrawlEvidence::normalize($crawlEvidence,$captureUrl??$url);$technical=CrawlEvidence::analyze($crawlEvidence,$captureUrl??$url);$audit['checks']=array_merge($audit['checks'],$technical['checks']);$version=$crawlEvidence?self::CRAWL_VERSION:self::VERSION;
  $now=gmdate('c');$digest=hash('sha256',($html??'').($crawlEvidence?json_encode([$httpEvidence,$crawlEvidence],JSON_THROW_ON_ERROR):''));
  $recommendations=self::recommendationsForChecks($audit['checks'],$url,$project,$lang,$version,$digest,$now,$audit['draft_sources'],$httpEvidence);
  $dimensions=[];
  foreach(['TECHNICAL_HEALTH','ON_PAGE_SEO','CONTENT_QUALITY','PERFORMANCE','EEAT_READINESS','INTERNAL_LINKING','AI_VISIBILITY_READINESS','OBSERVED_AI_VISIBILITY','CONVERSION_READINESS','GROWTH_OPPORTUNITY'] as $dimension){
   $cat=match($dimension){'TECHNICAL_HEALTH'=>['A'],'ON_PAGE_SEO'=>['B'],'PERFORMANCE'=>['C'],'INTERNAL_LINKING'=>['E'],'CONVERSION_READINESS'=>['H','I'],default=>[]};
   $relevant=array_values(array_filter($audit['checks'],static fn(array $c):bool=>count(array_filter($c['factors'],static fn(string $f):bool=>in_array($f[0],$cat,true)))>0));
   $measured=array_filter($relevant,static fn(array $c):bool=>in_array($c['status'],['PASS','ISSUE'],true));
   $dimensions[]=['dimension'=>$dimension,'status'=>$measured?'PARTIAL_MARKUP_ONLY':'NOT_MEASURED','score'=>null,'checks'=>count($measured),'issues'=>count(array_filter($measured,static fn(array $c):bool=>$c['status']==='ISSUE'))];
  }
  $httpMetrics=[];foreach(['status'=>'http_status_code','ttfb_ms'=>'milliseconds','response_ms'=>'milliseconds'] as $name=>$unit)if(isset($httpEvidence[$name]))$httpMetrics[$name]=['value'=>$httpEvidence[$name],'unit'=>$unit,'source'=>'USER_SUPPLIED_HTTP_CAPTURE','period'=>['start'=>$httpEvidence['observed_at'],'end'=>$httpEvidence['observed_at'],'kind'=>'SNAPSHOT'],'reliability'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'];
  return ['http_metric_provenance'=>$httpMetrics,'version'=>$version,'technical_evidence'=>$technical['summaries'],'rule_version'=>HtmlAudit::VERSION,'source'=>'USER_SUPPLIED_HTML','captured_at'=>$now,'http_evidence'=>$httpEvidence,'language'=>$lang,'checks'=>$audit['checks'],
   'recommendations'=>$recommendations,'dimensions'=>$dimensions,'summary'=>['checked'=>count(array_filter($audit['checks'],static fn($c)=>in_array($c['status'],['PASS','ISSUE'],true))),'issues'=>count($recommendations),'review'=>count(array_filter($audit['checks'],static fn($c)=>$c['status']==='REVIEW')),'not_applicable'=>count(array_filter($audit['checks'],static fn($c)=>$c['status']==='NOT_APPLICABLE')),'not_measured'=>count(array_filter($audit['checks'],static fn($c)=>$c['status']==='NOT_MEASURED'))],
   'limits'=>$audit['limits'],'score_method'=>'NO_GLOBAL_SCORE_FROM_INCOMPLETE_DATA','automatic_application'=>false,'comparison'=>['status'=>'NO_BASELINE']];
 }
 public static function recommendationsForChecks(array $checks,string $url,int $project,string $lang,string $version,string $digest,string $now,array $draftSources=[],array $httpEvidence=[]):array {
  $recommendations=[];
  foreach($checks as $check){
   if($check['status']!=='ISSUE')continue;
   $rule=RuleBook::rule($check['code'],$lang);$sev=$check['severity'];$p=in_array($check['code'],['ROBOTS_CONFLICT','NOINDEX_META','HTTP_ROBOTS','HTTP_META_CONFLICT','ROBOTS_ACCESS','REDIRECT_LOOP'],true)?'P0':($sev==='low'?'P2':'P1');
   $draft=match($check['code']){
    'MISSING_TITLE'=>(($draftSources['title']??'')!==''?'<title>'.htmlspecialchars($draftSources['title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</title>':null),
    'MISSING_DESCRIPTION'=>(($draftSources['description']??'')!==''?'<meta name="description" content="'.htmlspecialchars(mb_substr($draftSources['description'],0,160,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">':null),
    'H1_COUNT'=>(($draftSources['h1']??'')!==''?'<h1>'.htmlspecialchars($draftSources['h1'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h1>':null),
    'CANONICAL_CONFLICT','CANONICAL_TARGET'=>'<link rel="canonical" href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">',
    'HTML_LANGUAGE'=>null,
    'FORM_LABELS'=>'<label for="contact-email">Email</label><input id="contact-email" name="email" type="email">',
    'VIEWPORT_ZOOM'=>'<meta name="viewport" content="width=device-width, initial-scale=1">',
    'LINK_TARGET_REL'=>'<a href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" target="_blank" rel="noopener">'.match($lang){'ru'=>'Подробнее','uk','ua'=>'Докладніше',default=>'Read more'}.'</a>',
    'MISSING_VIEWPORT'=>'<meta name="viewport" content="width=device-width, initial-scale=1">',
    'MISSING_ALT_ATTRIBUTE'=>null,
    default=>null
   };
   $category=match(true){str_starts_with($check['code'],'SCHEMA_')=>'STRUCTURED_DATA',in_array($check['code'],['FORM_LABELS','INTERACTIVE_NAMES','VIEWPORT_ZOOM','DUPLICATE_IDS'])=>'ACCESSIBILITY',default=>'TECHNICAL_HTML'};
   $rec=['recommendation_id'=>substr(hash('sha256',$version.'|'.$project.'|'.$url.'|'.$digest.'|'.$check['code']),0,32),
    'project_id'=>$project?:null,'url'=>$url,'service'=>$check['service']??'page_seo','category'=>$check['category']??$category,'factor'=>$check['factors'],'problem'=>$rule['title'],
    'evidence'=>['rule'=>$check['code'],'observations'=>$check['evidence'],'observed_at'=>$check['observed_at']??($check['source']==='USER_SUPPLIED_HTTP_CAPTURE'?$httpEvidence['observed_at']:$now),'type'=>$check['source']==='USER_SUPPLIED_PAGE_SET'?'SUPPLIED_PAGE_SET_OBSERVATION':($check['source']==='USER_SUPPLIED_HTML'?'SUPPLIED_MARKUP_OBSERVATION':'SUPPLIED_CAPTURE_OBSERVATION')],
    'data_source'=>$check['source'],'severity'=>$sev,'priority'=>$p,
    'business_impact'=>['traffic'=>null,'conversion'=>null,'revenue'=>null,'status'=>'NOT_ESTIMATED'],
    'recommended_fix'=>$rule['fix'],'implementation_steps'=>$rule['steps'],'suggested_code_or_content'=>$draft,
    'estimated_effort'=>['level'=>'REQUIRES_REVIEW','cost'=>null],'expected_outcome'=>['type'=>'QUALITATIVE_NOT_GUARANTEED','text'=>RuleBook::text($lang)['outcome_note'],'measured_uplift'=>null],
    'confidence'=>['level'=>$check['source']!=='USER_SUPPLIED_HTML'?'CAPTURE_OBSERVATION_ONLY':'MARKUP_OBSERVATION_ONLY','data_quality'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'],
    'verification_method'=>$rule['verification'],'current_status'=>'OPEN','created_at'=>$now,'updated_at'=>$now,'analysis_version'=>$version];
   if(array_keys($rec)!==self::FIELDS)throw new \LogicException('RECOMMENDATION_CONTRACT_MISMATCH');
   $rec['priority_inputs']=['severity'=>$sev,'seo_impact'=>null,'traffic_impact'=>null,'conversion_impact'=>null,'revenue_impact'=>null,'ai_visibility_opportunity'=>null,'effort'=>'REQUIRES_REVIEW','confidence'=>$check['source']==='USER_SUPPLIED_HTML'?'MARKUP_ONLY':'CAPTURE_ONLY','data_quality'=>'USER_SUPPLIED','dependencies'=>['status'=>'NOT_ASSESSED','items'=>[]],'estimated_cost'=>null];
   $rec['priority_inputs']['dependencies_status']='NOT_ASSESSED';
   $rec['priority_inputs']['estimated_cost_status']='NOT_ASSESSED';
   $rec['confidence_status']='OBSERVATION_ONLY_NOT_INDEPENDENTLY_VERIFIED';
   $rec['evidence_source']=['source'=>$check['source'],'observed_at'=>$check['observed_at']??$now,'scope'=>'DIAGNOSTIC_CHECK'];
   $rec['cost_basis']=['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null];
   $rec['recommendation_contract_version']='recommendation-contract-v505-static';
   $rec['group']=$p==='P0'?'CRITICAL_FIXES':($category==='ACCESSIBILITY'?'CONVERSION_OPPORTUNITIES':'LONG_TERM_IMPROVEMENTS');
   $recommendations[]=$rec;
  }
  usort($recommendations,static fn(array $a,array $b):int=>strcmp($a['priority'],$b['priority'])?:strcmp($a['evidence']['rule'],$b['evidence']['rule']));
  return $recommendations;
 }
 public static function compare(?array $before,array $after):array {
  if(!$before)return ['status'=>'NO_BASELINE'];
  if(!in_array($before['version']??null,[self::VERSION,self::CRAWL_VERSION,self::NETWORK_VERSION,self::CONTROLLED_VERSION,'diagnostic-report-v272','diagnostic-report-v273','network-diagnostics-v274','controlled-diagnostics-v274'],true)||($before['version']??null)!==($after['version']??null))return ['status'=>'NOT_COMPARABLE','reason'=>'DIFFERENT_ANALYSIS_VERSION'];
  if(($before['source']??null)!==($after['source']??null))return ['status'=>'NOT_COMPARABLE','reason'=>'DIFFERENT_SOURCE'];
  $a=array_column($before['checks'],'status','code');$b=array_column($after['checks'],'status','code');
  // A change in the label algorithm cannot prove that the customer edited the page.
  if(($before['rule_version']??null)!==($after['rule_version']??null)){
   foreach(['FORM_LABELS','INTERACTIVE_NAMES'] as $code){
    if(($a[$code]??null)!==($b[$code]??null))return ['status'=>'NOT_COMPARABLE','reason'=>'DIFFERENT_ANALYSIS_VERSION'];
   }
  }
  $delta=['status'=>'COMPARABLE','new_issues'=>[],'resolved_issues'=>[],'persistent_issues'=>[],'newly_measured'=>[],'not_measured_now'=>[],'no_longer_applicable'=>[],'scope'=>'SUPPLIED_EVIDENCE_CHANGE_NOT_LIVE_FIX_VERIFICATION'];
  foreach($b as $code=>$status){$prior=$a[$code]??'NOT_MEASURED';$was=in_array($prior,['PASS','ISSUE'],true);$is=in_array($status,['PASS','ISSUE'],true);
   if(!$was&&$is)$delta['newly_measured'][]=$code;
   if($was&&!$is)$delta[$status==='NOT_APPLICABLE'?'no_longer_applicable':'not_measured_now'][]=$code;
   if(!$was||!$is)continue;
   if($prior==='PASS'&&$status==='ISSUE')$delta['new_issues'][]=$code;
   if($prior==='ISSUE'&&$status==='PASS')$delta['resolved_issues'][]=$code;
   if($prior==='ISSUE'&&$status==='ISSUE')$delta['persistent_issues'][]=$code;
  }
  foreach(array_diff(array_keys($a),array_keys($b)) as $code)if(in_array($a[$code],['PASS','ISSUE'],true))$delta['not_measured_now'][]=$code;
  return $delta;
 }
}
