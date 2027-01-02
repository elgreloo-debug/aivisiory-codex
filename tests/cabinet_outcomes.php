<?php
declare(strict_types=1);
require __DIR__.'/../src/ServiceWorkbench/Executor.php';
require __DIR__.'/../scripts/groq_recommendation_detail_20261111.php';
function savedJson(string $path):array{
 return json_decode(file_get_contents(__DIR__.'/../'.$path),true,64,JSON_THROW_ON_ERROR);
}
use AIVisiory\ServiceWorkbench\Executor;
$f=savedJson('tests/fixtures/service_inputs_v276.json');
foreach(['en','ru','uk'] as $lang){
 $ctx=['url'=>$f['url']];
 $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$f['inputs']['page_seo'],7,$lang,$ctx)];
 $ctx['records']=[['id'=>1,'service_id'=>'page_seo']];
 foreach($f['inputs'] as $id=>$data){
  $r=Executor::run($id,$data,7,$lang,$ctx);
  $result=[$r['status'],$r['metrics'],array_map(fn($c)=>[$c['code']??null,$c['status']??null,$c['severity']??null],$r['checks']),array_map(fn($c)=>[$c['code']??null,$c['priority']??null],$r['recommendations'])];
  if($lang==='en')$ref[$id]=$result;
  elseif($result!==$ref[$id])throw new RuntimeException("Different service outcome $id $lang");
 }
}
if(count($ref)!==39)throw new RuntimeException('Missing tools');
echo "PASS 39 tools × 3 locales, status, metrics, check outcomes and recommendation priorities\n";
// Use the later recorded detail review for the three services with stricter guidance.
$cases=savedJson('tests/fixtures/groq_quality_20261110/cases.json')['cases'];
$matrix=[];
foreach(['mentions-r2','detail-r3'] as $revision){
 foreach(savedJson("verification/groq-$revision-2026-11-11/matrix-current.json") as $row){
  $matrix[$row['service']][$row['language']][$row['scenario']]=$row;
 }
}
if(count($cases)!==9)throw new RuntimeException('Missing AI fixtures');
foreach($cases as $service=>$case){
 $refs=array_map(static fn($i)=>'fact_'.$i,array_keys($case['facts']));
 foreach(['ru','uk','en'] as $language){
  foreach(['positive','negative','no_evidence'] as $scenario){
   $row=$matrix[$service][$language][$scenario]??null;
   if(!$row||$row['status']!=='PASS'||count($row['findings'])!==(int)($scenario==='positive'))
    throw new RuntimeException("Unexpected finding count $service $language $scenario");
   foreach($row['findings'] as $finding){
    $actual=$finding['evidence_refs'];
    sort($actual);
    if($actual!==$refs||$finding['finding']!==$case['expected_finding']||$finding['confidence']!=='LOW'
      ||trim($finding['recommendation'])===''||trim($finding['verification_method'])==='')
     throw new RuntimeException("Finding or source mismatch $service $language");
    GroqRecommendationDetail::validate($service,$language,$finding);
   }
  }
 }
}
echo "PASS 81 recorded synthetic AI cases, 27 grounded findings and 54 negative controls, no provider calls\n";

require_once __DIR__.'/../src/LocalAnalysis/WorkspaceText.php';
require_once __DIR__.'/../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\LocalAnalysis\WorkspaceText;
use AIVisiory\ServiceWorkbench\{Text,LargeDatasetText,BatchImportText,ServicePageCopy};
require_once __DIR__.'/../src/ServiceWorkbench/ServicePageCopy.php';
function messagesFor(string $lang):array{
 $messages=[];
 foreach([Text::errors($lang),WorkspaceText::reportErrors($lang),LargeDatasetText::dictionary($lang),
   LargeDatasetText::upload($lang),BatchImportText::dictionary($lang),ServicePageCopy::labels($lang),
   array_filter(Text::get($lang)+WorkspaceText::get($lang),static fn($k)=>preg_match('/empty|missing|no_|invalid|error|failed/',$k),ARRAY_FILTER_USE_KEY)] as $i=>$set){
  foreach($set as $key=>$value)if(is_string($value))$messages[$i.'.'.$key]=$value;
 }
 ksort($messages);
 return $messages;
}
$messages=messagesFor('en');
if(messagesFor('ua')!==messagesFor('uk'))throw new RuntimeException('Ukrainian alias drift');
foreach(['en','ru','uk'] as $lang){
 $local=messagesFor($lang);
 if(array_keys($local)!==array_keys($messages))throw new RuntimeException("Message key mismatch $lang");
 $pattern=match($lang){'en'=>'/\p{Cyrillic}/u','ru'=>'/[їієґ]/iu','uk'=>'/[ыъэё]/iu'};
 foreach($local as $key=>$value){
  if(!trim($value)||preg_match($pattern,$value)||($lang!=='en'&&preg_match('/\b(?:please|failed|could not|not found|try again|invalid|select a|no results)\b/iu',$value)))
   throw new RuntimeException("Review $key $lang $value");
 }
}
echo 'PASS '.count($messages)." message keys in RU/UK/EN, aliases and mixed language checks\n";
