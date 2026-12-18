<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/Input.php';

/** Identity of the current snapshot, independent of the previous snapshot's coverage. */
final class BacklinkScope {
    public const VERSION='backlinks-snapshot-20261218';

    public static function fromInput(array $data,string $target):array {
        $history=$data['link_history']??[];
        if(!is_array($history))throw new \InvalidArgumentException('INVALID_REQUEST');
        $scope=['target_url'=>$target];
        foreach([$data,$history] as $source){
            foreach(['scope','complete','sampled'] as $field){
                if(!array_key_exists($field,$source))continue;
                $value=$source[$field];
                if($field==='scope')$value=Input::text($value,120);
                elseif(!is_bool($value))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
                if(isset($scope[$field])&&$value!==$scope[$field])
                    throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
                $scope[$field]=$value;
            }
        }
        // A partial or sampled export cannot be made complete by a manual override.
        $context=$data['_source_context']??[];
        if(!is_array($context))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
        foreach(['complete','sampled'] as $field){
            if(!array_key_exists($field,$context))continue;
            if(!is_bool($context[$field]))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
            $scope[$field]=$field==='complete'
                ?($scope[$field]??true)&&$context[$field]
                :($scope[$field]??false)||$context[$field];
        }
        return $scope;
    }
}
