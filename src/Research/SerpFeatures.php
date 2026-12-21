<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Platform\DataForSeoAdapter as DFS;
require_once __DIR__.'/Sample.php';

/** Read synthetic advanced SERP blocks only after verifying their request dimensions. */
final class SerpFeatures {
    public static function read(array $input,array $response):array {
        $checked=DFS::scopedSerpFixture($input,$response);
        $task=$response['tasks'][0];
        $pages=$task['result']??[];
        if(!$checked['ok']||!is_array($pages)||!array_is_list($pages)||count($pages)!==1
            ||($response['tasks_error']??0)!==0||($response['tasks_count']??1)!==1||($task['result_count']??1)!==1||!in_array($task['cost']??null,[0,0.0],true)
            ||!in_array($response['cost']??null,[0,0.0],true))
            throw new \UnexpectedValueException('INCOMPLETE_SERP_FIXTURE');
        $items=$pages[0]['items'];
        if(!$items||(array_key_exists('items_count',$pages[0])&&$pages[0]['items_count']!==count($items)))
            throw new \UnexpectedValueException('SERP_COUNT_MISMATCH');
        $paid=[];$overview=false;$sources=null;
        foreach($items as $item){
            if($item['type']==='paid'){
                $rank=$item['rank_group']??null;
                $title=$item['title']??null;
                $host=self::host($item);
                if(!is_int($rank)||$rank<1||isset($paid[$rank])||!is_string($title)||trim($title)==='')
                    throw new \UnexpectedValueException('INVALID_PAID_RESULT');
                $paid[$rank]=[$host,$title,$item['url']];
            }elseif($item['type']==='ai_overview'){
                if($overview)throw new \UnexpectedValueException('DUPLICATE_AI_OVERVIEW');
                $overview=true;
                if(!isset($item['references']))continue;
                if(!is_array($item['references'])||!array_is_list($item['references']))
                    throw new \UnexpectedValueException('INVALID_AI_REFERENCES');
                $sources=[];
                foreach($item['references'] as $ref){
                    if(!is_array($ref))throw new \UnexpectedValueException('INVALID_AI_REFERENCE');
                    $sources[self::host($ref)]=true;
                }
                $sources=array_keys($sources);
            }
        }
        ksort($paid);
        return compact('paid','overview','sources');
    }

    private static function host(array $row):string {
        $url=$row['url']??null;
        $parts=is_string($url)&&filter_var($url,FILTER_VALIDATE_URL)?parse_url($url):false;
        if(!$parts||!in_array($parts['scheme'],['http','https'],true)||isset($parts['user'])||isset($parts['pass'])
            ||!isset($parts['host'])||!is_string($row['domain']??null)||strcasecmp($row['domain'],$parts['host'])!==0)
            throw new \UnexpectedValueException('INVALID_SERP_SOURCE');
        return strtolower($parts['host']);
    }

    public static function sample(Reports $s,int $index):array {
        $input=['keyword'=>$s->ideas[$index]['keyword'],'location_name'=>Sample::MARKETS[$s->market],
            'language_name'=>'English','device'=>Sample::DEVICES[$s->device],'depth'=>100];
        $task=DFS::prepare('organic_serp',$input)['body'][0];
        $items=[['type'=>'organic','rank_absolute'=>$s->ranks[$s->host][$index],
            'domain'=>$s->host,'url'=>'https://'.$s->host.Sample::PATHS[$index]]];
        $hosts=match($index){
            1=>[$s->host,Sample::RIVALS[$s->market]],
            4=>[Sample::RIVALS[$s->device]],
            7=>[],
            default=>null,
        };
        if($hosts!==null){
            $refs=[];
            foreach($hosts as $domain)$refs[]=['domain'=>$domain,'url'=>'https://'.$domain.Sample::PATHS[$index]];
            $items[]=['type'=>'ai_overview','references'=>$refs];
        }
        foreach(Sample::ADS[$s->market][$s->device] as [$rival,$term,$rank,$title]){
            if($term!==$index)continue;
            $domain=Sample::RIVALS[$rival];
            $items[]=['type'=>'paid','rank_group'=>$rank,'title'=>$title,'domain'=>$domain,
                'url'=>'https://'.$domain.Sample::PATHS[$index]];
        }
        return self::read($input,Sample::envelope($task,[['items_count'=>count($items),'items'=>$items]]));
    }
}
