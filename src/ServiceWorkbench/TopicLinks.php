<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/Input.php';

/** A supplied site map. Missing links here do not establish their absence on the live site. */
final class TopicLinks
{
    public static function review(mixed $pages):array
    {
        $origin=null;
        $topics=$edges=[];
        foreach(Input::rows($pages,200) as $page){
            if(array_diff(array_keys($page),['url','topic','hub','links'])||!is_bool($page['hub']??null))
                throw new \InvalidArgumentException('INVALID_TOPIC_PAGE');
            $url=Input::url($page['url']??null);
            $origin??=UrlReference::origin($url);
            if(isset($edges[$url])||UrlReference::origin($url)!==$origin)
                throw new \InvalidArgumentException('INVALID_TOPIC_ORIGIN_OR_DUPLICATE');
            $topic=Input::key(Input::text($page['topic']??null,80));
            $key='topic:'.$topic;
            $topics[$key]??=['topic'=>$topic,'members'=>[],'hubs'=>[]];
            $topics[$key]['members'][]=$url;
            if($page['hub'])$topics[$key]['hubs'][]=$url;
            $links=$page['links']??null;
            if(!is_array($links)||!array_is_list($links)||count($links)>100)
                throw new \InvalidArgumentException('INVALID_TOPIC_LINKS');
            $edges[$url]=[];
            foreach($links as $link){
                $target=Input::url($link);
                if(UrlReference::origin($target)!==$origin)throw new \InvalidArgumentException('EXTERNAL_TOPIC_LINK');
                $edges[$url][$target]=true;
            }
        }
        $missing=$groups=[];
        foreach($topics as $group){
            $count=count($group['members']);
            if($count<3)continue;
            $n=count($group['hubs']);
            if(!$n)$missing[]=$group['topic'];
            $result=['topic'=>$group['topic'],'pages'=>$count,'hubs'=>$n];
            if($n!==1){
                $groups[]=$result+['reciprocal'=>null,'reason'=>$n?'MULTIPLE_HUBS':'NO_HUB'];
                continue;
            }
            $hub=$group['hubs'][0];
            $out=$back=0;
            foreach($group['members'] as $page){
                if($page===$hub)continue;
                if(!isset($edges[$hub][$page]))++$out;
                if(!isset($edges[$page][$hub]))++$back;
            }
            $groups[]=$result+['missing_outbound'=>$out,'missing_return'=>$back,'reciprocal'=>$out+$back===0];
        }
        return ['scope'=>'SUPPLIED_TOPIC_MAP_ONLY','missing_hubs'=>$missing,'groups'=>$groups];
    }
}
