<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
// Parent creates an empty temporary directory under .local; never overwrite proofs.
$dir=$argv[1]??'';
if(!preg_match('~^\.local/percent-presentation-[A-Za-z0-9_-]+$~D',$dir)||!is_dir($dir)||(glob($dir.'/*')?:[]))throw new RuntimeException('EMPTY_OWN_DIRECTORY_REQUIRED');
$cases=[
 ['subnormal',false,1e-320,8e-321,'1.0e-320 → 8.0e-321 (-20%)'],
 ['safe-count',true,9007199254740000,7205309043829264,'9007199254740000 → 7205309043829264 (-20%)'],
];$n=0;$files=[];
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
foreach($cases as [$name,$content,$previous,$current,$literal])foreach(['en','ru','uk','ua'] as $lang){
 $input=['history'=>[['date'=>'2026-01-01','value'=>$previous],['date'=>'2026-01-02','value'=>$current]]];
 if($content)$input['content_context']=['page_url'=>'https://example.com/percent','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $r=Executor::run('decline_detection',$input,7,$lang);$check($r['metrics']['alerts']===1&&count($r['recommendations'])===1,'one measured decline and advice');
 $check($r['detail']['alerts'][0]['change_percent']===-20.0,'literal percentage');
 $check(str_contains($r['recommendations'][0]['problem'],$literal),'advice preserves literal values/percent');
 $saved=['id'=>1,'created_at'=>'2026-11-22 00:00:00','result'=>$r];$before=serialize($saved);
 $html=View::render($saved,$lang);$text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $check(str_contains($text,$literal)&&!str_contains($text,'-20.01'),'HTML reflects corrected percent');
 $pdf=Pdf::render($saved,$lang);$check(str_starts_with($pdf,'%PDF-'),'real PDF');$filename=$name.'-'.$lang.'.pdf';file_put_contents($dir.'/'.$filename,$pdf);
 $check(serialize($saved)===$before,'rendering does not rewrite report');
 $again=Executor::run('decline_detection',$input,7,$lang);$check($again['detail']===$r['detail'],'reanalyzed observations stable');
 $files[]=['filename'=>$filename,'literal'=>$literal,'lang'=>$lang,'branch'=>$name];
}
echo json_encode(['status'=>'PASS','checks'=>$n,'files'=>$files],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
