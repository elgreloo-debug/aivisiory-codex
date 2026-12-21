<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

/** Compare metadata without reading customer values or opening another transaction. */
final class ErasureFields
{
    public static function project(\PDO $db,array $policy):array
    {
        $tables=['projects',...$policy['project_delete_order']];
        foreach ($policy['derived_children'] as $name) $tables[]=explode('(',$name,2)[0];
        return self::changed($db,$tables);
    }

    public static function changed(\PDO $db,array $tables):array
    {
        $catalog=json_decode(file_get_contents(__DIR__.'/../../config/erasure_fields.json'),true,8,JSON_THROW_ON_ERROR);
        $expected=[];
        foreach ($tables as $table) {
            if (!is_array($catalog[$table]??null)||!$catalog[$table])
                throw new \LogicException('INVALID_CLOSURE_CATALOG');
            $expected[$table]=$catalog[$table];
        }
        $names=implode(',',array_fill(0,count($tables),'?'));
        $q=$db->prepare("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names)");
        $q->execute($tables);
        $changes=[];
        foreach ($q->fetchAll(\PDO::FETCH_NUM) as [$table,$column,$type]) {
            if (($expected[$table][$column]??null)!==$type) $changes[]="$table.$column";
            unset($expected[$table][$column]);
        }
        foreach ($expected as $table=>$columns)
            foreach ($columns as $column=>$type) $changes[]="$table.$column";
        sort($changes,SORT_STRING);
        return $changes;
    }
}
