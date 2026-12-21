<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/RetentionInventory.php';

/** Structure only. Review labels confer no permission to read, export or erase values. */
final class PayloadFieldReview {
    private const GROUPS=['restricted','identity','free_text','resource','editorial','document','reference','operational'];

    public static function inspect(\PDO $db):array {
        return self::fromInventory(RetentionInventory::inspect($db));
    }

    public static function fromInventory(array $inventory):array {
        $catalog=json_decode(file_get_contents(__DIR__.'/../../config/retention_payload_fields.json'),true,8,JSON_THROW_ON_ERROR);
        return self::compare($inventory,$catalog);
    }

    public static function compare(array $inventory,array $catalog):array {
        if(($inventory['read_only']??false)!==true||!is_array($inventory['tables']??null)||!$catalog)
            throw new \InvalidArgumentException('INVALID_FIELD_INVENTORY');
        $groups=array_fill_keys(self::GROUPS,0);
        foreach($catalog as $key=>$spec){
            if(!preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/D',$key)||!is_array($spec)||!array_is_list($spec)
                ||count($spec)!==2||!is_string($spec[0])||!in_array($spec[1],self::GROUPS,true))
                throw new \InvalidArgumentException('INVALID_FIELD_CATALOG');
        }
        $drift=[];
        $count=0;
        foreach($inventory['tables'] as $table){
            foreach($table['payload_review_fields'] as $column=>$type){
                ++$count;
                $key=$table['table'].'.'.$column;
                $label=$catalog[$key]??null;
                if($label===null) $drift[$key]='UNCLASSIFIED';
                elseif($label[0]!==$type) $drift[$key]='TYPE_CHANGED';
                else ++$groups[$label[1]];
                unset($catalog[$key]);
            }
        }
        foreach($catalog as $key=>$spec) $drift[$key]='NOT_PRESENT';
        ksort($drift,SORT_STRING);
        return ['read_only'=>true,'values_inspected'=>false,'deletion_authorized'=>false,
            'tables'=>count($inventory['tables']),'fields'=>$count,'matched_by_group'=>$groups,
            'schema_review_required'=>(bool)$drift,'changes'=>$drift];
    }
}
