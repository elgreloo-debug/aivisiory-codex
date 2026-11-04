<?php
declare(strict_types=1);
namespace AIVisiory\NetworkAnalysis;
require_once __DIR__.'/../Services/LocalPageBundle.php';require_once __DIR__.'/../Crawl/UrlReference.php';
use AIVisiory\Audit\{DiagnosticReport,HttpEvidence};
use AIVisiory\Crawl\UrlReference;
use AIVisiory\Services\LocalPageBundle;
/** Server-owned capture only. Never called with a customer's submitted capture/source. */
final class CapturedPageReport {
 public static function build(array $capture,int $project,string $lang='en'):array {
  $source=$capture['source']??null;
  if(!in_array($source,['NETWORK_HTTP','CONTROLLED_HTTP_TEST'],true))throw new \InvalidArgumentException('INVALID_NETWORK_SOURCE');
  $requested=UrlReference::absolute($capture['target_url']);$page=$capture['page']['response']??null;
  if(!is_array($page))throw new \RuntimeException('PAGE_CAPTURE_FAILED');
  $final=UrlReference::absolute($page['url']);
  if(UrlReference::origin($final)!==UrlReference::origin($requested))throw new \InvalidArgumentException('CAPTURE_ORIGIN_MISMATCH');
  $headers=array_intersect_key($page['headers']??[],array_flip(['content-type','x-robots-tag','cache-control','location']));
  $http=['status'=>$page['status'],'observed_at'=>$page['fetched_at'],'headers'=>$headers];
  foreach(['ttfb_ms','response_ms'] as $k)if(isset($page[$k]))$http[$k]=$page[$k];$http=HttpEvidence::normalize($http);
  $types=$headers['content-type']??[];$mime=count($types)===1?strtolower(trim(explode(';',$types[0])[0])):'';
  $body=$page['body']??null;$html=($capture['page']['state']==='COMPLETE'&&$mime==='text/html'&&is_string($body)&&trim($body)!==''&&preg_match('//u',$body)&&!str_contains($body,"\0"))?$body:null;
  $crawl=[];$notes=[];
  foreach(['robots','sitemap'] as $kind){$chain=$capture[$kind]??null;$response=$chain['response']??null;
   if(($chain['state']??null)!=='COMPLETE'||!is_array($response)){$notes[$kind]='NOT_CAPTURED';continue;}
   $target=UrlReference::absolute($response['url']);$ct=$response['headers']['content-type']??[];$type=count($ct)===1?strtolower(trim(explode(';',$ct[0])[0])):'';
   if(UrlReference::origin($target)!==UrlReference::origin($requested)||($kind==='robots'&&(parse_url($target,PHP_URL_PATH)!=='/robots.txt'||isset(parse_url($target)['query'])))){$notes[$kind]='UNSUPPORTED_FILE_LOCATION';continue;}
   $allowed=$kind==='robots'?['text/plain']:['application/xml','text/xml','application/sitemap+xml'];
   if($response['status']>=200&&$response['status']<300&&!in_array($type,$allowed,true)){$notes[$kind]='UNSUPPORTED_CONTENT_TYPE';continue;}
   if(!is_string($response['body']??null)||!preg_match('//u',$response['body'])){$notes[$kind]='UNSUPPORTED_ENCODING';continue;}
   $crawl[$kind]=['url'=>$target,'status'=>$response['status'],'observed_at'=>$response['fetched_at'],'body'=>$response['body']];
  }
  $crawl['redirects']=['observed_at'=>$http['observed_at'],'hops'=>$capture['page']['hops']];
  $diag=DiagnosticReport::build($html,$final,$project,$lang,$http,$crawl,$requested);
  $version=$source==='NETWORK_HTTP'?DiagnosticReport::NETWORK_VERSION:DiagnosticReport::CONTROLLED_VERSION;
  $diag['version']=$version;$diag['source']=$source;$diag['captured_at']=$http['observed_at'];
  $diag['capture_notes']=$notes;$diag['html_state']=$html!==null?'FETCHED_STATIC_HTML':'NOT_ANALYZED';
  foreach($diag['checks'] as &$check)$check['source']=$source;unset($check);
  foreach($diag['recommendations'] as &$rec){$rec['data_source']=$source;$rec['analysis_version']=$version;if($rec['evidence']['type']==='SUPPLIED_MARKUP_OBSERVATION')$rec['evidence']['observed_at']=$http['observed_at'];$rec['evidence']['type']=$source==='NETWORK_HTTP'?'NETWORK_RESPONSE_OBSERVATION':'CONTROLLED_TEST_OBSERVATION';$rec['confidence']['data_quality']=$source==='NETWORK_HTTP'?'SERVER_CAPTURE_NOT_RENDERED':'CONTROLLED_TEST_ONLY';$rec['priority_inputs']['data_quality']=$source;$rec['recommendation_id']=substr(hash('sha256',$version.'|'.$rec['recommendation_id']),0,32);}unset($rec);
  foreach($diag['http_metric_provenance'] as &$metric){$metric['source']=$source;$metric['reliability']=$source==='NETWORK_HTTP'?'SERVER_CAPTURE_NOT_RENDERED':'CONTROLLED_TEST_ONLY';}unset($metric);
  $base=$html!==null?LocalPageBundle::run(['url'=>$final,'html'=>$html,'decorative_alt_allowed'=>true]):['service'=>'page_bundle','metrics'=>[],'limits'=>['HTML_NOT_ANALYZED']];
  $result=LocalPageBundle::withDiagnostics($base,$diag);
  $result['source']=$source;$result['status']='SERVER_CAPTURE_ANALYZED';$result['execution_kind']='BOUNDED_HTTP_CAPTURE';$result['billing_status']='OPERATOR_DIAGNOSTIC_NOT_CUSTOMER_OPERATION';$result['requested_url']=$requested;$result['url']=$final;
  $result['capture_summary']=['page_state'=>$capture['page']['state'],'html_state'=>$diag['html_state'],'errors'=>$capture['errors']??[],'notes'=>$notes,'scope'=>'One page, robots.txt and one sitemap; no link crawl, JS execution or index verification'];
  foreach($result['metric_provenance'] as &$metric){$metric['source']=$source;$metric['reliability']=$source==='NETWORK_HTTP'?'SERVER_CAPTURE_NOT_RENDERED':'CONTROLLED_TEST_ONLY';$metric['period']['start']=$http['observed_at'];$metric['period']['end']=$http['observed_at'];$metric['analysis_version']=$version;}unset($metric);
  return $result;
 }
}
