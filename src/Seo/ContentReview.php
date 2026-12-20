<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Crawl\UrlReference;
use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/HtmlTextEvidence.php';
require_once __DIR__.'/../ServiceWorkbench/Input.php';

/** Bounded static review. Only the selected page is parsed, other sources are declared lists. */
final class ContentReview
{
    private const TIPS=[
        'P04'=>['Check the missing target terms in context.','Проверьте недостающие слова в контексте.','Перевірте відсутні слова в контексті.'],
        'B08'=>['Verify each required attribute against the brief.','Сверьте каждую характеристику с заданием.','Звірте кожну характеристику із завданням.'],
        'P06'=>['Review gaps shared by both competitors in the same market and language.','Сверьте общие пробелы по двум конкурентам на одном рынке и языке.','Звірте спільні прогалини за двома конкурентами на одному ринку й однією мовою.'],
        'P08'=>['Check incoming links in a complete crawl.','Проверьте входящие ссылки по полному обходу.','Перевірте вхідні посилання за повним обходом.'],
        'P11'=>['Confirm the robots directives on a fresh HTTP 200 snapshot.','Сверьте директивы robots на свежем снимке HTTP 200.','Звірте директиви robots на свіжому знімку HTTP 200.'],
        'P13'=>['Check that each topic has one hub.','Проверьте, что у каждой темы один центр.','Перевірте, що кожна тема має один центр.']
    ];

    private static function check(bool $valid):void
    {
        if(!$valid)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    }

    private static function terms(mixed $list,bool $allowEmpty=false):array
    {
        self::check(is_array($list)&&array_is_list($list)&&count($list)<=100&&($allowEmpty||$list!==[]));
        $set=[];
        foreach($list as $term){
            $word=Input::key(Input::text($term,120));
            self::check(preg_match('/[\p{L}\p{N}]/u',$word)===1);
            $set[':'.$word]=$word;
        }
        ksort($set,SORT_STRING);
        return $set;
    }

    private static function gaps(mixed $comparison,string $url):array
    {
        self::check(is_array($comparison)&&!array_diff(array_keys($comparison),['own','rivals']));
        $rivals=$comparison['rivals']??null;
        self::check(is_array($rivals)&&array_is_list($rivals)&&count($rivals)<=2);
        $hosts=$lists=$markets=[];
        foreach([$comparison['own']??null,...$rivals] as $i=>$row){
            self::check(is_array($row)&&!array_diff(array_keys($row),['url','language','market','phrases']));
            $page=Input::url($row['url']??null);
            self::check($i!==0||$page===$url);
            $host=preg_replace('/^www\./','',strtolower(rtrim(parse_url($page,PHP_URL_HOST),'.')));
            $hosts[$host]=true;
            $markets[]=[Input::key(Input::text($row['language']??null,35)),Input::key(Input::text($row['market']??null,80))];
            $lists[]=self::terms($row['phrases']??null,true);
        }
        $same=count($hosts)===3&&$markets[0]===$markets[1]&&$markets[0]===$markets[2];
        $missing=$same?array_values(array_diff_key(array_intersect_key($lists[1],$lists[2]),$lists[0])):null;
        return [$missing,['distinct_hosts'=>count($hosts),'comparable'=>$same,'language'=>$markets[0][0],'market'=>$markets[0][1]]];
    }

