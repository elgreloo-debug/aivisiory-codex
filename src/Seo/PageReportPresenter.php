<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Deterministic actionable view of observed page findings. No external SEO claims. */
final class PageReportPresenter {
 private const PRIORITY=['http_status'=>'critical','title'=>'high','h1'=>'high','canonical'=>'high','meta_description'=>'medium','image_alt'=>'medium','html_lang'=>'medium','viewport'=>'medium'];
 public static function build(array $report):array {
  if(!in_array($report['source']??null,['LIVE_HTML','HTTP_STATUS_ONLY'],true)||!is_array($report['checks']??null))throw new \InvalidArgumentException('INVALID_REPORT');
  $findings=[];$seen=[];$issuesSeen=[];
  foreach($report['checks'] as $check){
   if(!is_array($check)||!is_string($check['id']??null)||!array_key_exists($check['id'],self::PRIORITY)||isset($seen[$check['id']])||!in_array($check['status']??null,['PASS','ISSUE'],true))throw new \InvalidArgumentException('INVALID_CHECK');
   $seen[$check['id']]=true;
   if($check['status']!=='ISSUE')continue;
   $issuesSeen[$check['id']]=true;
   $id=$check['id'];$findings[]=self::item($id,self::PRIORITY[$id],(string)($check['evidence']??''),(string)($check['recommendation']??''),$report['source']==='HTTP_STATUS_ONLY'?'HTTP_CAPTURE':'HTML_CHECK');
  }
  $signals=$report['html_signals']??null;
  if(is_array($signals)){
   if(($signals['noindex_meta_detected']??false)===true)$findings[]=self::item('robots_noindex','critical','В HTML обнаружена директива noindex.','Проверьте, намеренно ли страница закрыта от индексации; дополнительно проверьте HTTP X-Robots-Tag.','HTML_META');
   if(count($signals['canonical_links']??[])>1&&!isset($issuesSeen['canonical']))$findings[]=self::item('multiple_canonicals','high','Обнаружено несколько canonical-ссылок.','Оставьте одну согласованную canonical-ссылку.','HTML_LINK');
   if(($signals['images']['missing_alt_attribute']??0)>0&&!isset($issuesSeen['image_alt']))$findings[]=self::item('missing_image_alt','medium','Есть изображения без атрибута alt.','Добавьте alt: содержательный для информативных изображений, пустой для декоративных.','HTML_IMG');
   if(($signals['headings']['h1']??0)>1&&!isset($issuesSeen['h1']))$findings[]=self::item('multiple_h1','medium','На странице несколько H1.','Проверьте иерархию заголовков и смысловую структуру страницы.','HTML_HEADING');
   $invalid=$signals['structured_data']['invalid_json']??0;
   if(is_int($invalid)&&$invalid>0)$findings[]=self::item('structured_data_json','medium','Невалидных блоков JSON-LD: '.$invalid,'Исправьте синтаксис JSON-LD и проверьте разметку валидатором.','HTML_JSON_LD');
  }
  // v372: surface actionable canonical factor evidence in the SAME report as page checks.
  // Never convert NOT_MEASURED or generic manual-review placeholders into confirmed defects.
  $canonical=$report['canonical_factor_report']??null;
  if(is_array($canonical)&&is_array($canonical['factors']??null)){
   $factorPriorities=['A03'=>'critical','A19'=>'medium','A24'=>'medium','A27'=>'low','A28'=>'medium','A29'=>'high','B04'=>'medium','B15'=>'low','B16'=>'medium','B19'=>'medium','B20'=>'high','B26'=>'medium','B27'=>'medium','C07'=>'medium','C11'=>'low','C19'=>'low','D05'=>'low','E01'=>'medium','G09'=>'medium','G14'=>'low','G16'=>'low','G18'=>'low','G27'=>'medium','G30'=>'medium','H16'=>'medium','I05'=>'medium','I06'=>'medium'];
   $already=['A03'=>'robots_noindex','A24'=>'structured_data_json'];
   $factorActionSignatures=[];
   foreach($factorPriorities as $id=>$priority){
    $factor=$canonical['factors'][$id]??null;
    if(!is_array($factor)||($factor['status']??null)!=='NEEDS_REVIEW')continue;
    $action=$factor['recommendation']??null;
    if(!is_array($action)||($action['type']??null)!=='EVIDENCE_BASED_REVIEW'||!is_string($action['text']??null)||trim($action['text'])==='')continue;
    if(isset($already[$id])){
     $duplicate=false;foreach($findings as $existing){if(($existing['id']??null)===$already[$id]){$duplicate=true;break;}}
     if($duplicate)continue;
    }
    $trigger=$action['trigger']??null;
    if(!is_array($trigger)||!is_string($trigger['field']??null)||!array_key_exists('count',$trigger))continue;
    $value=$trigger['count'];
    if(!is_scalar($value)||is_float($value))continue;
    $signature=hash('sha256',$action['text'].'|'.$trigger['field'].'|'.(is_bool($value)?($value?'1':'0'):(string)$value));
    if(isset($factorActionSignatures[$signature]))continue;
    $factorActionSignatures[$signature]=true;
    $evidence='Factor '.$id.': '.$trigger['field'].'='.($value===true?'true':($value===false?'false':(string)$value)).'.';
    $findings[]=self::item('factor_'.$id,$priority,$evidence,$action['text'],'CANONICAL_FACTOR_HTML');
   }
  }
  $order=['critical'=>0,'high'=>1,'medium'=>2,'low'=>3];usort($findings,static fn($a,$b)=>($order[$a['priority']]<=>$order[$b['priority']])?:strcmp($a['id'],$b['id']));
  $counts=['critical'=>0,'high'=>0,'medium'=>0,'low'=>0];foreach($findings as $item)$counts[$item['priority']]++;
  $plan=[];
  foreach($findings as $index=>$finding){
   $plan[]=['step'=>$index+1,'finding_id'=>$finding['id'],'priority'=>$finding['priority'],
    'action'=>$finding['recommendation'],'evidence'=>$finding['evidence'],
    'verification'=>self::verification($finding['id']),
    'status'=>'NOT_STARTED','origin'=>$report['source']==='HTTP_STATUS_ONLY'?'HTTP_CAPTURE':'DETERMINISTIC_HTML'];
  }
  return ['status'=>'READY','findings'=>$findings,'priorities'=>$counts,'next_action'=>$findings[0]['recommendation']??null,
   'action_plan'=>$plan,'completion'=>['total'=>count($plan),'completed'=>0,'remaining'=>count($plan)],
   'limitations'=>$report['source']==='HTTP_STATUS_ONLY'?['HTTP status only. No page content or indexing was assessed.']:['Recommendations are based only on observed HTML; indexing, rankings, traffic, and broken links were not independently verified.']];
 }
 private static function verification(string $id):string {
  return match($id){
   'http_status'=>'Repeat the HTTP request and verify an intended successful status.',
   'robots_noindex'=>'Re-fetch HTML and inspect robots meta and X-Robots-Tag separately.',
   'title'=>'Re-fetch the page and verify its title element.',
   'h1','multiple_h1'=>'Re-fetch the page and inspect H1 structure.',
   'canonical','multiple_canonicals'=>'Re-fetch HTML and verify exactly one intended canonical URL.',
   'meta_description'=>'Re-fetch HTML and inspect meta description.',
   'image_alt','missing_image_alt'=>'Re-fetch HTML and review image alt attributes.',
   'html_lang'=>'Re-fetch HTML and inspect the html lang attribute.',
   'viewport'=>'Re-fetch HTML and inspect the viewport meta element.',
   'structured_data_json'=>'Parse each JSON-LD block again and check for syntax errors.',
   'factor_A27'=>'Review the supplied page link references and separately fetch selected destinations before making a crawlability claim.',
   'factor_A28','factor_G27','factor_H16','factor_I05'=>'Repeat with rendered keyboard and screen-reader checks; verify all visible controls and non-text content.',
   'factor_A29'=>'Review HTTP resource/form references and separately inspect response headers and server security configuration.',
   'factor_B15'=>'Review image filename suggestions in context and recheck the supplied page after any change.',
   'factor_C07'=>'Inspect the rendered page with a browser performance trace before changing script or stylesheet loading.',
   'factor_C11'=>'Verify actual image media type and visual quality after any format conversion.',
   'factor_C19'=>'Review each third-party script dependency and confirm it is required and approved.',
   'factor_G30'=>'Re-run structural parsing and validate schema semantics separately for the declared type.',
   'factor_I06'=>'Repeat the form task with keyboard navigation, labels, validation errors and successful submission.',
   'factor_E01'=>'Rebuild the authorized project-page graph with the same explicit root and compare depth, reachability and internal links.',
   'factor_A19'=>'Review the selected-page sample and add a relevant internal link if appropriate; then rebuild the same authorized sample. A zero count applies only to supplied pages, not the whole site.',
   'factor_B26'=>'Review query-level GSC evidence and search intent for the overlapping pages before changing targeting.',
   'factor_B27'=>'Validate keyword relevance and demand; rerun the supplied competitor comparison after content changes.',
   default=>'Re-run the corresponding evidence check after making the change.'
  };
 }
 private static function item(string $id,string $priority,string $evidence,string $recommendation,string $source):array{return ['id'=>$id,'priority'=>$priority,'evidence'=>$evidence,'recommendation'=>$recommendation,'evidence_source'=>$source,'action_status'=>'SUGGESTED'];}
}
