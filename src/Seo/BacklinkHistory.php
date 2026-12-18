<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\ServiceWorkbench\{Analyses,Input};

/** Exact differences between user-declared snapshots. No page fetch or event-time inference. */
final class BacklinkHistory {
    private static function snapshot(mixed $raw,array $current):array {
        if(!is_array($raw)||array_diff(array_keys($raw),['observed_at','target_url','rows','complete','scope']))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $snapshot=Analyses::run('backlinks',$raw);
        if($snapshot['target_url']!==$current['target_url'])throw new \InvalidArgumentException('BACKLINK_TARGET_MISMATCH');
        return $snapshot;
    }

    private static function comparable(array $meta,string $scope):bool {
        $key=Input::text($meta['scope']??null,120);
        if(!is_bool($meta['complete']??null))throw new \InvalidArgumentException('INVALID_REQUEST');
        return $key===$scope&&$meta['complete'];
    }

    public static function measure(array $data,array $current,callable $add):void {
        $h=$data['link_history'];
        if(!is_array($h)||array_diff(array_keys($h),['scope','complete','previous','baseline']))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $scope=Input::text($h['scope']??null,120);
        $previous=self::snapshot($h['previous']??null,$current);
        $ok=self::comparable($h,$scope);
        $ok=self::comparable($h['previous'],$scope)&&$ok;
        $ctx=$data['_source_context']??[];
        if(!is_array($ctx))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
        if((array_key_exists('sampled',$ctx)&&$ctx['sampled']!==false)||
            (array_key_exists('complete',$ctx)&&$ctx['complete']!==true))$ok=false;
        $now=strtotime($current['observed_at']);
        $then=strtotime($previous['observed_at']);
        if($now<=$then)throw new \InvalidArgumentException('INVALID_DATE');
        $keys=static fn(array $report)=>array_fill_keys(array_column($report['links'],'source_url'),true);
        $a=$keys($previous);$b=$keys($current);
        $lost=array_diff_key($a,$b);$added=array_diff_key($b,$a);
        $common=['target_url'=>$current['target_url'],'observed_at'=>$current['observed_at'],
            'previous_at'=>$previous['observed_at'],'snapshot_scope'=>$scope];
        $limit='Differences in declared complete snapshots of the same scope only. Not verified live or exact creation/removal times.';
        foreach(['F06'=>['lost_links',$lost],'F07'=>['added_links',$added]] as $id=>[$field,$set]){
            $urls=array_keys($set);sort($urls,SORT_STRING);
            $e=$common+[$field=>$ok?count($set):null];
            if($ok&&$urls)$e['source_examples']=array_slice($urls,0,3);
            $add($id,$e,$ok,$limit);
        }
        if(!array_key_exists('baseline',$h))return;
        $base=self::snapshot($h['baseline'],$current);
        $start=strtotime($base['observed_at']);
        if($start>=$then)throw new \InvalidArgumentException('INVALID_DATE');
        $equal=self::comparable($h['baseline'],$scope)&&$ok&&($now-$then===$then-$start);
        $prior=count(array_diff_key($a,$keys($base)));
        $add('F08',$common+['baseline_at'=>$base['observed_at'],'interval_seconds'=>$equal?$now-$then:null,
            'previous_added'=>$equal?$prior:null,'added_links'=>$equal?count($added):null,
            'added_delta'=>$equal?count($added)-$prior:null],$equal,$limit.' Equal UTC intervals only. Returning links count as additions.');
    }
}