    private static function graph(mixed $graph,string $url):array
    {
        self::check(is_array($graph)&&!array_diff(array_keys($graph),['complete','pages']));
        $pages=$graph['pages']??null;
        $complete=$graph['complete']??false;
        self::check(is_bool($complete)&&is_array($pages)&&array_is_list($pages)&&count($pages)<=200);
        $seen=$targets=$incoming=$topics=$hubs=[];
        $mapped=true;
        foreach($pages as $row){
            self::check(is_array($row)&&!array_diff(array_keys($row),['url','links','topic','hub']));
            $page=Input::url($row['url']??null);
            self::check(UrlReference::origin($page)===UrlReference::origin($url)&&!isset($seen[$page]));
            $seen[$page]=true;
            $links=$row['links']??null;
            if($links===null)$complete=false;
            else{
                self::check(is_array($links)&&array_is_list($links)&&count($links)<=100);
                foreach($links as $link){
                    $target=Input::url($link);
                    if(UrlReference::origin($target)!==UrlReference::origin($url))continue;
                    $targets[$target]=true;
                    if($page!==$url&&$target===$url)$incoming[$page]=true;
                }
            }
            if(!isset($row['topic'])&&!isset($row['hub'])){$mapped=false;continue;}
            $topic=Input::key(Input::text($row['topic']??null,80));
            self::check(is_bool($row['hub']??null));
            $topics[$topic]=($topics[$topic]??0)+1;
            if($row['hub'])$hubs[$topic]=($hubs[$topic]??0)+1;
        }
        $complete=$complete&&isset($seen[$url])&&!array_diff_key($targets,$seen);
        $missing=$multiple=[];
        ksort($topics,SORT_STRING);
        foreach($topics as $topic=>$count){
            if($count<3)continue;
            if(!isset($hubs[$topic]))$missing[]=(string)$topic;
            elseif($hubs[$topic]>1)$multiple[]=(string)$topic;
        }
        return [$complete?!$incoming:null,['complete'=>$complete,'incoming_pages'=>count($incoming)],
            $mapped&&$seen?$missing:null,['multiple_hubs'=>$multiple,'pages'=>count($seen)]];
    }

    public static function analyze(mixed $input,array $text,string $url,?int $status,bool $meta,bool $header,array $basis,string $lang):array
    {
        self::check(is_array($input)&&!array_diff(array_keys($input),['keywords','attributes','comparison','graph']));
        $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
        $basis=['measurement_version'=>PageCapture::VERSION,'html_sha256'=>$basis['html_sha256'],
            'input_sha256'=>$basis['capture_sha256']];
        $out=[];
        $add=static function(string $id,mixed $value,array $proof,bool $issue)use(&$out,$basis,$url,$i){
            $label=match(true){
                $value===null=>['No estimate','Нет оценки','Немає оцінки'][$i],
                is_bool($value)=>($value?['Yes','Да','Так']:['No','Нет','Ні'])[$i],
                is_array($value)=>count($value).($value?' · '.implode(', ',array_slice($value,0,3)):''),
                default=>$value.' %'
            };
            $tip=self::TIPS[$id][$i];
            $out[]=['code'=>$id,'status'=>$value===null?'NOT_MEASURED':($issue?'NEEDS_REVIEW':'OBSERVED'),
                'source'=>'USER_IMPORTED_DATA','severity'=>'low','evidence'=>['value'=>$value,'page'=>$url,'independently_verified'=>false]+$proof+$basis,
                'recommendation'=>"$id · $label. $tip",'verification_method'=>$tip,
                'limitation'=>['Supplied data only.','Только переданные данные.','Лише надані дані.'][$i]];
        };
        $body=Input::key($text['text']);
        foreach(['keywords'=>'P04','attributes'=>'B08'] as $field=>$id){
            if(!array_key_exists($field,$input))continue;
            $words=self::terms($input[$field]);
            $missing=[];
            foreach($words as $word){
                $found=preg_match('~(?<![\p{L}\p{M}\p{N}_])'.preg_quote($word,'~').'(?![\p{L}\p{M}\p{N}_])~u',$body);
                self::check($found!==false);
                if(!$found)$missing[]=$word;
            }
            $n=count($words);
            $value=$id==='P04'?round(100*($n-count($missing))/$n,8):!$missing;
            if($text['ambiguous_main'])$value=null;
            $add($id,$value,['scope'=>$text['scope'],'required'=>$n,'missing_terms'=>$value===null?null:$missing],(bool)$missing);
        }
        if(array_key_exists('comparison',$input)){
            [$gaps,$proof]=self::gaps($input['comparison'],$url);
            $add('P06',$gaps,$proof,(bool)$gaps);
        }
        if(array_key_exists('graph',$input)){
            [$weak,$links,$topics,$map]=self::graph($input['graph'],$url);
            $add('P08',$weak,$links,$weak===true);
            $add('P13',$topics,$map,(bool)($topics||$map['multiple_hubs']));
        }
        $block=$status===200?($meta||$header):null;
        $add('P11',$block,['http_status'=>$status,'meta_noindex'=>$meta,'header_noindex'=>$status===200?$header:null],$block===true);
        return $out;
    }
}
