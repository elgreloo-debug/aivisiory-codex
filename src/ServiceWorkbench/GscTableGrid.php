<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/ReportDetailGrid.php';

/** Show one independent dimension at a time. No cross-tab joins or inferred URL/query pairs. */
final class GscTableGrid
{
    private static function e(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    private static function label(string $value,bool $page,string $warning):string
    {
        $display=str_replace(["\n","\r","\t"],['↵','␍','⇥'],$value);
        $safe=self::e($display);
        if(!$page)return $safe;
        // Keep the source spelling, including its path, fragment and query. Never trim a malformed URL into a link.
        if($display!==$value||preg_match('~[\p{Z}\p{C}\\\\]|^https?://[^/]*@~u',$value)
            ||!preg_match('~^https?://~D',$value)||!filter_var($value,FILTER_VALIDATE_URL))
            return $safe.' <small class="gsc-address-note">'.$warning.'</small>';
        return '<a href="'.$safe.'" rel="nofollow noreferrer noopener">'.$safe.'</a>';
    }

    public static function render(\PDO $db,array $scope,string $lang,array $input,array $counts):string
    {
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $sets=['pages'=>$tr('Страницы','Сторінки','Pages'),'queries'=>$tr('Запросы','Запити','Queries'),
            'days'=>$tr('Даты','Дати','Dates'),'countries'=>$tr('Страны','Країни','Countries'),
            'devices'=>$tr('Устройства','Пристрої','Devices'),'appearance'=>$tr('Вид в поиске','Вигляд у пошуку','Search appearance')];
        $set=$input['detail_set']??'pages';
        if(!is_string($set)||!isset($sets[$set],$counts[$set])||!is_int($counts[$set])||$counts[$set]<1||$counts[$set]>1000)
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $options=['zero'=>[$tr('Без кликов','Без кліків','No clicks'),'j.c=0']];
        if($set==='queries'){
            $options['ctr']=[$tr('CTR < 3% · топ-10 · от 100 показов','CTR < 3% · топ-10 · від 100 показів','CTR < 3% · top 10 · 100+ impressions'),
                'j.n>=100 AND j.pos<=10 AND j.c*100<j.n*3'];
            $options['ranking']=[$tr('Позиции 4–20 · от 50 показов','Позиції 4–20 · від 50 показів','Positions 4–20 · 50+ impressions'),
                'j.n>=50 AND j.pos BETWEEN 4 AND 20'];
        }
        $mode=$input['detail_mode']??'all';
        if(!is_string($mode)||($mode!=='all'&&!isset($options[$mode])))throw new \InvalidArgumentException('INVALID_REQUEST');
        $base=['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang,'detail_set'=>$set,'detail_mode'=>$mode];
        $caption='Search Console · '.$sets[$set];
        $columns=['label'=>$set==='pages'?'URL':$sets[$set],'clicks'=>$tr('Клики','Кліки','Clicks'),
            'impressions'=>$tr('Показы','Покази','Impressions'),'ctr'=>'CTR',
            'position'=>$tr('Средняя позиция','Середня позиція','Average position')];
        $daily=$set==='days';
        $input['detail_sort']??=$daily?'label':'impressions';
        $grid=Grid::live($input,$lang,20,$columns,'detail',!$daily&&$input['detail_sort']==='label'?'asc':'desc',254);
        $path=$daily?'$.detail.rows[*]':'$.detail.gsc_table.sets.'.$set.'[*]';
        $fields=$daily?"label VARCHAR(10) PATH '$.date',c BIGINT PATH '$.clicks',n BIGINT PATH '$.impressions',pos DECIMAL(18,12) PATH '$.position'"
            :"label VARCHAR(4096) CHARACTER SET utf8mb4 PATH '$[0]',c BIGINT PATH '$[1]',n BIGINT PATH '$[2]',pos DECIMAL(18,12) PATH '$[3]'";
        $ratio='CAST(j.c AS DECIMAL(45,29))*100/NULLIF(j.n,0)';
        $sort=['label'=>$set==='pages'?'j.ord':'j.label COLLATE utf8mb4_unicode_ci','clicks'=>'j.c',
            'impressions'=>'j.n','ctr'=>$ratio,'position'=>'j.pos'];
        $order=$grid->order($sort,'j.ord ASC');
        if(in_array($grid->sort,['ctr','position'],true))$order='(j.n=0) ASC, '.$order;
        $decimal=$lang==='en'?'.':',';
        $ctr="IF(j.n=0,'—',CONCAT(CAST(($ratio) AS DECIMAL(7,2)),'%'))";
        $position="IF(j.pos IS NULL,'—',CAST(j.pos AS DECIMAL(7,2)))";
        $label="REPLACE(REPLACE(REPLACE(j.label,CHAR(10),'↵'),CHAR(13),'␍'),CHAR(9),'⇥')";
        $params=$scope;
        $where=($mode==='all'?'':' AND '.$options[$mode][1]).$grid->filter([$label,'j.c','j.n',$ctr,$position,
            "REPLACE($ctr,'.',',')","REPLACE($position,'.',',')"],$params);
        $sql="SELECT j.*, $ctr AS ctr, $position AS position_text,COUNT(*) OVER() AS total
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$path' COLUMNS(ord FOR ORDINALITY,$fields)) j"
            .ReportDetailGrid::WHERE."
            AND r.service_id='gsc' AND BINARY (r.report_json->>'$.detail.gsc_table.version')='gsc-project-tables-v1'
            $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $stmt=$db->prepare($sql);
        $stmt->execute($params);
        $rows='';
        $total=0;
        $warning=$tr('Проверьте URL','Перевірте URL','Check URL');
        while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $rows.='<tr data-row-id="'.(int)$row['ord'].'"><td class="google-metric-url">'
                .self::label($row['label'],$set==='pages',$warning).'</td>';
            foreach(['c','n','ctr','position_text'] as $metric){
                $rows.='<td class="google-metric-number">'.self::e(str_replace('.',$decimal,(string)$row[$metric])).'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment)
            return self::render($db,$scope,$lang,['detail_page'=>1]+$input,$counts);
        $notice='<nav class="gsc-tabs" data-active-set="'.$set.'" data-active-mode="'.$mode.'" aria-label="Search Console">';
        foreach($sets as $name=>$text){
            if(empty($counts[$name]))continue;
            $href='?'.http_build_query(['detail_set'=>$name,'detail_mode'=>'all']+$base).'#detail_rows';
            $notice.='<a href="'.self::e($href).'" data-grid-set="'.$name.'"'.($name===$set?' aria-current="true"':'')
                .'>'.$text.' <span>'.(int)$counts[$name].'</span></a>';
        }
        $notice.='</nav><div class="gsc-filter"><strong>'.$caption.'</strong>';
        foreach($options as $key=>[$title]){
            $target=$mode===$key?'all':$key;
            $href='?'.http_build_query(['detail_mode'=>$target,'detail_q'=>$grid->search,'detail_sort'=>$grid->sort,
                'detail_dir'=>strtolower($grid->direction)]+$base).'#detail_rows';
            $notice.='<a data-grid-mode="'.$key.'" href="'.self::e($href).'"'.($mode===$key?' aria-current="true"':'').'>'
                .self::e($title).($mode===$key?' ×':'').'</a>';
        }
        $notice.='</div>';
        $table=$grid->liveTable($base,$total,'Search Console',$columns,$rows,$tr('Совпадений нет.','Збігів немає.','No matches.'),
            $tr('Поиск по вкладке','Пошук на вкладці','Search this tab'),$notice);
        if($grid->fragment)return $table;
        $note=$tr('Итоги проекта взяты из вкладки «Даты». Вкладки нельзя суммировать. Названия и запросы показаны на языке выгрузки.',
            'Підсумки проєкту взято з вкладки «Дати». Дані вкладок не можна додавати. Назви й запити показано мовою експорту.',
            'Project totals come from Dates. Do not add figures from different tabs. Labels and queries retain the language of the export.');
        return '<section class="service-evidence" data-report-detail="'.$scope[3].'"><h4>Google Search Console</h4><p>'
            .$note.'</p>'.$table.'</section>';
    }
}
