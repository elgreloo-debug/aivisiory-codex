<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/GrowthPresentation.php';require_once __DIR__.'/ReportLocale.php';
require_once __DIR__.'/ComparisonPresentation.php';
require_once __DIR__.'/DeclineContentContext.php';
require_once __DIR__.'/DeclinePdfSections.php';require_once __DIR__.'/PdfPagination.php';require_once __DIR__.'/RecommendationValueText.php';require_once __DIR__.'/PdfBudget.php';require_once __DIR__.'/SupplementalEvidence.php';require_once __DIR__.'/PdfUnicodeFont.php';
require_once __DIR__.'/../Seo/FactorPresentation.php';require_once __DIR__.'/Catalog.php';require_once __DIR__.'/PdfText.php';require_once __DIR__.'/MetricText.php';require_once __DIR__.'/Text.php';require_once __DIR__.'/ReportComparison.php';
/** Small PHP-only Unicode summary exporter. No HTML execution, remote fonts or PDF actions. */
final class Pdf {
 private const DATED_FINDING_CONTEXT=8;
 public static function render(array $saved,string $lang='en',?array $receipt=null):string {
  $font=(string)file_get_contents(__DIR__.'/../../resources/fonts/DejaVuSans.ttf');$pdfFont=new PdfUnicodeFont($font);
  if(($saved['result']['service']??null)==='reports'&&isset($saved['result']['detail']['report']['result']))$saved=$saved['result']['detail']['report'];
  // Keep the stored reason code unchanged, but render a human explanation in
  // the PDF. This mirrors the HTML workbench and keeps exports understandable.
  if(is_array($saved['result']['detail']['metric_comparison']['not_measured']??null))foreach($saved['result']['detail']['metric_comparison']['not_measured'] as &$missing)if(is_array($missing))$missing['reason']=ReportComparison::reasonText((string)($missing['reason']??'NOT_MEASURED'),$lang);unset($missing);
  $r=GrowthPresentation::localize(GroqExecutionPresentation::limits(ReportLocale::result($saved['result'],$lang),$lang),$lang);$labels=match($lang){'ru'=>['Отчёт сервиса','Рекомендации','Данные','Источник','Страница'],'uk','ua'=>['Звіт сервісу','Рекомендації','Дані','Джерело','Сторінка'],default=>['Service report','Recommendations','Metrics','Source','Page']};$definition=Catalog::get($r['service']);$name=$definition['title_'.($lang==='ua'?'uk':$lang)]??$definition['title_ru']??$r['service'];
  $checkStarts=[];$raw=[$labels[0].' #'.$saved['id'],$name,$saved['created_at'],$labels[3].': '.PdfText::source($r['source'],$lang),($lang==='ru'?'Состояние: ':($lang==='uk'||$lang==='ua'?'Стан: ':'Status: ')).\AIVisiory\ServiceWorkbench\Text::state($r['status'],\AIVisiory\ServiceWorkbench\Text::get($lang))];if($receipt!==null){
   $label=match($lang){'ru'=>'Операция','uk','ua'=>'Операція',default=>'Transaction'};
   $raw[]=($receipt['demo']?'DEMO':'USD').' · '.$label.' #'.$receipt['id'].' · USD '.number_format($receipt['cents']/100,2,'.','');
  }elseif(is_array($r['billing']??null)&&!GroqExecutionPresentation::has($r))$raw[]=match($lang){'ru'=>'Оплата не активирована; этот отчёт не списывает средства','uk','ua'=>'Оплату не активовано; цей звіт не списує кошти',default=>'Billing is inactive; this report does not charge funds'};if($r['url'])$raw[]=$r['url'];if(isset($r['detail']['pagespeed_lab']['summary']))$raw[]=$r['detail']['pagespeed_lab']['summary'];$raw[]='';$raw[]=$labels[2];
  if(empty($r['metric_provenance']))$raw[]=match($lang){
   'ru'=>'В этом отчёте нет отдельных числовых показателей.',
   'uk','ua'=>'У цьому звіті немає окремих числових показників.',
   default=>'This report has no separate numeric metrics.'
  };
  $mt=MetricText::labels($lang)+PdfEvidenceLabels::labels($lang);
  $metrics=$r['metric_provenance'];
  $period=reset($metrics)['period']??null;
  $shared=$r['service']==='backlinks'&&count($metrics)>1&&isset($period['start'],$period['end']);
  foreach($metrics as $metric)if(($metric['period']??null)!==$period)$shared=false;
  if($shared){
   $same=$period['start']===$period['end'];
   $label=match($lang){
    'ru'=>$same?'Время наблюдения':'Период наблюдений',
    'uk','ua'=>$same?'Час спостереження':'Період спостережень',
    default=>$same?'Observation time':'Observation period'
   };
   $raw[]=$label.': '.($same?$period['start']:MetricText::period(reset($metrics),$mt));
  }
  foreach($metrics as $k=>$m){
   $raw[]=($k==='ctr'?'CTR':MetricText::name($k,$mt)).': '.PdfText::metric($k,$m,$lang);
   if(!$shared)$raw[]='  '.MetricText::period($m,$mt);
  }
$serviceText=Text::get($lang);$alignment=$r['detail']['query_alignment']??null;if(is_array($alignment)&&is_array($alignment['fields']??null)){$raw[]='';$raw[]=$serviceText['query_evidence'];$raw[]=$serviceText['query_terms_label'].': '.implode(', ',array_filter($alignment['terms']??[],'is_string'));foreach(['title'=>'title_field','description'=>'description_field','h1'=>'h1_field','body'=>'body_field'] as $field=>$label){$row=$alignment['fields'][$field]??null;if(!is_array($row))continue;$coverage=is_numeric($row['coverage_percent']??null)?max(0,min(100,(int)$row['coverage_percent'])).'%':'—';$raw[]=$serviceText[$label].' — '.$serviceText['coverage'].': '.$coverage;$raw[]='  '.$serviceText['matched_terms'].': '.implode(', ',array_filter($row['matched_terms']??[],'is_string'));$raw[]='  '.$serviceText['missing_terms'].': '.implode(', ',array_filter($row['missing_terms']??[],'is_string'));}$raw[]=$serviceText['exact_token_limit'];}$rank=$r['detail']??[];if(($r['service']??null)==='rank_tracking'&&isset($rank['observations'])&&is_array($rank['observations'])){$serpLabels=match($lang){'ru'=>['Снимок SERP из импорта','Подпись источника','Позиция'], 'uk','ua'=>['Імпортований знімок SERP','Мітка джерела','Позиція'],default=>['Imported SERP snapshot','Source label','Position']};$raw[]='';array_push($raw,...PdfText::rankLines($rank,$serpLabels,$lang));}
  $sections=SupplementalEvidence::sections($r['service']??'',$r['detail']??[],$lang);
  if($verification=VerificationSummary::build($r,$lang))$sections=array_merge(VerificationSummary::sections($verification),$sections);
  if($r['service']==='backlinks'&&!$r['recommendations']&&ImportedNextChecks::sections('backlinks',$r['detail']['dataset_factor_observations']??[],$lang)){
   $raw[]='';$raw[]=$labels[1];
  }
  foreach($sections as $section){
   $raw[]='';
   if(!empty($section["lines"]))$checkStarts[count($raw)]=1;
   $raw[]=$section['title'];foreach($section['lines'] as $line)$raw[]=$line;}$comparison=$r['detail']['metric_comparison']??null;if(is_array($comparison)){$comparisonLabels=match($lang){'ru'=>['Сравнение с базовым отчётом','Статус','Изменение','Не измерено'], 'uk','ua'=>['Порівняння з базовим звітом','Стан','Зміна','Не виміряно'],default=>['Baseline comparison','Status','Change','Not measured']};$raw[]='';$raw[]=$comparisonLabels[0];$raw[]=$comparisonLabels[1].': '.ComparisonPresentation::state((string)($comparison['status']??'INCOMPARABLE'),$lang);if(is_string($comparison['reason']??null)&&$comparison['reason']!=='')$raw[]=ReportComparison::reasonText($comparison['reason'],$lang);foreach(($comparison['changes']??[]) as $change){if(!is_array($change))continue;$raw[]=$comparisonLabels[2].': '.ComparisonPresentation::measurement($change,$lang);}foreach(($comparison['not_measured']??[]) as $missing)if(is_array($missing))$raw[]=$comparisonLabels[3].': '.ComparisonPresentation::missing($missing,$lang);foreach(($comparison['limitations']??[]) as $limit)$raw[]=ComparisonPresentation::limitation((string)$limit,$lang);}if(DeclinePdfSections::supports($r)){foreach(DeclinePdfSections::lines($r,$lang) as $line){if(preg_match('/^\d+\. \d{4}-\d{2}-\d{2} → /u',$line))$checkStarts[count($raw)]=self::DATED_FINDING_CONTEXT;$raw[]=$line;}}else{
  $compact=in_array($r["service"],["page_seo","technical_seo","metadata","content","mobile","images","schema","internal_links","indexability"],true);
  $checks=[];$sources=[];$tips=[];
  foreach(($r['checks']??[]) as $check){
   if(!is_array($check))continue;
   $check=\AIVisiory\Seo\FactorPresentation::check($check,$lang);
   $checks[]=$check;
   $when=$check['observed_at']??$r['observed_at']??null;
   $sources[]=isset($check['source'])||isset($check['observed_at'])
    ?$serviceText['source'].': '.PdfText::source($check['source']??$r['source']??'—',$lang).($when?' · '.$when:''):null;
   if($compact&&isset($check['code'])&&preg_match('/^[A-P][0-9]{2}$/D',$check['code'])&&isset($check['recommendation'])&&!isset($check['recommended_fix'])){
    $tips[$check['recommendation']][]=$check['code'];
   }
  }
  if($checks){$raw[]='';$raw[]=$serviceText['evidence'];}
  $common=$compact&&count($sources)>1&&!in_array(null,$sources,true)&&count(array_unique($sources))===1;
  if($common)$raw[]=$sources[0];
  foreach($tips as $tip=>$ids)if(count($ids)>1)$raw[]=$serviceText['recommendation_label'].' ('.implode(', ',$ids).'): '.$tip;
  $hasInlineAdvice=false;
  foreach($checks as $index=>$check){
   $caption=PdfText::checkTitle($check['code']??$check['id']??$serviceText['finding'],$lang);
   if(isset($check['evidence']['capture_sha256']))$caption.=' · '.\AIVisiory\Seo\PageElements::texts($lang)['name_'.$check['code']];
   $checkStarts[count($raw)]=3;$raw[]=$caption.' — '.$serviceText['status_label'].': '.(str_starts_with($check['code']??'','A01 · HTTP ')?$check['display_status']:PdfText::state($check['status']??'NOT_MEASURED',$lang)).(($check['severity']??'—')==='—'||preg_match('/^[A-P][0-9]{2}$/D',$check['code']??'')?'':' — '.$serviceText['severity'].': '.PdfText::state($check['severity']??'—',$lang));
   if(!$common&&$sources[$index]!==null)$raw[]=$sources[$index];
   if(isset($check['evidence'])&&is_array($check['evidence'])){
    $lines=PdfText::evidence($check['evidence'],$lang,$r['service']==='backlinks');
    if($compact)$lines=self::compactFields($lines);
    foreach($lines as $line)$raw[]=$line;
   }
   $advice=$check['recommended_fix']??$check['recommendation']??null;
   if(is_string($advice)&&trim($advice)!=='')$hasInlineAdvice=true;
   $sharedTip=!isset($check['recommended_fix'])&&isset($tips[$advice])&&count($tips[$advice])>1&&in_array($check['code']??null,$tips[$advice],true);
   if($advice!==null&&!$sharedTip)$raw[]=$serviceText['recommendation_label'].': '.$advice;
   if(is_string($check['limitation']??null)&&$check['limitation']!=='')$raw[]=$serviceText['limitation'].': '.$check['limitation'];
  }
if(!empty($r['detail']['allocations'])&&is_array($r['detail']['allocations'])){$raw[]='';$raw[]=$mt['allocation_breakdown'];$model=$r['detail']['model']??'';$raw[]=$mt['attribution_model'].': '.($mt[$model]??$model);foreach($r['detail']['allocations'] as $allocation){$raw[]=$mt['url'].': '.$allocation['url'];$raw[]=$mt['channel'].': '.$allocation['channel'];$raw[]=$mt['attributed_revenue'].': '.$allocation['revenue_cents'].' '.$mt['minor_currency_units'].' '.($r['detail']['currency']??'');}}$raw[]='';if($r["recommendations"]||(!$hasInlineAdvice&&$r["service"]!=="backlinks"))$raw[]=$labels[1];foreach($r['recommendations'] as $rec){$raw[]=$rec['priority'].' - '.$rec['problem'];$raw[]=$rec['recommended_fix'];$recLabels=Text::recommendationLabels($lang);$contract=['business_impact'=>'impact','estimated_effort'=>'effort','confidence'=>'confidence','verification_method'=>'verification','current_status'=>'status','created_at'=>'created','updated_at'=>'updated','analysis_version'=>'version','data_source'=>'source'];foreach($contract as $field=>$label)if(isset($rec[$field]))$raw[]=$recLabels[$label].': '.RecommendationValueText::value($rec,$label,$rec[$field],$lang,true);if(isset($rec['priority_inputs']['dependencies']))$raw[]=$recLabels['dependencies'].': '.RecommendationValueText::value($rec,'dependencies',$rec['priority_inputs']['dependencies'],$lang,true);$cost=$rec['priority_inputs']['estimated_cost']??$rec['cost_basis']??null;if($cost!==null)$raw[]=$recLabels['cost'].': '.RecommendationValueText::value($rec,'cost',$cost,$lang,true);foreach($rec['implementation_steps'] as $i=>$step)$raw[]=($i+1).'. '.$step;if($rec['suggested_code_or_content']!==null)$raw[]=$rec['suggested_code_or_content'];$raw[]='';}if(!$hasInlineAdvice&&!$r['recommendations']&&$r["service"]!=="backlinks")$raw[]=match($lang){'ru'=>'По измеренным данным рекомендации не сформированы.','uk','ua'=>'За виміряними даними рекомендації не сформовані.',default=>'No recommendation was generated from the measured evidence.'};foreach($r['limits'] as $limit)$raw[]=$limit;}
  if(($r['service']??null)==='decline_detection'&&isset($r['detail']['content_context'])){
   $context=DeclineContentContext::lines($r['detail']['content_context'],$lang);
   array_splice($raw,4,0,$context);
   // Keep observation dates with their explanation after inserting source details.
   $shifted=[];
   foreach($checkStarts as $index=>$flag)$shifted[$index>=4?$index+count($context):$index]=$flag;
   $checkStarts=$shifted;
  }
  $headingTexts=[$labels[2],$labels[1],$serviceText['evidence'],$serviceText['query_evidence'],$mt['ai_observations'],$mt['trend_summary'],$mt['allocation_breakdown']];
  $headingTexts=array_merge($headingTexts,array_slice(DeclinePdfSections::headings($lang),0,2),[DeclinePdfSections::observationsHeading($lang)]);
  return self::document($font,$pdfFont,$raw,$headingTexts,$checkStarts,$labels,$lang,$r,$saved,$name);
 }
 /** Pack adjacent short measurements only. Leave long text, citations and URLs intact. */
 private static function compactFields(array $lines):array {
  $out=[];
  foreach($lines as $line){
   $last=array_key_last($out);
   if($last!==null&&!str_contains($line,"\n")&&!str_contains($out[$last],"\n")
     &&mb_strlen($out[$last])+mb_strlen($line)<=76&&!str_contains($line,'://')&&!str_contains($out[$last],'://')){
    $out[$last].='   ·   '.$line;
   }else $out[]=$line;
  }
  return $out;
 }
 public static function a01(array $view,int $id,string $lang):string {
  $font=(string)file_get_contents(__DIR__.'/../../resources/fonts/DejaVuSans.ttf');
  $page=match($lang){'ru'=>'Страница','uk','ua'=>'Сторінка',default=>'Page'};
  $title=$view['title'];
  return self::document($font,new PdfUnicodeFont($font),array_merge([$title.' #'.$id],$view['lines']),
   [],[],[$title,'','','',$page],$lang,['service'=>'page_seo'],['id'=>$id],'AIVisiory');
 }
 private static function document(string $font,PdfUnicodeFont $pdfFont,array $raw,array $headingTexts,array $checkStarts,array $labels,string $lang,array $r,array $saved,string $name):string {
  $prepare=static fn(string $text):string=>str_replace(["\r\n","\r","\t"],["\n","\n"," "],preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',' ',$text));
  foreach($raw as $text)foreach(explode("\n",$prepare((string)$text)) as $part)$pdfFont->registerText($part);
  $missing=$pdfFont->missingCodepoints();
  if($missing){$raw[]='';$raw[]=match($lang){'ru'=>'Некоторые символы отсутствуют во встроенном шрифте и показаны знаком замены. Исходный Unicode сохраняется при копировании текста.','uk','ua'=>'Деякі символи відсутні у вбудованому шрифті та показані знаком заміни. Початковий Unicode зберігається під час копіювання тексту.',default=>'Some characters are unavailable in the embedded font and use a replacement glyph. Original Unicode is preserved when copying text.'};$raw[]='Unicode: '.implode(', ',array_map(static fn($cp)=>sprintf('U+%04X',$cp),array_slice($missing,0,32))).(count($missing)>32?' … ('.count($missing).')':'');}
  $groupRoles=[];
  $lines=[];$lineGroups=[];$keep=[];$group=-1;foreach($raw as $rawIndex=>$text){$text=$prepare((string)$text);foreach(explode("\n",$text) as $part){$group++;$groupRoles[$group]=$group===0?'H1':(in_array(trim($part),$headingTexts,true)?'H2':'P');
  // Keep the date, source, both values and the change together in decline reports.
  $kind=$checkStarts[$rawIndex]??null;
  if($kind===1)$groupRoles[$group]='H2';
  if($kind===3||$kind===self::DATED_FINDING_CONTEXT)$groupRoles[$group]='H3';
  if($kind!==null)$keep[$group]=match($kind){1=>1,self::DATED_FINDING_CONTEXT=>self::DATED_FINDING_CONTEXT,default=>2};
  elseif($groupRoles[$group]!=='P')$keep[$group]=1;
  elseif(trim($part)!=="")$keep[$group]=0;

  $line='';$measure=0;foreach(preg_split('//u',$part,-1,PREG_SPLIT_NO_EMPTY) as $ch){$cp=mb_ord($ch,'UTF-8');$w=$pdfFont->width($cp)*10/1000;if($measure+$w>495&&$line!==''){$cut=mb_strrpos($line,' ',0,'UTF-8');if($cut!==false&&$cut>0){$lines[]=mb_substr($line,0,$cut,'UTF-8');$lineGroups[]=$group;$line=mb_substr($line,$cut+1,null,'UTF-8');$measure=0;foreach(preg_split('//u',$line,-1,PREG_SPLIT_NO_EMPTY) as $lc)$measure+=$pdfFont->width(mb_ord($lc,'UTF-8'))*10/1000;}else{$lines[]=$line;$lineGroups[]=$group;$line='';$measure=0;}}$line.=$ch;$measure+=$w;}$lines[]=$line;$lineGroups[]=$group;}}PdfBudget::assertFits($r,count($lines));
  [$pages,$pageGroups]=PdfPagination::split($lines,$lineGroups,$keep);$objs=[];$put=static function(string $v)use(&$objs):int{$objs[]=$v;return count($objs);};$stream=static fn(string $s,string $extra='')=>'<< /Length '.strlen($s).' '.$extra.' >>' ."\nstream\n".$s."\nendstream";
  $catalog=$put('');$pageTree=$put('');$fontFile=$put($stream(gzcompress($font),'/Filter /FlateDecode /Length1 '.strlen($font)));$descriptor=$put('<< /Type /FontDescriptor /FontName /DejaVuSans /Flags 32 /FontBBox [-1021 -463 1793 1232] /ItalicAngle 0 /Ascent 928 /Descent -236 /CapHeight 729 /StemV 80 /FontFile2 '.$fontFile.' 0 R >>');
  // Footer glyphs are included before the map/width objects are finalized.
  $pdfFont->registerText(implode('',$labels).'AIVisiory.com 0123456789 /');
  $cidMap=$put($stream(gzcompress($pdfFont->cidMap()),'/Filter /FlateDecode'));$widthArray=$pdfFont->widths();
  $toUnicode=$pdfFont->toUnicode();$unicodeId=$put($stream($toUnicode));$cidFont=$put('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /DejaVuSans /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor '.$descriptor.' 0 R /CIDToGIDMap '.$cidMap.' 0 R /DW 600 /W ['.$widthArray.'] >>');$fontId=$put('<< /Type /Font /Subtype /Type0 /BaseFont /DejaVuSans /Encoding /Identity-H /DescendantFonts ['.$cidFont.' 0 R] /ToUnicode '.$unicodeId.' 0 R >>');$kids=[];
  $hex=static fn(string $s)=>$pdfFont->encode($s);$unicodeHex=static fn(string $s)=>strtoupper(bin2hex(mb_convert_encoding($s,'UTF-16BE','UTF-8')));
  // Real structure/parent trees. A paragraph retains one structure element
  // when it wraps or crosses a page; headers/footers are layout artifacts.
  $structRoot=$put('');$document=$put('');$parentTree=$put('');$paragraphs=[];$parents=[];
  foreach($pages as $i=>$body){
   $pageId=$put('');$mcid=0;$parents[$i]=[];
   $content="/Artifact BMC 0 .35 .58 rg BT /F1 16 Tf 48 793 Td <".$hex('AIVisiory.com')."> Tj ET EMC\n0.12 0.18 0.24 rg BT /F1 10 Tf 14 TL 48 761 Td\n";
   foreach($body as $j=>$line){
    if(trim($line)===''){$content.="/Artifact BMC <> Tj T* EMC\n";continue;}
    $group=$pageGroups[$i][$j];
    if(!isset($paragraphs[$group]))$paragraphs[$group]=['id'=>$put(''),'role'=>$groupRoles[$group]??'P','content'=>[]];
    $paragraphs[$group]['content'][]='<< /Type /MCR /Pg '.$pageId.' 0 R /MCID '.$mcid.' >>';$parents[$i][]=$paragraphs[$group]['id'];
    $heading=$paragraphs[$group]['role']!=='P';
    if($heading)$content.="0 .28 .48 rg 0 .28 .48 RG .32 w 2 Tr\n";
    $content.='/'.$paragraphs[$group]['role'].' << /MCID '.$mcid.' >> BDC <'.$hex($line)."> Tj T* EMC\n";$mcid++;
    if($heading)$content.="0 Tr 0.12 0.18 0.24 rg\n";
   }
   $content.="ET\n/Artifact BMC 0.4 0.4 0.4 rg BT /F1 9 Tf 48 30 Td <".$hex($labels[4].' '.($i+1).' / '.count($pages))."> Tj ET EMC";
   $contentId=$put($stream($content));$objs[$pageId-1]='<< /Type /Page /Parent '.$pageTree.' 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '.$fontId.' 0 R >> >> /Contents '.$contentId.' 0 R /StructParents '.$i.' /Tabs /S >>';$kids[]=$pageId;
  }
  $structureKids=[];foreach($paragraphs as $paragraph){$structureKids[]=$paragraph['id'].' 0 R';$objs[$paragraph['id']-1]='<< /Type /StructElem /S /'.$paragraph['role'].' /P '.$document.' 0 R /K ['.implode(' ',$paragraph['content']).'] >>';}
  $nums=[];foreach($parents as $key=>$refs)$nums[]=$key.' ['.implode(' ',array_map(static fn($id)=>$id.' 0 R',$refs)).']';
  $objs[$document-1]='<< /Type /StructElem /S /Document /P '.$structRoot.' 0 R /K ['.implode(' ',$structureKids).'] >>';
  $objs[$parentTree-1]='<< /Nums ['.implode(' ',$nums).'] >>';
  $objs[$structRoot-1]='<< /Type /StructTreeRoot /K ['.$document.' 0 R] /ParentTree '.$parentTree.' 0 R /ParentTreeNextKey '.count($pages).' >>';
  $pdfLanguage=match($lang){'ru'=>'ru','uk','ua'=>'uk',default=>'en'};
  $xml=static fn(string $text):string=>htmlspecialchars($text,ENT_XML1|ENT_QUOTES,'UTF-8');
  $documentTitle=$labels[0].' #'.$saved['id'].' — '.$name;
  $xmp='<?xpacket begin="'."\xEF\xBB\xBF".'" id="W5M0MpCehiHzreSzNTczkc9d"?>' .
   '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">' .
   '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/">' .
   '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">'.$xml($documentTitle).'</rdf:li></rdf:Alt></dc:title>' .
   '<dc:language><rdf:Bag><rdf:li>'.$pdfLanguage.'</rdf:li></rdf:Bag></dc:language>' .
   '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
  // Allow conformance checks on isolated CLI specimens only. No claim on customer files.
  if(PHP_SAPI==='cli'&&defined('AIVISIORY_PDF_UA_TEST_SPECIMEN')&&AIVISIORY_PDF_UA_TEST_SPECIMEN===true){
   $xmp=str_replace('</rdf:Description>','<pdfuaid:part xmlns:pdfuaid="http://www.aiim.org/pdfua/ns/id/">1</pdfuaid:part></rdf:Description>',$xmp);
  }
  $metadata=$put($stream($xmp,'/Type /Metadata /Subtype /XML'));
  $info=$put('<< /Title <FEFF'.$unicodeHex($labels[0].' #'.$saved['id'].' — '.$name).'> /Creator (AIVisiory) >>');
  $objs[$catalog-1]='<< /Type /Catalog /Pages '.$pageTree.' 0 R /StructTreeRoot '.$structRoot.' 0 R /MarkInfo << /Marked true >> /Lang ('.$pdfLanguage.') /Metadata '.$metadata.' 0 R /ViewerPreferences << /DisplayDocTitle true >> >>';$objs[$pageTree-1]='<< /Type /Pages /Kids ['.implode(' ',array_map(static fn($id)=>$id.' 0 R',$kids)).'] /Count '.count($kids).' >>';$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];foreach($objs as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}$start=strlen($pdf);$pdf.="xref\n0 ".(count($objs)+1)."\n0000000000 65535 f \n";foreach(array_slice($offsets,1) as $off)$pdf.=sprintf('%010d 00000 n ',$off)."\n";$pdf.='trailer << /Size '.(count($objs)+1).' /Root '.$catalog.' 0 R /Info '.$info." 0 R >>\nstartxref\n".$start."\n%%EOF\n";return $pdf;
 }
}
