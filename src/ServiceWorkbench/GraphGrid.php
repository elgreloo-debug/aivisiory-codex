<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/ReportDetailGrid.php';

final class GraphGrid
{
    public static function render(\PDO $db,array $scope,string $lang,array $input,bool $hashes):string
    {
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $absent=$tr('Нет пути','Немає шляху','No path');
        $columns=['url'=>'URL','incoming'=>$tr('Входящие','Вхідні','Incoming'),
            'outgoing'=>$tr('Исходящие','Вихідні','Outgoing'),'depth'=>$tr('Глубина','Глибина','Depth')];
        $fields=['url'=>'g.ord','incoming'=>'g.inlinks','outgoing'=>'g.outlinks','depth'=>'g.level_no'];
        $filter=['g.address','g.inlinks','g.outlinks','COALESCE(CAST(g.level_no AS CHAR),'.$db->quote($absent).')'];
        if($hashes){
            $columns+=['matches'=>$tr('Совпадения','Збіги','Matches'),'group_id'=>$tr('Группа','Група','Group')];
            $fields+=['matches'=>'g.others','group_id'=>'g.group_no'];
            array_push($filter,'g.others','g.group_no');
        }
        $input['detail_sort']??='depth';
        if($input['detail_sort']==='depth')$input['detail_dir']??='desc';
        $grid=Grid::live($input,$lang,20,$columns,'detail','asc');
        $order=$grid->order($fields,'g.ord ASC');
        if($grid->sort==='depth')$order="(g.level_no IS NULL) $grid->direction, ".$order;
        if($grid->sort==='group_id')$order='(g.group_no IS NULL) ASC, '.$order;
        $params=$scope;
        if($hashes&&preg_match('/^#([1-9][0-9]{0,3})$/D',$grid->search,$m)){
            $where=' AND g.group_no=?';
            $params[]=(int)$m[1];
        }else $where=$grid->filter($filter,$params);
        $sql="SELECT g.*,COUNT(*) OVER() AS total
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.detail.graph_pages[*]' COLUMNS(
              ord FOR ORDINALITY,address VARCHAR(2049) PATH '$[0]',
              inlinks INT PATH '$[1]',outlinks INT PATH '$[2]',level_no INT PATH '$[3]',
              others INT PATH '$[4]',group_no INT PATH '$[5]'
            )) g".ReportDetailGrid::WHERE."
            AND r.service_id='technical_seo' AND BINARY (r.report_json->>'$.version')='technical-graph-pages-v1'
            $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $query=$db->prepare($sql);
        $query->execute($params);
        $total=0;
        $rows='';
        while($row=$query->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $level=$row['level_no']===null?$absent:(int)$row['level_no'];
            $rows.='<tr data-row-id="'.(int)$row['ord'].'"><td class="google-metric-url">'.ReportDetailGrid::importedLink($row['address'])
                .'</td><td>'.(int)$row['inlinks'].'</td><td>'.(int)$row['outlinks'].'</td><td>'.$level.'</td>';
            if($hashes)$rows.='<td>'.(int)$row['others'].'</td><td>'.($row['group_no']===null?'—':'#'.(int)$row['group_no']).'</td>';
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment)return self::render($db,$scope,$lang,['detail_page'=>1]+$input,$hashes);
        $title=$tr('Внутренние связи страниц','Внутрішні зв’язки сторінок','Internal page links');
        $table=$grid->liveTable(['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang],$total,
            $title,$columns,$rows,$tr('Совпадений нет.','Збігів немає.','No matches.'),
            $hashes?$tr('URL или #1','URL або #1','URL or #1'):'URL');
        if($grid->fragment)return $table;
        $help=$tr(
            'Глубина показывает кратчайший путь от начальной страницы в переходах. «Нет пути» означает, что цепочка не найдена в загруженных данных. Входящие и исходящие связи считаются по уникальным страницам.',
            'Глибина показує найкоротший шлях від початкової сторінки в переходах. «Немає шляху» означає, що ланцюжок не знайдено в завантажених даних. Вхідні та вихідні зв’язки рахуються за унікальними сторінками.',
            'Depth is the fewest clicks from the start page. “No path” means the supplied links contain no route to this page. Incoming and outgoing counts use distinct pages.'
        );
        if($hashes)$help.=' '.$tr(
            'Совпадения показывают число других страниц с тем же хешем. Для поиска по группе введите её номер, например #1.',
            'Збіги показують кількість інших сторінок із тим самим хешем. Для пошуку за групою введіть її номер, наприклад #1.',
            'Matches count other pages with the same hash. Enter a group number such as #1 to find all members.'
        );
        return '<section class="service-evidence" data-report-detail="'.$scope[3].'"><h4>'.$title.'</h4><p>'.$help.'</p>'.$table.'</section>';
    }
}
