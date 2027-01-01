<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\Seo\PageObservations as Evidence;

/** One response per engine for citation checks. Coverage and shares use a separate cohort. */
final class AnswerReview
{
    private const ENGINES=['overview'=>'G03','ai_mode'=>'G04','chatgpt'=>'G05','perplexity'=>'G06','copilot'=>'G07'];
    private static function host(string $url):string
    {
        return strtolower(parse_url(Input::url($url),PHP_URL_HOST));
    }
    public static function run(array $r,string $url,string $origin,callable $emit):void
    {
        $brand=Input::key(Input::text($r['brand']??null,100));
        $language=$r['language']??null;
        Evidence::valid(in_array($language,['en','ru','uk','ua'],true));
        $seen=[];
        foreach(Input::rows($r['responses']??null,5) as $response){
            $engine=Input::text($response['engine']??null,50);
            Evidence::valid(isset(self::ENGINES[$engine])&&!isset($seen[$engine]));
            $seen[$engine]=true;
            $question=Input::text($response['question']??null,300);
            $model=Input::text($response['model']??null,80);
            $date=Input::date($response['date']??null);
            $answer=Input::key(Input::text($response['answer']??null,4096,true));
            $done=($response['state']??null)==='completed'&&$answer!=='';
            $found=false;
            foreach(Evidence::strings($response['links']??null,true) as $link){
                $link=Input::url($link);
                if(in_array($engine,['chatgpt','ai_mode'],true)?self::host($url)===self::host($link):$url===$link)$found=true;
            }
            $facts=compact('language','date','model','engine','question')+['answer_sha256'=>hash('sha256',$answer)];
            $emit(self::ENGINES[$engine],$done?$found:null,$facts);
            if($engine==='overview')$emit('K14',$done?QueryReview::contains($answer,$brand):null,$facts);
            if($engine==='chatgpt'){
                $emit('O06',$done&&$origin!=='demo',$facts);
                $emit('G24',$done?QueryReview::contains($answer,$brand):null,$facts);
                $keys=Evidence::strings($r['constraints']??null);
                $missing=[];
                foreach($keys as $key)if(!QueryReview::contains($answer,Input::key($key)))$missing[]=$key;
                $emit('G08',$done?!$missing:null,$facts+['missing'=>$missing]);
                $price=Input::key(Input::text($r['price']??null,100));
                $stock=Input::key(Input::text($r['stock']??null,100));
                Evidence::valid($price!==$stock);
                $emit('G13',$done?QueryReview::contains($answer,$price)&&QueryReview::contains($answer,$stock):null,$facts);
            }
        }
        if(isset($r['source'])){
            $s=$r['source'];
            $body=Input::key(Input::text($s['text']??null,8000));
            $maker=Input::key(Input::text($s['maker']??null,100));
            $method=Input::key(Input::text($s['method']??null,100));
            Evidence::valid($method!==$maker);
            $primary=($s['primary']??null)===true;
            $emit('G11',$primary&&QueryReview::contains($body,$maker)&&QueryReview::contains($body,$method),compact('primary'));
            $required=Evidence::strings($s['required']??null);
            $missing=[];
            foreach($required as $term)if(!QueryReview::contains($body,Input::key($term)))$missing[]=$term;
            $emit('G17',!$missing,compact('missing'));
        }
        if(isset($r['sample']))self::sample($r['sample'],$url,$emit);
    }

    /** A separately supplied cohort never creates citations for a named search surface. */
    public static function importedSample(array $r,string $url,string $observedAt,callable $emit):void
    {
        Evidence::valid(!array_diff(array_keys($r),['engine','model','start','end','brand','aliases','language','competitor','plan','results']));
        Evidence::valid(Input::date($r['end']??null)<=substr($observedAt,0,10));
        $language=$r['language']??null;
        Evidence::valid(in_array($language,['en','ru','uk','ua'],true));
        $names=[Input::key(Input::text($r['brand']??null,100))];
        if(array_key_exists('aliases',$r)){
            $aliases=Evidence::strings($r['aliases'],true);
            Evidence::valid(count($aliases)<=15);
            foreach($aliases as $alias)$names[]=Input::key(Input::text($alias,100));
        }
        foreach($names as $name)Evidence::valid(preg_match('/[\pL\pN]/u',$name)===1);
        self::sample($r,$url,$emit,array_unique($names));
    }

    private static function sample(mixed $r,string $url,callable $emit,array $names=[]):void
    {
        Evidence::valid(is_array($r)&&is_string($r['engine']??null)
            &&(isset(self::ENGINES[$r['engine']])||($names&&$r['engine']==='groq')));
        $proof=Input::period($r)+['engine'=>$r['engine'],'model'=>Input::text($r['model']??null,80)];
        if($names)$proof+=['language'=>$r['language'],'scope'=>'SUPPLIED_ANSWER_SAMPLE','provider_verified'=>false];
        $rival=null;
        if(!$names||array_key_exists('competitor',$r)){
            $rival=self::host(Input::url($r['competitor']??null));
            Evidence::valid($rival!==self::host($url));
        }
        $plan=Evidence::strings($r['plan']??null,!$names);
        Evidence::valid(count($plan)===count(array_unique($plan)));
        $tested=$seen=[];$completed=$substantive=$mentions=$brandMatches=$timeouts=0;
        foreach(Input::rows($r['results']??null,100,true) as $row){
            $id=Input::text($row['id']??null,100);
            $question=Input::text($row['question']??null,200);
            $date=Input::date($row['date']??null);
            Evidence::valid(!isset($seen[$id])&&$date>=$proof['start']&&$date<=$proof['end']&&!array_diff(array_keys($row),['id','question','date','state','answer','links']));
            $seen[$id]=true;
            Evidence::valid((!$plan||in_array($question,$plan,true))&&in_array($row['state']??null,['completed','timeout'],true));
            if($row['state']==='timeout'){
                if($names)Evidence::valid(($row['answer']??'')===''&&($row['links']??[])===[]);
                ++$timeouts;
                continue;
            }
            // Only a completed attempt covers a question. Empty replies still count in G28's denominator.
            if($plan)$tested[$question]=true;
            ++$completed;
            $answer=Input::text($row['answer']??null,4096,true);
            $links=Evidence::strings($row['links']??null,true);
            if($answer===''){
                Evidence::valid(!$links);
                continue;
            }
            ++$substantive;
            $found=false;
            foreach($links as $link)if(self::host($link)===$rival)$found=true;
            if($found)++$mentions;
            if($names){
                $normalized=Input::key($answer);
                foreach($names as $name)if(QueryReview::contains($normalized,$name)){++$brandMatches;break;}
            }
        }
        $proof+=compact('timeouts');
        $emit('G22',$plan?round(100*count($tested)/count($plan),6):null,$proof+['tested'=>count($tested),'planned'=>count($plan)]);
        if($rival!==null)$emit('G23',$substantive?round(100*$mentions/$substantive,6):null,$proof+compact('mentions','substantive','rival'));
        if($names)$emit('G24',$substantive?$brandMatches>0:null,$proof+['variants'=>count($names),'matching_replies'=>$brandMatches,'replies'=>$substantive]);
        $emit('G28',$completed?round(100*$substantive/$completed,6):null,$proof+compact('substantive','completed'));
    }
}
