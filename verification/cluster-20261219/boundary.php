<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
if(PHP_SAPI!=='cli')exit(77);
require 'src/ServiceWorkbench/Store.php';
require 'tests/support/Cluster33.php';
function checkResult(bool $ok,string $name):void{
 if(!$ok)throw new RuntimeException($name);
 echo "PASS $name\n";
}
$measure=static function($service,$data){
 $data=ServiceInputProtocol::normalize($service,$data);
 return array_column(Executor::run($service,$data,7,'en',['url'=>'https://example.org/page'])['checks'],null,'code');
};
$urls=['en'=>'https://example.org/page'];
foreach(['en-GB','en-US','uk','de','zh-Hant','fr','fr-CA','es'] as $tag)$urls[$tag]="https://example.org/$tag";
$links='<link rel="alternate" hreflang="x-default" href="https://example.org/page">';
foreach($urls as $lang=>$url)$links.="<link rel='alternate' href='$url' hreflang='$lang'>";
$head=static fn($url)=>"<html><head>$links<link rel='canonical' href='$url'></head><body>Test</body></html>";
$rows=[];
foreach(array_slice($urls,1) as $lang=>$url)$rows[]=['language'=>$lang,'url'=>$url,'html'=>$head($url)];
$run=fn($rows)=>$measure('internal_links',['html'=>$head($urls['en']),'page_review'=>['locale_cluster'=>['language'=>'en','translations'=>$rows]]]);
$r=$run($rows);
foreach(['A22','A31','N10','N15'] as $id)checkResult($r[$id]['status']==='OBSERVED',"$id nine versions");
$rows[1]['html']=str_replace("hreflang='en-GB'","hreflang='x-no'",$rows[1]['html']);
$r=$run($rows);
checkResult($r['N10']['evidence']['return_errors']===1,'translation to translation missing');
$rows[1]['html']=$head($urls['en-US']);
$rows[0]['html']=str_replace("rel='canonical'","rel='unrelated'",$rows[0]['html']);
$r=$run($rows);
checkResult($r['N15']['evidence']['translation_canonical_errors']===1&&$r['A31']['status']==='OBSERVED','independent primary and translation canonicals');
$json=strip_tags(cluster33()['profile_after']['html']);
$graph=json_decode($json,true,512,JSON_THROW_ON_ERROR)['@graph'];
foreach($graph as $i=>$node){
 $id=sprintf('L%02d',$i+1);
 $html='<script type="Application/LD+JSON; charset=UTF-8">'.json_encode($node,JSON_THROW_ON_ERROR).'</script>';
 $profile=fn($h)=>$measure('schema',['html'=>$h])[$id];
 checkResult($profile($html)['status']==='OBSERVED',"$id single object MIME parameters");
 checkResult($profile(substr($html,0,-10).'</script>')['status']==='NOT_MEASURED',"$id broken object");
 checkResult($profile('<template>'.$html.'</template>')['status']==='NOT_MEASURED',"$id inert object");
 foreach(array_slice(array_keys($node),1) as $field){
  $bad=$node;
  unset($bad[$field]);
  $h='<script type="application/ld+json">'.json_encode($bad,JSON_THROW_ON_ERROR).'</script>';
  checkResult($profile($h)['status']==='NEEDS_REVIEW',"$id without $field");
 }
}
