<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Seo/PageElements.php';
require_once __DIR__.'/LighthouseImport.php';
require_once __DIR__.'/HeadingPhrases.php';
require_once __DIR__.'/../Seo/SchemaReview.php';
require_once __DIR__.'/../Seo/CrawlCaptureText.php';
require_once __DIR__.'/../Seo/ResponseChain.php';
require_once __DIR__.'/BacklinkScope.php';
require_once __DIR__.'/DeclineMethods.php';require_once __DIR__.'/../Json.php';
require_once __DIR__.'/MetadataCanonical.php';require_once __DIR__.'/DeclineRecommendations.php';require_once __DIR__.'/ServiceInputProtocol.php';require_once __DIR__.'/ServiceBranchContracts.php';require_once __DIR__.'/FixVerificationComparison.php';require_once __DIR__.'/../Seo/UrlInventoryEvidence.php';require_once __DIR__.'/../Seo/SiteGraphEvidence.php';require_once __DIR__.'/LinkResponses.php';
require_once __DIR__.'/ActionPlanRows.php';require_once __DIR__.'/../Seo/LinkResponseFactorEvidence.php';require_once __DIR__.'/NativeImport.php';require_once __DIR__.'/../Seo/MetadataFactorPresentation.php';require_once __DIR__.'/../Seo/HtmlSignals.php';require_once __DIR__.'/../Seo/FactorEvidence.php';require_once __DIR__.'/../Seo/CanonicalFactorCatalog.php';require_once __DIR__.'/../Seo/CrawlFactorEvidence.php';
require_once __DIR__.'/Catalog.php';require_once __DIR__.'/MetricContract.php';require_once __DIR__.'/RecommendationPolicy.php';require_once __DIR__.'/ReportComparison.php';require_once __DIR__.'/BillingPolicy.php';require_once __DIR__.'/../Services/LocalOperationalProcessors.php';require_once __DIR__.'/Analyses.php';require_once __DIR__.'/../Services/LocalPageBundle.php';require_once __DIR__.'/../PageSet/PageSetReport.php';
/** Full registry dispatch of bounded supplied-data processing. Capability gaps never become fabricated success. */
require_once __DIR__.'/../Seo/PageCapture.php';
require_once __DIR__.'/GraphPages.php';
final class Executor {
 public const VERSION='service-workbench-20261105-html';
 public static function version(string $service,?array $data=null):string {
  if($service==='technical_seo'&&$data!==null&&array_key_exists('url_inventory',$data)&&!array_key_exists('_groq_import',$data))
   return \AIVisiory\Seo\UrlInventoryEvidence::REPORT_VERSION;
  if($service==='technical_seo'&&$data!==null&&array_key_exists('site_graph',$data)&&!array_key_exists('_groq_import',$data))
   return GraphPages::VERSION;
  if($data!==null&&array_key_exists('heading_phrases',$data)){
   if($service!=='keyword_recommendations')throw new \InvalidArgumentException('KEYWORD_BRANCH_CONFLICT');
   return HeadingPhrases::VERSION;
  }
  if($data!==null&&array_key_exists('lighthouse',$data)){
   if($service!=='pagespeed')throw new \InvalidArgumentException('INVALID_LAB_RECORD');
   return LighthouseImport::VERSION;
  }
  if($data!==null&&array_key_exists('linking_pages',$data))return 'gsc-link-sources-v1';
  if(($data['ga4_export']??null)==='landing_totals')return 'ga4-landing-totals-v1';
  if($data!==null&&array_key_exists('ga4_export',$data))return 'ga4-title-totals-v1';
  if($data!==null&&array_key_exists('gsc_export',$data))
   return in_array($data['gsc_export'],['project_date','project_query'],true)?'gsc-project-export-v2':'gsc-separate-export-20261231';
  if($data!==null&&array_key_exists('factor_context',$data)){
   if(!in_array($service,['ga4','gsc','gsc_queries','backlinks'],true)||array_key_exists('_groq_import',$data))
    throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
   require_once __DIR__.'/PageFactors.php';
   return PageFactors::VERSION;
  }
  if($data!==null&&array_key_exists('_groq_import',$data))return 'groq-imported-review-20261111-all';if($service==='page_seo'&&isset($data['page_capture']))return \AIVisiory\Seo\PageCapture::VERSION;return match($service){'action_plan'=>ActionPlanRows::VERSION,'competitor_analysis','content_gaps'=>\AIVisiory\Seo\ComparisonChecks::VERSION,'content'=>'content-20261219-access','schema'=>\AIVisiory\Seo\SchemaReview::VERSION,'internal_links'=>'page-topics-v2','images'=>\AIVisiory\Seo\PageElements::VERSION,'backlinks'=>BacklinkScope::VERSION,'search_intent','ai_page_analysis'=>'ai-workbench-evidence-20261111','decline_detection'=>is_array($data)&&array_key_exists('content_context',$data)?DeclineMethods::CONTENT:\AIVisiory\Services\LocalDataProcessors::DECLINE_VERSION,'revenue_attribution'=>Analytics::ATTRIBUTION_VERSION,'metadata'=>MetadataCanonical::VERSION,'page_seo'=>!empty($data['http_evidence'])?'page-seo-http-20261217':\AIVisiory\Seo\ModifiedDateEvidence::PAGE_VERSION,'mobile'=>'mobile-20261106-input-modes','broken_links'=>LinkResponses::VERSION,'technical_seo','keyword_recommendations','fix_verification'=>ServiceBranchContracts::profiles()['services'][$service]['method_version'],default=>self::VERSION};}
 public static function run(string $service,array $data,int $project,string $lang='en',array $context=[]):array {
  $version=self::version($service,$data);$definition=Catalog::get($service);if($project<1)throw new \InvalidArgumentException('INVALID_PROJECT');$data=ServiceInputProtocol::normalize($service,$data);
  if(array_key_exists('url_inventory',$data)&&($service!=='technical_seo'||array_diff(array_keys($data),['url_inventory','_input_origin'])))throw new \InvalidArgumentException('URL_INVENTORY_BRANCH_CONFLICT');
  if(array_key_exists('site_graph',$data)&&($service!=='technical_seo'||array_key_exists('html',$data)))throw new \InvalidArgumentException('GRAPH_BRANCH_CONFLICT');
  if($service==='decline_detection'&&array_key_exists('_input_origin',$data)&&$data['_input_origin']!=='USER_IMPORTED')throw new \InvalidArgumentException('INVALID_INPUT_ORIGIN');
  $inputOrigin=$data['_input_origin']??null;if($inputOrigin!==null&&!in_array($inputOrigin,['USER_IMPORTED'],true))throw new \InvalidArgumentException('INVALID_INPUT_ORIGIN');unset($data['_input_origin']);$analyzedAt=gmdate('Y-m-d\TH:i:s\Z');$now=$analyzedAt;$source=$inputOrigin==='USER_IMPORTED'?'USER_IMPORTED':'USER_SUPPLIED_DATA';$metrics=[];$recommendations=[];$checks=[];$status='PARTIAL';$detail=[];
  $importedLab=$version===LighthouseImport::VERSION?LighthouseImport::read($data,$context['url']??null,$lang):null;
  $tab=$version==='gsc-link-sources-v1'||array_key_exists('gsc_export',$data)||array_key_exists('ga4_export',$data);
  if($version===HeadingPhrases::VERSION){
   $url=Input::url($context['url']??$data['url']??null);
   $detail=HeadingPhrases::analyze($data,$url);
   $metrics=$detail['metrics'];$source='USER_SUPPLIED_HTML';
  }elseif($version==='gsc-link-sources-v1'){
   if($inputOrigin!=='USER_IMPORTED')throw new \InvalidArgumentException('INVALID_INPUT_ORIGIN');
   require_once __DIR__.'/../Google/LinkSummary.php';
   $detail=\AIVisiory\Google\LinkSummary::analyze($service,$data,$context['url']??null);
   $metrics=$detail['metrics'];
  }elseif($version==='ga4-landing-totals-v1'){
   $table=$context['ga_table']??null;
   if($service!=='ga4'||!($table instanceof \AIVisiory\Google\GaTable)||isset($context['url'])
      ||$inputOrigin!=='USER_IMPORTED'||($data+['_input_origin'=>$inputOrigin])!==$table->summary)
    throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
   $metrics=['sessions'=>$data['sessions'],'key_events'=>$data['key_events']];
   $detail=['period'=>Input::period($data),'metrics'=>$metrics,'method'=>'PROJECT_LANDING_TOTALS'];
  }elseif($version==='ga4-title-totals-v1'){
   if($inputOrigin!=='USER_IMPORTED')throw new \InvalidArgumentException('INVALID_INPUT_ORIGIN');
   $detail=Analytics::titleTotals($service,$data,$context['url']??null);
   $metrics=$detail['metrics'];
  }elseif($tab){
   if($version==='gsc-project-export-v2'&&$inputOrigin!=='USER_IMPORTED')throw new \InvalidArgumentException('INVALID_INPUT_ORIGIN');
   $detail=Analytics::searchExport($service,$data,$context['url']??null);
   $metrics=$detail['metrics'];
  }elseif($data===[]&&$service!=='history'){$status=in_array($service,['gsc','gsc_queries','ga4','rank_tracking','pagespeed','backlinks','ai_mentions','ai_page_analysis','search_intent'],true)?'NEEDS_CONNECTION':'NEEDS_DATA';$detail=['reason'=>'Supply the documented evidence or configure the required source. No analysis was performed.'];}
  elseif(isset($data['html'])){
   if(!is_string($data['html']))throw new \InvalidArgumentException('INVALID_HTML');$url=Input::url($context['url']??$data['url']??null);if(in_array($service,['metadata','content'],true)&&isset($data['url'])&&$data['url']!==$url)throw new \InvalidArgumentException('INVALID_HTML_INPUT');$source='USER_SUPPLIED_HTML';
   HtmlServiceInput::bindUrl($service,$data,$url);
   if($service==='page_seo'&&!empty($data['http_evidence'])){
    $http=\AIVisiory\Audit\HttpEvidence::normalize($data['http_evidence']);
    if($http['observed_at']>$now)throw new \InvalidArgumentException('INVALID_CAPTURE_TIME');
   }
   $bundle=\AIVisiory\Services\LocalPageBundle::run(['url'=>$url,'html'=>$data['html'],'project_id'=>$project,'lang'=>$lang,'diagnostic_version'=>'v272','http_evidence'=>$data['http_evidence']??[],'crawl_evidence'=>$data['crawl_evidence']??[]]);$all=$bundle['diagnostics']['checks'];
   $codes=match($service){'metadata'=>['MISSING_TITLE','MISSING_DESCRIPTION','DUPLICATE_TITLE','DUPLICATE_DESCRIPTION','CANONICAL_CONFLICT','CANONICAL_TARGET'],'content'=>['MISSING_TITLE','MISSING_DESCRIPTION','H1_COUNT','HEADING_STRUCTURE'],'images'=>['MISSING_ALT_ATTRIBUTE','IMAGE_DIMENSIONS','IMAGE_FORMAT'],'mobile'=>['MISSING_VIEWPORT','VIEWPORT_ZOOM','FORM_LABELS','INTERACTIVE_NAMES'],'internal_links','broken_links'=>['EMPTY_ANCHORS','LINK_TARGET_REL'],'indexability'=>['NOINDEX_META','ROBOTS_CONFLICT','HTTP_STATUS','HTTP_ROBOTS','HTTP_META_CONFLICT','ROBOTS_ACCESS'],'robots_sitemap'=>['ROBOTS_FETCH','ROBOTS_ACCESS','SITEMAP_FORMAT','SITEMAP_MEMBERSHIP','SITEMAP_CONSISTENCY','NOINDEX_META','HTTP_ROBOTS'],'schema'=>array_column(array_filter($all,static fn($c)=>str_starts_with($c['code'],'SCHEMA_')),'code'),'geo_readiness'=>['H1_COUNT','HEADING_STRUCTURE','NOINDEX_META','SCHEMA_SYNTAX'],'technical_seo'=>array_column(array_filter($all,static fn($c)=>count(array_filter($c['factors'],static fn($f)=>str_starts_with($f,'A')))>0),'code'),'page_seo','fix_verification'=>array_column($all,'code'),'search_intent'=>[],default=>throw new \InvalidArgumentException('SERVICE_DOES_NOT_ACCEPT_HTML')};
   if($service==='metadata'){$bundle['diagnostics']['version']=MetadataCanonical::VERSION;$bundle['diagnostics']['rule_version']=MetadataCanonical::VERSION;$all=array_merge(array_values(array_filter($all,static fn($c)=>!in_array($c['code'],['CANONICAL_CONFLICT','CANONICAL_TARGET'],true))),MetadataCanonical::checks($data['html']));$bundle['recommendations']=\AIVisiory\Audit\DiagnosticReport::recommendationsForChecks($all,$url,$project,$lang,$version,hash('sha256',$data['html']),$now);}
   $checks=array_values(array_filter($all,static fn($c)=>in_array($c['code'],$codes,true)));$recommendations=array_values(array_filter($bundle['recommendations'],static fn($r)=>in_array($r['evidence']['rule'],$codes,true)));$metrics=['checks'=>count($checks),'issues'=>count($recommendations)];$detail=['diagnostics'=>array_replace($bundle['diagnostics'],['checks'=>$checks]),'limits'=>$bundle['limits']];
   $metadataIds=match($service){'metadata'=>['B01','B02'],'content','page_seo','fix_verification'=>['B01','B02','B03','B04'],'geo_readiness'=>['B03','B04'],default=>[]};
   $schemaIds=$service==='schema'?\AIVisiory\Seo\MarkupFactorEvidence::WORKBENCH_SCHEMA_FACTORS:[];
   $htmlIds=$service==='page_seo'?\AIVisiory\Seo\FactorEvidence::WORKBENCH_PAGE_FACTORS:($service==='content'?['B10','I02','I03','I04']:[]);
   if($metadataIds||$schemaIds||$htmlIds){
    $brandReference=$service==='page_seo'&&isset($data['brand_reference'])?Input::text($data['brand_reference'],200):null;
    $signals=\AIVisiory\Seo\HtmlSignals::inspect($data['html'],$url,$brandReference,null,$service==='page_seo');$observations=\AIVisiory\Seo\FactorEvidence::fromSignals($signals);
    $registry=\AIVisiory\Seo\CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json');$canonical=\AIVisiory\Seo\CanonicalFactorCatalog::report($registry,$observations);
    $detail['metadata_factor_observations']=array_intersect_key($canonical['factors'],array_flip($metadataIds));$detail['metadata_factor_version']=\AIVisiory\Seo\OnPageMetadata::VERSION;$detail['metadata_input_sha256']=hash('sha256',$data['html']);
    foreach($detail['metadata_factor_observations'] as $factor)$checks[]=['presentation_key'=>\AIVisiory\Seo\MetadataFactorPresentation::key($factor['factor_id'],$factor['status'],$factor['evidence']),'code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
    if($schemaIds){
     $detail['schema_factor_observations']=array_intersect_key($canonical['factors'],array_flip($schemaIds));
     $detail['schema_factor_version']=\AIVisiory\Seo\MarkupFactorEvidence::VERSION;
     $detail['schema_input_sha256']=hash('sha256',$data['html']);
     // Keep declaration evidence and attach the separate local field profile for the same HTML.
     $syntax=array_column($checks,'status','code')['SCHEMA_SYNTAX']??null;
     foreach($checks as $profile){
      $id=$profile['factors'][0]??'';
      if(!isset($detail['schema_factor_observations'][$id])||!str_starts_with($id,'L')||$id==='L15')continue;
      $values=$profile['evidence'];
      if(!$values["nodes"])continue;
      $factor=&$detail['schema_factor_observations'][$id];
      $issues=$values['invalid_values']+($values['missing_advisory_fields']===''?0:count(explode(', ',$values['missing_advisory_fields'])));
      $known=$values['nodes']>0&&$syntax==='PASS';
      $factor['status']=$issues?'NEEDS_REVIEW':($known?'OBSERVED':'NOT_MEASURED');
      $factor['evidence']+=['measurement_version'=>\AIVisiory\Seo\PageElements::VERSION,'profile_issues'=>$known||$issues?$issues:null,
       'nodes'=>$values['nodes'],'invalid_values'=>$values['invalid_values']];
      if($values['missing_advisory_fields']!=='')$factor['evidence']['missing_advisory_fields']=$values['missing_advisory_fields'];
      $texts=\AIVisiory\Seo\PageElements::texts($lang);
      $factor['recommendation']['text']=$texts[$id];
      $factor['limitation']=$texts['schema_limit'];
      unset($factor);
     }
     \AIVisiory\Seo\SchemaReview::apply($detail['schema_factor_observations'],$canonical['factors'],$data,$lang,$url,$project);
     foreach($detail['schema_factor_observations'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation_type'=>$factor['recommendation']['type'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
    }
    if($service==='page_seo'&&isset($observations['factors']['E14']))$htmlIds[]='E14';
    // A supplied capture already emits these checks with capture provenance.
    if($service==='page_seo'&&!array_key_exists('page_capture',$data)){
     foreach(['C15','D12','H11'] as $id){
      if(isset($observations['factors'][$id]))$htmlIds[]=$id;
     }
    }
    if($htmlIds){
     $detail['html_factor_observations']=array_intersect_key($canonical['factors'],array_flip($htmlIds));
     $detail['html_factor_version']=\AIVisiory\Seo\FactorEvidence::VERSION;
     $detail['html_brand_reference']=$brandReference;
     $detail['html_factor_input_sha256']=hash('sha256',json_encode(['html'=>$data['html'],'brand_reference'=>$brandReference,'url'=>$url],JSON_THROW_ON_ERROR));
     foreach($detail['html_factor_observations'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation_type'=>$factor['recommendation']['type'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
    }
    if($service==='page_seo'){
     if(isset($http)){
      // Reuse HTTP_STATUS, retaining the original code for comparison and recommendations.
      foreach($checks as $i=>$check){
       if($check['code']!=='HTTP_STATUS')continue;
       $checks[$i]['observed_at']=$http['observed_at'];
       $detail['http_factor_observations']['A01']=[
        'factor_id'=>'A01','source'=>'USER_SUPPLIED_HTTP_CAPTURE','url'=>$url,
        'status'=>$check['status']==='PASS'?'OBSERVED':'NEEDS_REVIEW',
        'observed_at'=>$http['observed_at'],'final_status'=>$http['status'],
        'scope'=>'SINGLE_SUPPLIED_RESPONSE','independently_verified'=>false
       ];
      }
      if(!isset($detail['http_factor_observations']['A01']))throw new \LogicException('A01_CHECK_MISSING');
     }
     $detail['declaration_factor_observations']=array_intersect_key($canonical['factors'],array_flip(['A31','A35']));
     $detail['declaration_factor_version']=\AIVisiory\Seo\DeclarationFactorEvidence::VERSION;
     $detail['declaration_input_sha256']=hash('sha256',json_encode(['html'=>$data['html'],'url'=>$url],JSON_THROW_ON_ERROR));
     foreach($detail['declaration_factor_observations'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation_type'=>$factor['recommendation']['type'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
    }
    $metrics['checks']=count($checks);
   }
   if(!empty($data['crawl_evidence'])&&in_array($service,['page_seo','technical_seo','robots_sitemap','indexability','fix_verification'],true)){
    $crawl=\AIVisiory\Seo\CrawlFactorEvidence::build($data['crawl_evidence'],$url);
    $detail['crawl_factor_observations']=array_filter($crawl['factors'],static fn($f)=>$f['source']==='USER_IMPORTED_DATA'&&($service!=='indexability'||$f['factor_id']==='A05'));
    foreach($detail['crawl_factor_observations'] as $factor)$checks[]=\AIVisiory\Seo\CrawlCaptureText::apply(['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']],$lang);
    $metrics['checks']=count($checks);
   }
   if(in_array($service,['page_seo','technical_seo','fix_verification'],true)){
    $observed=\AIVisiory\Seo\ResponseChain::checks($checks,$lang);
    if($observed){
     $detail['response_chain_observations']=array_column($observed,null,'code');
     $checks=array_merge($checks,$observed);
     $metrics['checks']=count($checks);
    }
   }
   if($service==='search_intent'){$alignment=\AIVisiory\Services\LocalPageAnalyzer::run('search_intent',['url'=>$url,'html'=>$data['html'],'query'=>$data['query']??null]);$detail['query_alignment']=$alignment['query_alignment'];$detail['search_intent_scope']='EXACT_TOKEN_OVERLAP_ONLY';$metrics=['query_terms'=>count($alignment['query_alignment']['terms']),'body_coverage_percent'=>$alignment['query_alignment']['fields']['body']['coverage_percent'],'title_coverage_percent'=>$alignment['query_alignment']['fields']['title']['coverage_percent'],'description_coverage_percent'=>$alignment['query_alignment']['fields']['description']['coverage_percent'],'h1_coverage_percent'=>$alignment['query_alignment']['fields']['h1']['coverage_percent'],'checks'=>0,'issues'=>0];}
   if($service==='fix_verification'){$baseline=$context['report']['result']['detail']['diagnostics']??null;if(!$baseline)throw new \InvalidArgumentException('BASELINE_REPORT_REQUIRED');$detail['comparison']=\AIVisiory\Audit\DiagnosticReport::compare($baseline,$bundle['diagnostics']);}
   if($service==='page_seo'&&array_key_exists('page_capture',$data)){
    $captured=\AIVisiory\Seo\PageCapture::analyze($url,$data,$http??[],$lang);
    $checks=array_merge($checks,$captured);
    $metrics['checks']=count($checks);
    $metrics['elements_to_review']=count(array_filter($captured,static fn($c)=>$c['status']==='NEEDS_REVIEW'));
   }
   if(in_array($service,['images','internal_links'],true)){
    $elements=\AIVisiory\Seo\PageElements::checks($service,$url,$data,$lang);
    $metrics["elements_to_review"]=count(array_filter($elements,static fn($c)=>$c["status"]==="NEEDS_REVIEW"));
    $checks=array_merge($checks,$elements);
   }
   if($service==='broken_links'){
    $linkFactors=\AIVisiory\Seo\LinkResponseFactorEvidence::build($data['html'],$url,array_key_exists('link_responses',$data)?$data['link_responses']:[]);$links=$linkFactors['analysis'];$detail['link_response_factor_observations']=$linkFactors['factors'];
    foreach($linkFactors['factors'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
    $detail['link_response_analysis']=$links;$detail['broken_links']=$links['broken_links'];$detail['unmeasured_links']=$links['unmeasured_links'];
    foreach(['linked_targets','provided_link_responses','available_link_observations','broken_observations','unresolved_link_responses','unmeasured_links'] as $metric)$metrics[$metric]=$links[$metric];
   }
  }elseif($service==='technical_seo'&&array_key_exists('url_inventory',$data)){
   if(!is_array($data['url_inventory'])||array_is_list($data['url_inventory']))throw new \InvalidArgumentException('INVALID_URL_INVENTORY');
   $detail=\AIVisiory\Seo\UrlInventoryEvidence::analyze($data['url_inventory']);$metrics=$detail['metrics'];$source='USER_IMPORTED';$now=$detail['observed_at'];
   foreach($detail['url_inventory_factor_observations'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
  }elseif($service==='technical_seo'&&array_key_exists('site_graph',$data)){
   if(!is_array($data['site_graph'])||array_is_list($data['site_graph']))throw new \InvalidArgumentException('INVALID_SITE_GRAPH');
   $detail=\AIVisiory\Seo\SiteGraphEvidence::analyze($data['site_graph']);$metrics=$detail['metrics'];$source='USER_IMPORTED';$now=$data['site_graph']['observed_at'];
   if(!isset($data['_groq_import']))$detail['graph_pages']=GraphPages::rows($detail);
   foreach($detail['site_graph_factor_observations'] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
  }elseif($service==='monitoring'&&array_key_exists('schedule',$data)){
   $config=$data['schedule'];if(!is_array($config)||array_is_list($config))throw new \InvalidArgumentException('INVALID_SCHEDULE');$key=Input::text($config['rule_key']??null,64);if(!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$key))throw new \InvalidArgumentException('INVALID_RULE_KEY');$sourceService=Input::text($config['source_service']??null,64);Catalog::get($sourceService);if(in_array($sourceService,['monitoring','reports','history','seo_copilot'],true))throw new \InvalidArgumentException('INVALID_MONITOR_SOURCE');$interval=Input::integer($config['interval_seconds']??null,60,86400);$enabled=$config['enabled']??true;if(!is_bool($enabled))throw new \InvalidArgumentException('INVALID_ENABLED');$validated=\AIVisiory\Services\LocalOperationalProcessors::run('monitoring',['rules'=>$data['rules']??null]);$detail=['schedule'=>['rule_key'=>$key,'source_service'=>$sourceService,'interval_seconds'=>$interval,'enabled'=>$enabled,'rules'=>$validated['result']['validated_rules']],'method'=>'Persisted local report monitoring; requires operator worker/cron, remote source refresh and notification delivery not provided'];$metrics=['configured_rules'=>count($detail['schedule']['rules'])];
  }else{
   // Keep metric provenance and source checks aligned with the grouped rows.
   if(in_array($service,['gsc','gsc_queries','cannibalization'],true)&&is_array($data['rows']??null)){
    foreach($data['rows'] as $i=>$row){
     if(!is_array($row))continue;
     foreach(['device','country'] as $field){
      if(isset($row[$field]))$data['rows'][$i][$field]=Analytics::searchDimension($row[$field]);
     }
    }
   }
   $detail=Analyses::run($service,$data,$context);$metrics=$detail['metrics']??[];if($service==='conversion_opportunities'&&isset($metrics['converted_session_rate_interval'])){unset($metrics['converted_session_rate_interval']);/* Structured interval with a method label belongs in detail, not numeric metric provenance. */}if(isset($detail['observed_at']))$now=$detail['observed_at'];if(isset($detail['status']))$status=$detail['status'];
   if((isset($detail['links'])&&$detail['links']===[]&&!($service==='backlinks'&&(array_key_exists('link_history',$data)||array_key_exists('publications',$data))))||(isset($detail['metrics']['orders'])&&$detail['metrics']['orders']===0)||(isset($detail['rows'])&&$detail['rows']===[])||(isset($detail['observations'])&&$detail['observations']===[])||(isset($detail['keywords'])&&$detail['keywords']===[])){$status='NEEDS_DATA';foreach($metrics as $k=>$v)$metrics[$k]=null;$detail['reason']='No source observations were provided; global zero metrics are not established.';}
   if($service==='backlinks'){
    $detail['backlink_scope']=BacklinkScope::fromInput($data,$detail['target_url']);
    if($detail['links']===[]){
     $metrics=array_fill_keys(array_keys($metrics),null);
     $detail['metrics']=$metrics;
    }
   }
   if(in_array($service,['history','reports','seo_copilot'],true))$source='PROJECT_STORED_REPORTS';
   if(array_key_exists('_groq_import',$data)||in_array($service,['ai_page_analysis','search_intent','ai_mentions'],true))$source='USER_IMPORTED_AI_OBSERVATIONS';
  }
  if($version==='gsc-project-export-v2'){
   require_once __DIR__.'/../Seo/DatasetFactorEvidence.php';
   $full=\AIVisiory\Seo\DatasetFactorEvidence::build($service,$data);
   $detail['dataset_factor_observations']=array_filter($full['factors'],static fn($f)=>$f['source']==='USER_IMPORTED_DATA');
   $detail['dataset_factor_counts']=$full['counts'];
  }
  if(!$tab&&!array_key_exists('_groq_import',$data)&&$status==='PARTIAL'&&!array_key_exists('html',$data)&&in_array($service,['gsc','gsc_queries','cannibalization','pagespeed','ga4','backlinks','keyword_research','keyword_recommendations','ai_mentions','ctr_opportunities','ranking_opportunities','mobile'],true)){require_once __DIR__.'/../Seo/DatasetFactorEvidence.php';$full=\AIVisiory\Seo\DatasetFactorEvidence::build($service,$data,$importedLab!==null?$context['url']:null);$detail['dataset_factor_observations']=array_filter($full['factors'],static fn($f)=>$f['source']==='USER_IMPORTED_DATA');$detail['dataset_factor_counts']=$full['counts'];}
  foreach($detail['dataset_factor_observations']??[] as $factor)$checks[]=['code'=>$factor['factor_id'],'status'=>$factor['status'],'severity'=>'low','source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation']['text'],'verification_method'=>$factor['recommendation']['verification_method']];
  if(!$tab&&array_key_exists('factor_context',$data)){
   array_push($checks,...PageFactors::build($service,$data,$detail,$context['url']??null,$analyzedAt,$lang));
  }
  // Bind declared source scope once; repeat only its digest in each decline observation.
  $declineScopeDigest=$service==='decline_detection'&&array_key_exists('_source_context',$data)?hash('sha256',\AIVisiory\Serialization\Json::encode($data['_source_context'],JSON_THROW_ON_ERROR)):null;
  $signals=[];$signal=static function(string $code,array $evidence,string $severity='medium')use(&$signals,$source,$now,$service):void{$signals[]=RecommendationPolicy::signal($service,$code,$evidence,$source,$now,$service==='action_plan');};
  foreach($detail['broken_links']??[] as $r)$signals[]=RecommendationPolicy::signal($service,'BROKEN_LINK_TARGET',$r,'USER_IMPORTED_DATA',$r['observed_at']);
  if($service==='search_intent'&&!empty($detail['query_alignment']['fields']['body']['missing_terms']))$signal('CONTENT_GAP',['missing_terms'=>$detail['query_alignment']['fields']['body']['missing_terms'],'method'=>'Exact token comparison against supplied visible page text; lexical evidence only.']);
  foreach($detail['overlaps']??[] as $r)$signal('QUERY_OVERLAP',$r);
  if(isset($detail['gap_evidence'])&&in_array($service,['content_gaps','competitor_analysis'],true)){
   array_push($checks,...\AIVisiory\Seo\ComparisonChecks::gaps($service,$detail,$context['url'],$lang));
  }
  if(!empty($detail['gaps']))$signal('CONTENT_GAP',['missing_terms'=>$detail['gaps'],'method'=>$detail['method']]);
  foreach($detail['assessments']??[] as $metric=>$r)if($r['band']!=='good')$signal('POOR_CWV',['metric'=>$metric]+$r);
  if(($metrics['horizontal_overflow']??false)===true)$signal('HORIZONTAL_OVERFLOW',$metrics);
  foreach(($service==='decline_detection'&&($detail['data_quality']['recommendations_suppressed']??false)?[]:($detail['alerts']??[])) as $r){if($declineScopeDigest!==null)$r['declared_source_context_sha256']=$declineScopeDigest;$signal($service==='monitoring'?'MONITOR_THRESHOLD':'SERVICE_OPPORTUNITY',$r);}
  foreach($detail['opportunities']??$detail['flags']??$detail['actions']??[] as $r)$signal('SERVICE_OPPORTUNITY',$r);
  foreach($detail['suggestions']??[] as $r){$evidence=$r+['provider'=>$detail['provider']??null,'model'=>$detail['model']??null];if(is_array($detail['groq_import_receipt']??null))$evidence['import_receipt']=$detail['groq_import_receipt'];$signal('IMPORTED_AI_SUGGESTION',$evidence);}
  foreach($signals as $i=>$c){$generated=\AIVisiory\Audit\DiagnosticReport::recommendationsForChecks([$c],$context['url']??'',$project,$lang,$version,hash('sha256',\AIVisiory\Serialization\Json::encode([$service,$i,$c],JSON_THROW_ON_ERROR)),$now);foreach($generated as $rec){$rec=RecommendationPolicy::apply($rec,$c,$lang);
   // For imported plans the customer's severity determines the priority, even for a known HTML rule.
   if($service==='action_plan'&&$version===ActionPlanRows::VERSION){
    // A code alone supplies neither a target URL nor the HTML needed for a live edit.
    $rec['suggested_code_or_content']=null;
    $rec['priority']=$c['evidence']['priority'];
    $rec['group']=$rec['priority']==='P0'?'CRITICAL_FIXES':'LONG_TERM_IMPROVEMENTS';
   }
   if($service==='decline_detection'&&$c['code']==='SERVICE_OPPORTUNITY')$rec=DeclineRecommendations::apply($rec,$c['evidence'],$lang);$rec['url']=isset($data['html'])?($context['url']??null):null;if($c['code']==='IMPORTED_AI_SUGGESTION'){$rec['problem']=$c['evidence']['problem'];$rec['suggested_code_or_content']=$c['evidence']['suggested_content'];}$recommendations[]=$rec;}}$checks=array_merge($checks,$signals);
  foreach($recommendations as &$r)$r['service']=$definition['parent_id']??$service;unset($r);usort($recommendations,static fn($a,$b)=>strcmp($a['priority'],$b['priority'])?:strcmp($a['recommendation_id'],$b['recommendation_id']));
  if(isset($metrics["checks"],$metrics["issues"])){$metrics['checks']=count($checks);$metrics['issues']=count($recommendations);}
  $provenance=MetricContract::build($metrics,$detail,$data,$source,$analyzedAt);
  if(isset($detail['backlink_scope']))foreach(array_keys($provenance) as $name)
   $provenance[$name]['sample_scope']['backlinks']=$detail['backlink_scope'];
  if(isset($detail['link_response_analysis']))foreach(['provided_link_responses','available_link_observations','broken_observations','unresolved_link_responses'] as $metric){$provenance[$metric]['source']='USER_IMPORTED_DATA';$provenance[$metric]['sample_scope']['html_link_targets_sha256']=$detail['link_response_analysis']['targets_sha256'];$provenance[$metric]['sample_scope']['http_observed_targets_sha256']=$detail['link_response_analysis']['observed_targets_sha256'];$provenance[$metric]['period']=$detail['link_response_analysis']['period']??['kind'=>'ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD','start'=>$analyzedAt,'end'=>$analyzedAt];$provenance[$metric]['reliability']=$metrics[$metric]===null?'NOT_MEASURED':($detail['link_response_analysis']['period']===null?'SOURCE_PERIOD_NOT_PROVIDED':'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED');}
  if($service==='fix_verification'&&is_array($context['report']['result']??null)){$comparison=FixVerificationComparison::build($context['report']['result'],$data,$project,$lang,$context);$detail['metric_comparison']=$comparison['comparison'];$detail['metric_comparison_provenance']=$comparison['provenance'];}
  $billing=BillingPolicy::describe($service);
  $qualityLimits=[];
  if($service==='decline_detection')$qualityLimits[]=match($lang){
   'ru'=>'Сигналы описывают падение не менее 20% между соседними переданными наблюдениями. Отсутствие сигналов не исключает общего снижения или других проблем. Сигнал не устанавливает причину, статистически значимый тренд, качество контента или успешное исправление. Подлинность и актуальность источника не подтверждены.',
   'uk','ua'=>'Сигнали описують падіння щонайменше на 20% між сусідніми переданими спостереженнями. Відсутність сигналів не виключає загального зниження чи інших проблем. Сигнал не встановлює причину, статистично значущий тренд, якість контенту або успішне виправлення. Справжність і актуальність джерела не підтверджені.',
   default=>'Alerts describe a drop of at least 20% between adjacent supplied observations. No alerts does not rule out an overall decline or other problems. A signal does not establish its cause, a statistically significant trend, content quality or a successful fix. Source authenticity and freshness are unverified.'
  };
  if(isset($detail['link_response_analysis']))$qualityLimits[]=LinkResponses::limitation($lang);
  if($service==='monitoring'&&!empty($detail['not_measured_rules']))$qualityLimits[]=match($lang){'ru'=>'Есть непроверенные правила: для них не предоставлены показатели. Отсутствие предупреждения не означает нормальное состояние.','uk','ua'=>'Є неперевірені правила: для них не надано показників. Відсутність попередження не означає нормальний стан.',default=>'Some rules were not evaluated because their readings were not supplied. An absent alert does not establish a healthy state.'};
  if(($detail['data_quality']['recommendations_suppressed']??false)===true)$qualityLimits[]=$service==='decline_detection'?match($lang){
   'ru'=>'Данные отмечены как неполные или выборочные. Рекомендации по снижению отключены; наблюдения описывают только предоставленные данные. Отсутствие рекомендаций не означает отсутствие снижения. Полнота источника независимо не проверена.',
   'uk','ua'=>'Дані позначено як неповні або вибіркові. Рекомендації щодо зниження вимкнено; спостереження описують лише надані дані. Відсутність рекомендацій не означає відсутність зниження. Повноту джерела незалежно не перевірено.',
   default=>'Data is declared incomplete or sampled. Decline recommendations are disabled; observations describe only the supplied data. No recommendations does not mean no decline. Source completeness has not been independently verified.'}:($service==='conversion_opportunities'?match($lang){
   'ru'=>'Данные отмечены как неполные или выборочные. Рекомендации по конверсии отключены; показатели описывают только предоставленные данные. Полнота источника независимо не проверена.',
   'uk','ua'=>'Дані позначено як неповні або вибіркові. Рекомендації щодо конверсії вимкнено; показники описують лише надані дані. Повноту джерела незалежно не перевірено.',
   default=>'Data is declared incomplete or sampled. Conversion recommendations are disabled; metrics describe only the supplied data. Source completeness has not been independently verified.'}:match($lang){
   'ru'=>'Данные отмечены как неполные или выборочные. Рекомендации CTR/позиций отключены; показатели описывают только предоставленные данные. Полнота источника независимо не проверена.',
   'uk','ua'=>'Дані позначено як неповні або вибіркові. Рекомендації CTR/позицій вимкнено; показники описують лише надані дані. Повноту джерела незалежно не перевірено.',
   default=>'Data is declared incomplete or sampled. CTR/ranking recommendations are disabled; metrics describe only the supplied data. Source completeness has not been independently verified.'});
  if($importedLab!==null)$detail['pagespeed_lab']=$importedLab;
  $pageScope=$importedLab!==null||isset($data['html'])||isset($data['factor_context'])
   ||($source==='PROJECT_STORED_REPORTS'&&($context['stored_page_scope']??false)===true);
  if(in_array($service,['metadata','content'],true))$detail['input_contract_version']=HtmlServiceInput::VERSION;return ['version'=>$version,'service'=>$service,'parent_service'=>$definition['parent_id']??$service,'project_id'=>$project,'url'=>$pageScope?($context['url']??null):null,'scope'=>$pageScope?'SELECTED_SUPPLIED_PAGE':'SUPPLIED_DATASET','source'=>$source,'input_provenance'=>['origin'=>$inputOrigin??(isset($data['html'])?'USER_SUPPLIED_HTML':'USER_SUPPLIED_DATA'),'independently_verified'=>false,'fixture_is_demo'=>$source==='DEMO'],'status'=>$status,'observed_at'=>$now,'analyzed_at'=>$analyzedAt,'metric_provenance'=>$provenance,'metrics'=>$metrics,'checks'=>$checks,'recommendations'=>$recommendations,'detail'=>$detail,'billing_status'=>'NOT_BILLABLE','billing'=>$billing,'limits'=>array_merge($qualityLimits,match($lang){'ru'=>['Проверены предоставленные данные; внешние API, модель и браузер не вызывались, изменения не применялись автоматически.','Частичный результат относится к измеренной части; полный анализ, платный запуск и проверка внешнего источника ещё не завершены.'],'uk','ua'=>['Перевірено надані дані; зовнішні API, модель і браузер не викликалися, зміни не застосовувалися автоматично.','Частковий результат стосується виміряної частини; повний аналіз, платний запуск та перевірка зовнішнього джерела ще не завершені.'],default=>['Provided evidence only; no external API/model/browser called or automatic application.','PARTIAL covers measured output only; full factors, paid dispatch and external-source verification remain open.']})];
 }
}
