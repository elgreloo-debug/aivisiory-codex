<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';

/** Only the caller's fixed SQL projections, never query keys, supply identifiers. */
final class OperationsGrid
{
    public static function fragment(array $query):?string
    {
        $key=null;
        foreach($query as $field=>$value){
            if(!str_ends_with((string)$field,'_fragment'))continue;
            if($key!==null||$value!=='1'||!preg_match('/^ops_([a-z_]+)_fragment$/D',$field,$match))
                throw new \InvalidArgumentException('INVALID_OPERATIONS_SECTION');
            $key=$match[1];
        }
        return $key;
    }

    public static function outcomes(string $lang):array
    {
        return match($lang){
            'ru'=>['success'=>'успешно','failed'=>'неуспешно'],
            'uk'=>['success'=>'успішно','failed'=>'невдало'],
            default=>['success'=>'success','failed'=>'failed']
        };
    }

    public static function section(\PDO $db,array $query,string $lang,string $key,string $sql,array $bindings,
        array $columns,string $keys,string $dir,array $translated=[],int $size=100):array
    {
        $prefix='ops_'.$key;
        $tie=explode(',',$keys);
        $labels=array_combine($columns,$columns);
        if(!isset($labels[$tie[0]])){
            $labels=['original'=>match($lang){'ru'=>'По умолчанию','uk'=>'Типово',default=>'Default'}]+$labels;
        }else $labels=[$tie[0]=>$tie[0]]+$labels;
        $grid=Grid::live($query,$lang,$size,$labels,$prefix,$dir);
        $fields=$search=[];
        foreach($columns as $column){
            $expr='g.`'.$column.'`';
            $search[]=$expr;
            if(isset($translated[$column])){
                $expr=Grid::eventLabels($db,$expr,$translated[$column]);
                $search[]=$expr;
            }
            $fields[$column]=$expr;
        }
        $order=$grid->sort==='original'?[]:[$fields[$grid->sort].' '.$grid->direction];
        foreach($tie as $column){
            if($column!==$grid->sort)$order[]='g.`'.$column.'` '.$grid->direction;
        }
        // Tenant/project/administrator constraints have already been applied inside the source query.
        $where=$grid->filter($search,$bindings);
        $projection=implode(',',array_map(static fn($field)=>'g.`'.$field.'`',$columns));
        $select='SELECT '.$projection.',COUNT(*) OVER() AS _total FROM ('.$sql.') g WHERE 1=1'.$where.
            ' ORDER BY '.implode(',',$order).' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
        $stmt=$db->prepare($select);
        $stmt->execute($bindings);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        $total=(int)($rows[0]['_total']??0);
        foreach($rows as &$row)unset($row['_total']);
        return compact('key','columns','grid','rows','total');
    }
}
