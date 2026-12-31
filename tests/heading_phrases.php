<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,HeadingPhrases};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
$url='https://example.org/tea';
$run=static fn($body,$extra=[])=>Executor::run('keyword_recommendations',
 ['heading_phrases'=>true,'html'=>'<html><head></head><body>'.$body.'</body></html>']+$extra,1,'ru',['url'=>$url]);
$r=$run('<nav><h1>Navigation</h1></nav><article><header><h1>Black tea<span hidden>Private</span></h1></header>'.
 '<h2>BLACK TEA</h2><h3 hidden>Private</h3><h2>Green tea</h2><script>Private</script></article>');
$d=$r['detail'];
if($r['metrics']['keywords']!==2||$d['keywords'][0]['headings']!==['H1','H2']||str_contains(json_encode($d),'Private')
 ||$d['keywords'][0]['volume']!==null||$d['keywords'][0]['intent']!=='unknown'||$r['status']!=='PARTIAL')
 throw new RuntimeException('Unexpected heading evidence');
foreach(['ru'=>'Фразы','uk'=>'Фрази','en'=>'Page heading'] as $lang=>$label)
 if(!str_starts_with(HeadingPhrases::section($d,$lang)['title'],$label))throw new RuntimeException('Locale');
$many=$run(implode('',array_map(fn($i)=>"<h2>Tea $i</h2>",range(1,55))));
if(!$many['detail']['truncated']||$many['metrics']['keywords']!==50||$run('<p>Tea</p>')['metrics']['keywords']!==0)
 throw new RuntimeException('Incorrect limits');
foreach([['rows'=>[]],['url'=>'https://example.org/other']] as $extra){
 try{$run('<h1>Tea</h1>',$extra);throw new RuntimeException('Mixed input');}catch(InvalidArgumentException){}
}
echo "PASS heading evidence, scope, locales, bounds and missing measurements\n";
