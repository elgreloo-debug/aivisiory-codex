<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Navigation33.php';
$run=fn($data,$lang='en')=>Executor::run('internal_links',$data,7,$lang,['url'=>'https://example.org/page']);
$keys=['E03'=>'trail_issues','E04'=>'menu_issues','E17'=>'pager_issues'];
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(navigation33() as $name=>$data){
 $result=$run($data,$lang);
 $rows=array_column($result['checks'],null,'code');
 $number=match($name){'nav_before'=>1,'nav_unknown'=>null,default=>0};
 $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$result];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $expected=['#42'];
 foreach($keys as $id=>$key){
  $c=$rows[$id];
  $e=$c['evidence'];
  ok7($c['status']===match($number){1=>'NEEDS_REVIEW',0=>'OBSERVED',null=>'NOT_MEASURED'},"$name $id status");
  ok7(array_key_exists($key,$e)&&$e[$key]===$number&&$e['html_sha256']===hash('sha256',$data['html']),"$name $id count or source");
  $expected[]=$id;
  $expected[]=$tip=PageElements::texts($lang)[$id];
  ok7(str_contains($html,$tip),"$lang $id advice");
  if($number!==null){
   $expected[]=$label=PageElements::labels($lang)[$key];
   ok7(str_contains($html,$label.': '.$number),"$lang $id label");
  }
 }
 $file=tempnam(sys_get_temp_dir(),'navigation');
 try{
  file_put_contents($file,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($file,$lang,$expected);
  if(isset($argv[1]))copy($file,"$argv[1]/$lang-$name.pdf");
 }finally{unlink($file);}
 echo "PASS $name $lang HTML PDF\n";
}
$test=static function(string $html,string $id,string $field,int $n)use($run){
 $facts=array_column($run(['html'=>$html])['checks'],'evidence','code');
 ok7(($facts[$id][$field]??null)===$n,"$id $field $html");
};
foreach(['','/page','/a','https://other.example/x','#same','javascript:void(0)'] as $to)
 $test('<nav><ol><li><a href="/a">A</a></li><li><a href="'.$to.'">B</a></li><li aria-current="page">C</li></ol></nav>','E03','trail_issues',1);
$test('<nav><ol><li aria-current="page">First</li><li>Last</li></ol></nav>','E03','trail_issues',2);
$test('<nav><ul><li><a href="/b">B</a></li><li><a href="/b#two">Again</a></li></ul></nav>','E04','menu_issues',1);
$test('<nav><ul><li><a href="/b"><span hidden>B</span></a></li></ul></nav>','E04','menu_issues',1);
$test('<nav><ul><li><a href="/b"><img alt="B"></a></li><li hidden>Empty</li></ul></nav>','E04','menu_issues',0);
$test(navigation33()['nav_after']['html'],'E04','menu_depth',2);
foreach(['<link rel="next" href="/x">','<a rel="next" href="/x"></a>','<a rel="next" href="/page#top">X</a>',
 '<a rel="prev next" href="/x">X</a>',str_repeat('<a rel="prev" href="/y">Y</a>',2),
 '<base href="https://other.example/"><a rel="next" href="x">X</a>'] as $html)$test($html,'E17','pager_issues',1);
$test('<a rel="prev" href="/a">A</a><a rel="next" href="/b">B</a>','E17','pager_directions',2);
$test('<nav><ol><li><a href="/a" aria-label="Home"></a></li><li aria-current="page">Tea</li></ol></nav>','E03','trail_issues',0);
echo "PASS $pages PDF pages and navigation counterexamples\n";
$test('<div role="navigation"><div><ul><li><a href="/a">A</a><ul><li><a href="/b">B</a></li></ul></li></ul></div></div>','E04','menu_entries',2);
$test('<nav><div><ul><li><a href="/b">B</a></li><li inert>Skip</li><li aria-hidden="true">Skip</li></ul></div></nav>','E04','menu_issues',0);
$test('<div role="navigation"><section><ol><li><a href="/">Home</a></li><li aria-current="page">Page</li></ol></section></div>','E03','trail_issues',0);
$test('<nav><ul><li><a href="/b">B</a></li></ul></nav><nav hidden><ul></ul></nav><div role="navigation" inert><ul></ul></div><nav aria-hidden="true"><ul></ul></nav><ul class="menu"><li>Unrelated</li></ul>','E04','menu_issues',0);
echo "PASS wrapped navigation landmarks, nesting and inactive branches\n";
$refs='<span hidden id="start">Home</span><img id="end" alt="Next"><span id="gap">&nbsp;</span>';
$test($refs.'<nav><ul><li><a href="/" aria-labelledby="absent start"></a></li></ul></nav>','E04','menu_issues',0);
$test($refs.'<nav><ol><li><a href="/" aria-labelledby="start"></a></li><li aria-current="page" aria-labelledby="end"></li></ol></nav>','E03','trail_issues',0);
$test($refs.'<a rel="next" href="/2" aria-labelledby="end"></a>','E17','pager_issues',0);
foreach(['missing','gap','loop','code'] as $ref)
 $test($refs.'<script id="code">var x=1</script><nav><ul><li><a href="/" id="loop" aria-labelledby="'.$ref.'"></a></li></ul></nav>','E04','menu_issues',1);
echo "PASS navigation label references, empty, invalid and circular targets\n";
