<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Google\LinkSummary;
use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Google/LinkSummary.php';
require_once __DIR__.'/ReportDetailGrid.php';

/** The two GSC exports contain referring pages only. Never infer a target, anchor or link date. */
final class LinkInventoryGrid
{
    private static function e(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function render(\PDO $db,array $scope,string $lang,array $input):string
    {
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $base=['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang];
        $hosts=$tr('Ссылающиеся хосты','Хости з посиланнями','Referring hosts');
        $pages=$tr('Страницы со ссылками','Сторінки з посиланнями','Linking pages');
        if(isset($input['hosts_fragment']))return self::table($db,$scope,$base,$input,$tr,true,$hosts);
        if(isset($input['detail_fragment']))return self::table($db,$scope,$base,$input,$tr,false,$pages);
        $hint=$tr(
            'Выберите хост, чтобы увидеть его страницы в таблице ниже. Числа показывают уникальные адреса в загруженных файлах.',
            'Виберіть хост, щоб побачити його сторінки в таблиці нижче. Числа показують унікальні адреси в завантажених файлах.',
            'Select a host to view its pages below. Counts refer to distinct addresses in the uploaded files.'
        );
        return '<section class="service-evidence" data-report-detail="'.$scope[3].'"><h4>'.$hosts.'</h4><p>'.$hint.'</p>'
            .self::table($db,$scope,$base,$input,$tr,true,$hosts)
            .'<h4>'.$pages.'</h4><p>'.self::e(LinkSummary::note($lang)).'</p>'
            .self::table($db,$scope,$base,$input,$tr,false,$pages).'</section>';
    }

    private static function table(\PDO $db,array $scope,array $base,array $input,callable $tr,bool $hosts,string $title):string
    {
        $lang=$base['lang'];
        $last=$tr('Последний обход','Останній обхід','Last crawled');
        $unknown=$tr('Нет даты','Немає дати','No date');
        if($hosts){
            $prefix='hosts';
            $columns=['host'=>$tr('Хост','Хост','Host'),'pages'=>$tr('Страниц','Сторінок','Pages'),
                'dated'=>$tr('С датой','З датою','With date'),'crawled'=>$last];
            $sort=['host'=>'j.ord','pages'=>'j.pages','dated'=>'j.dated','crawled'=>'j.stamp'];
            $filter=['j.host','j.pages','j.dated'];
            $path="$.detail.source_inventory.hosts[*]";
            $fields="host VARCHAR(253) PATH '$[0]',pages INT PATH '$[1]',dated INT PATH '$[2]',stamp DATE PATH '$[3]'";
            $input['hosts_sort']??='pages';
            $hint=$tr('Хост или дата','Хост або дата','Host or date');
        }else{
            $prefix='detail';
            $columns=['url'=>'URL','crawled'=>$last,'file'=>$tr('Выборка','Вибірка','Sample')];
            $labels=[1=>$tr('Дополнительные','Додаткові','More samples'),
                2=>$tr('Последние','Останні','Latest'),3=>$tr('В обоих файлах','В обох файлах','Both files')];
            $label='ELT(j.src,'.implode(',',array_map($db->quote(...),$labels)).')';
            $sort=['url'=>'j.ord','crawled'=>'j.stamp','file'=>$label];
            $filter=['j.address',$label];
            $path="$.detail.source_inventory.pages[*]";
            $fields="address VARCHAR(2048) PATH '$[0]',stamp DATE PATH '$[1]',src INT PATH '$[2]'";
            $input['detail_sort']??='crawled';
            $hint=$tr('URL, дата или выборка','URL, дата або вибірка','URL, date or sample');
        }
        if(in_array($input[$prefix.'_sort'],['pages','dated','crawled'],true))$input[$prefix.'_dir']??='desc';
        $grid=Grid::live($input,$lang,20,$columns,$prefix,'asc',254);
        $order=$grid->order($sort,'j.ord ASC');
        if($grid->sort==='crawled')$order='(j.stamp IS NULL) ASC, '.$order;
        $filter[]='COALESCE(CAST(j.stamp AS CHAR),'.$db->quote($unknown).')';
        $params=$scope;
        if(!$hosts&&str_starts_with($grid->search,'@')&&strlen($grid->search)>1){
            $where=" AND SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(j.address,'/',3),'/',-1),':',1)=?";
            $params[]=strtolower(substr($grid->search,1));
        }else $where=$grid->filter($filter,$params);
        $sql="SELECT j.*,COUNT(*) OVER() AS total
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$path' COLUMNS(ord FOR ORDINALITY,$fields)) j"
            .ReportDetailGrid::WHERE."
            AND r.service_id='backlinks' AND BINARY (r.report_json->>'$.detail.method')='GSC_LINKING_PAGES'
            $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $stmt=$db->prepare($sql);
        $stmt->execute($params);
        $rows='';
        $total=0;
        while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $date=$row['stamp']===null?$unknown:self::e($row['stamp']);
            $rows.='<tr data-row-id="'.(int)$row['ord'].'"><td class="google-metric-url">';
            if($hosts){
                $query='@'.$row['host'];
                $href='?'.http_build_query($base+['detail_q'=>$query]).'#detail_rows';
                $rows.='<a href="'.self::e($href).'" data-source-host="'.self::e($query).'">'.self::e($row['host']).'</a></td>'
                    .'<td class="google-metric-number">'.(int)$row['pages'].'</td><td class="google-metric-number">'
                    .(int)$row['dated'].'</td><td>'.$date.'</td>';
            }else{
                $rows.=ReportDetailGrid::importedLink($row['address']).'</td><td>'.$date.'</td><td>'
                    .self::e($labels[$row['src']]??'—').'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment)
            return self::table($db,$scope,$base,[$prefix.'_page'=>1]+$input,$tr,$hosts,$title);
        return $grid->liveTable($base,$total,$title,$columns,$rows,
            $tr('Совпадений нет.','Збігів немає.','No matches.'),$hint);
    }
}
