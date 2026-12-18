<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_topics.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};

function historyCases():array{
    $snapshot=static function(string $day,array $paths):array{
        $target='https://large.example/a';
        $rows=array_map(static fn($path)=>['target_url'=>$target,'source_url'=>'https://news.example/'.$path],$paths);
        return ['observed_at'=>"2026-10-{$day}T12:00:00Z",'target_url'=>$target,'rows'=>$rows];
    };
    $meta=['scope'=>'news-index','complete'=>true];
    $input=$snapshot('03',['A','D','E'])+['link_history'=>$meta+[
        'previous'=>$snapshot('02',['A','B','C'])+$meta,'baseline'=>$snapshot('01',['A','B','D'])+$meta]];
    $partial=$empty=$unequal=$again=$input;
    $partial['link_history']['complete']=false;
    $empty['rows']=[];
    $unequal['observed_at']='2026-10-04T12:00:00Z';
    $again['rows']=array_reverse($input['link_history']['previous']['rows']);
    return ['changed'=>[$input,2,2,1],'empty'=>[$empty,3,0,-1],'partialHistory'=>[$partial,null,null,null],
        'unequal'=>[$unequal,2,2,null],'again'=>[$again,0,0,-1]];
}
function checkHistoryLinks(array $saved,array $case,bool $render=true):void{
    $checks=array_column($saved['result']['checks'],null,'code');
    foreach(['F06'=>'lost_links','F07'=>'added_links','F08'=>'added_delta'] as $id=>$field){
        $expected=$case[['F06'=>1,'F07'=>2,'F08'=>3][$id]];
        $c=$checks[$id]??[];
        verifyLink(($c['source']??null)==='USER_IMPORTED_DATA'&&$c['status']===($expected===null?'NOT_MEASURED':'OBSERVED'),"$id state");
        verifyLink(array_key_exists($field,$c['evidence'])&&$c['evidence'][$field]===$expected,"$id count");
        if($expected===null)verifyLink(!isset($c['evidence']['source_examples']),"$id misleading examples");
    }
    if(!$render)return;
    foreach(['en'=>['Next check','Missing from export','Added to export','Change in additions','Requires complete snapshots'],
             'ru'=>['Следующая проверка','Исчезло из выгрузки','Появилось в выгрузке','Изменение числа появлений','Нужны полные снимки'],
             'ua'=>['Наступна перевірка','Зникло з вибірки','З’явилося у вибірці','Зміна кількості появ','Потрібні повні знімки']] as $lang=>$t){
        $texts=[html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),PdfUnicodeText::extract(Pdf::render($saved,$lang))];
        foreach($texts as $i=>$text){
            $norm=static fn($s)=>preg_replace('/\s+/u','',$s);
            foreach([1=>'F06',2=>'F07',3=>'F08'] as $k=>$code){
                verifyLink(str_contains($norm($text),$norm("$t[0] · $code"))&&str_contains($norm($text),$norm($t[4])),"$lang $i $code context");
                if($case[$k]!==null)verifyLink(str_contains($norm($text),$norm("$t[$k]: $case[$k]")),"$lang $i $code value");
            }
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$run=static fn($data)=>['result'=>Executor::run('backlinks',$data,7,'en'),'id'=>7,'created_at'=>'2026-12-18 00:00:00'];
foreach(historyCases() as $case)checkHistoryLinks($run($case[0]),$case);
$input=historyCases()['changed'][0];
$c=array_column($run($input)['result']['checks'],null,'code');
verifyLink($c['F06']['evidence']['source_examples']===['https://news.example/B','https://news.example/C']
    &&$c['F07']['evidence']['source_examples']===['https://news.example/D','https://news.example/E']
    &&$c['F08']['evidence']['interval_seconds']===86400,'exact sets');
foreach(['scope'=>'other','complete'=>false] as $k=>$v){
    $test=$input;$test['link_history']['previous'][$k]=$v;
    checkHistoryLinks($run($test),[$test,null,null,null],false);
    $test=$input;$test['link_history']['baseline'][$k]=$v;
    checkHistoryLinks($run($test),[$test,2,2,null],false);
}
$test=$input;$test['rows']=[];$test['link_history']['complete']=false;
checkHistoryLinks($run($test),[$test,null,null,null],false);
$test=$input;unset($test['link_history']['baseline']);
verifyLink(!in_array('F08',array_column($run($test)['result']['checks'],'code'),true),'two snapshots');
foreach(['observed_at'=>$input['observed_at'],'scope'=>'','complete'=>1,'target_url'=>'https://wrong.example/a','rows'=>array_fill(0,2,$input['rows'][0])] as $k=>$v){
    $test=$input;$test['link_history']['previous'][$k]=$v;
    try{$run($test);throw new RuntimeException("invalid $k accepted");}catch(InvalidArgumentException $e){}
}
echo "PASS F06 F07 F08 snapshots, partial and empty, exact sets, dates, coverage, retries and three locales\n";
