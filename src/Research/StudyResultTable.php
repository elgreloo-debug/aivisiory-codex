<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';

/** Only for a selected, authorized immutable study version. Page computed rows, not source records. */
final class StudyResultTable
{
    public static function render(\PDO $db,array $query,string $lang,array $base,string $title,array $labels,array $rows):array
    {
        if (empty($base['version'])||!$rows||!array_is_list($rows)) throw new \InvalidArgumentException('INVALID_STUDY');
        [$original,$hint,$empty,$yes,$no]=match($lang){
            'ru'=>['Исходный порядок','Поиск по всем столбцам','Нет строк.','Да','Нет'],
            'uk'=>['Початковий порядок','Пошук у всіх стовпцях','Немає рядків.','Так','Ні'],
            default=>['Original order','Search all columns','No rows.','Yes','No'],
        };
        $fields=$headings=[];
        foreach (array_keys($rows[0]) as $i=>$field) {
            $fields['c'.$i]=$field;
            $headings['c'.$i]=$labels[$i];
        }
        $columns=['original'=>$original]+$headings;
        $grid=Grid::live($query,$lang,25,$columns,'grid','asc');
        $field=$fields[$grid->sort]??null;
        $display=static fn($v)=>$v===null?'—':(is_bool($v)?($v?$yes:$no):(string)$v);
        $keys=[];
        foreach ($rows as $row) {
            $v=$field!==null?$row[$field]:null;
            // Supply the selected sort key only. Include text across columns only while searching.
            // A control character cannot occur in a search, so it cannot match across cell boundaries.
            $keys[]=[
                is_int($v)||is_float($v)||is_bool($v)?(string)(is_bool($v)?(int)$v:$v):null,
                is_string($v)?$v:null,
                $grid->search!==''?implode("\n",array_map($display,$row)):null,
            ];
        }
        $params=[json_encode($keys,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
        $where=$grid->filter(['g.contents'],$params);
        $dir=$grid->direction;
        $order=$field===null?'seq '.$dir:"num IS NULL,num $dir,txt IS NULL,txt $dir,seq ASC";
        $stmt=$db->prepare("SELECT seq,COUNT(*) OVER() AS total
            FROM JSON_TABLE(?, '$[*]' COLUMNS(
                seq FOR ORDINALITY, num DECIMAL(40,12) PATH '$[0]',
                txt TEXT PATH '$[1]', contents LONGTEXT PATH '$[2]')) AS g
            WHERE 1=1 $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset");
        $stmt->execute($params);
        $html='';$total=0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $item) {
            $total=(int)$item['total'];
            $row=$rows[(int)$item['seq']-1];
            $html.='<tr>';
            foreach ($fields as $key) {
                $html.='<td>'.htmlspecialchars($display($row[$key]),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</td>';
            }
            $html.='</tr>';
        }
        if (!$total&&$grid->offset&&!$grid->fragment) {
            return self::render($db,['grid_page'=>1]+$query,$lang,$base,$title,$labels,$rows);
        }
        return [$grid,$grid->liveTable($base,$total,$title,$headings,$html,$empty,$hint,'',$fields)];
    }
}
