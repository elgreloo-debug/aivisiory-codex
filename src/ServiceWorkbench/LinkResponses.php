<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';
require_once __DIR__.'/../Seo/HtmlEvidenceInput.php';
use AIVisiory\Crawl\UrlReference;
/** Classify supplied HTTP observations only. No requests, redirect following or live validation. */
final class LinkResponses {
 public const VERSION='service-workbench-20261231-link-999';
 public static function limitation(string $lang):string {return match($lang){
  'ru'=>'Только предоставленные HTTP-наблюдения (USER_IMPORTED_DATA): подлинность и актуальность не проверены.404/410 означают отсутствие цели в этом наблюдении; ограничения доступа,429, ошибки сервера и неподтверждённые редиректы не доказывают битую или исправную ссылку. Отсутствующие ответы остаются неизвестными. Статус2xx не подтверждает содержимое, фрагмент, отсутствие soft404 или здоровье ссылок всего сайта.',
  'uk','ua'=>'Лише надані HTTP-спостереження (USER_IMPORTED_DATA): справжність та актуальність не перевірено.404/410 означають відсутність цілі в цьому спостереженні; обмеження доступу,429, помилки сервера та непідтверджені редиректи не доводять битого чи справного посилання. Відсутні відповіді залишаються невідомими. Статус2xx не підтверджує вміст, фрагмент, відсутність soft404 чи стан посилань усього сайту.',
  default=>'Supplied HTTP observations (USER_IMPORTED_DATA) only; authenticity and freshness are unverified.404/410 indicate a missing target in this observation; access restrictions,429, server errors and unverified redirects do not prove a broken or healthy link. Missing responses remain unknown.2xx does not establish content, fragment validity, soft404 absence or site-wide link health.'};}
 public static function analyze(string $html,string $url,mixed $input):array {
  \AIVisiory\Seo\HtmlEvidenceInput::validate($html,$url);$url=Input::url($url);$rows=Input::rows($input,200,true);
  $doc=new \DOMDocument();$prior=libxml_use_internal_errors(true);try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
  $xp=new \DOMXPath($doc);$base=$url;$baseNode=$xp->query('//base[@href]')->item(0);
  if($baseNode!==null)try{$base=UrlReference::resolve($url,trim($baseNode->getAttribute('href')));}catch(\InvalidArgumentException $e){throw new \InvalidArgumentException('INVALID_LINK_BASE');}
  // Count a[href] in DOM order, including fragment links, so the position can be reproduced.
  // Keep the raw href, anchor text and fragments out of persisted location evidence.
  $targets=[];$position=0;
  foreach($xp->query('//a[@href]') as $a){
   ++$position;
   $ref=trim($a->getAttribute('href'));
   if($ref===''||str_starts_with($ref,'#'))continue;
   try{$target=UrlReference::resolve($base,$ref);}catch(\InvalidArgumentException $e){continue;}
   $targets[$target]??=[
    'first_link_position'=>$position,
    'first_path_relative'=>!preg_match('~^(?:[a-z][a-z0-9+.-]*:|/|\?)~i',$ref),
    'link_occurrences'=>0,
   ];
   ++$targets[$target]['link_occurrences'];
  }
  $seen=[];$observations=[];$broken=[];$times=[];$available=0;$unresolved=0;
  foreach($rows as $row){
   $target=Input::url($row['url']??null);if(!isset($targets[$target])||isset($seen[$target]))throw new \InvalidArgumentException('UNLINKED_OR_DUPLICATE_RESPONSE');$seen[$target]=true;
   // Some external sites return non-standard 999. Preserve the observation without
   // calling the page broken or discarding the other HTTP results in this batch.
   $status=($row['status']??null)===999?999:Input::integer($row['status']??null,100,599);$at=Input::stamp($row['observed_at']??null);$times[]=$at;
   $classification=match(true){$status===999=>'HTTP_UNRESOLVED',$status>=200&&$status<300=>'AVAILABLE',in_array($status,[404,410],true)=>'NOT_FOUND',in_array($status,[401,403,407],true)=>'ACCESS_RESTRICTED',$status===429=>'RATE_LIMITED',$status>=500=>'SERVER_ERROR',$status>=300&&$status<400&&$status!==304=>'REDIRECT_UNVERIFIED',default=>'HTTP_UNRESOLVED'};
   $item=['url'=>$target,'status'=>$status,'observed_at'=>$at,'classification'=>$classification,'internal'=>UrlReference::origin($target)===UrlReference::origin($url)];$observations[]=$item;
   if($classification==='NOT_FOUND')$broken[]=$item+$targets[$target];elseif($classification==='AVAILABLE')$available++;else $unresolved++;
  }
  $keys=array_keys($targets);sort($keys,SORT_STRING);$observedTargets=array_keys($seen);sort($observedTargets,SORT_STRING);sort($times,SORT_STRING);
  $internalTargets=count(array_filter($keys,static fn($target)=>UrlReference::origin($target)===UrlReference::origin($url)));$internalResponses=count(array_filter($observations,static fn($row)=>$row['internal']));
  $count=$available+count($broken);
  return ['version'=>self::VERSION,'source'=>'USER_IMPORTED_DATA','html_sha256'=>hash('sha256',$html),'page_url'=>$url,'effective_base_url'=>$base,'targets_sha256'=>hash('sha256',json_encode($keys,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),'observed_targets_sha256'=>hash('sha256',json_encode($observedTargets,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),'observations_sha256'=>hash('sha256',json_encode($observations,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),'internal_linked_targets'=>$internalTargets,'internal_unmeasured_links'=>$internalTargets-$internalResponses,'linked_targets'=>count($targets),'provided_link_responses'=>count($rows),'available_link_observations'=>$available,'broken_observations'=>$count>0?count($broken):null,'unresolved_link_responses'=>$unresolved,'unmeasured_links'=>count(array_diff_key($targets,$seen)),'observations'=>$observations,'broken_links'=>$broken,'period'=>$times?['kind'=>'SUPPLIED_OBSERVATION_RANGE','start'=>$times[0],'end'=>$times[array_key_last($times)]]:null,'limitation'=>self::limitation('en')];
 }
}
