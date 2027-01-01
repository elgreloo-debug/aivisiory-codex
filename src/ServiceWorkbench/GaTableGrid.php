<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/ReportDetailGrid.php';

final class GaTableGrid
{
    public static function render(\PDO $db,array $scope,string $lang,array $input,bool $landing):string
    {
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $escape=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $base=['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang];
        $keys=$tr('Ключевые события','Ключові події','Key events');
        $notice='';
        $fields="ord FOR ORDINALITY,label VARCHAR(4096) CHARACTER SET utf8mb4 PATH '$[0]',n BIGINT PATH '$[1]',events BIGINT PATH '$[2]'";
        $blank=$tr('Без названия','Без назви','Untitled');
        if($landing){
            $caption=$tr('Страницы входа','Сторінки входу','Landing pages');
            $hint=$tr('Путь, число или статус','Шлях, число або статус','Path, number or status');
            $note=$tr('Все каналы. Сеансы с событием рассчитаны по доле из файла GA4. Прочерк означает, что показатели в строке расходятся.',
                'Усі канали. Сеанси з подією обчислено за часткою з файлу GA4. Риска означає, що показники в рядку не узгоджуються.',
                'All channels. Sessions with a key event are calculated from the rate in the GA4 file. A dash marks inconsistent data.');
            $labels=['assigned'=>$tr('Согласовано','Узгоджено','Consistent'),'unknown'=>$tr('Без пути','Без шляху','No path'),
                'fractional'=>$tr('Дробное число сеансов','Дробова кількість сеансів','Fractional sessions'),
                'excess'=>$tr('Сеансов больше, чем событий','Сеансів більше, ніж подій','More sessions with events than events'),
                'no_sessions'=>$tr('События без сеансов','Події без сеансів','Events without sessions')];
            $columns=['path'=>$tr('Путь','Шлях','Path'),'sessions'=>$tr('Сеансы','Сеанси','Sessions'),
                'keys'=>$keys,'converted'=>$tr('Сеансы с событием','Сеанси з подією','Sessions with a key event'),
                'status'=>$tr('Статус','Статус','Status')];
            $fields.=",converted BIGINT PATH '$[3]',reason VARCHAR(16) PATH '$[4]'";
            $label="IF(j.label='(not set)',".$db->quote($labels['unknown']).",j.label) COLLATE utf8mb4_unicode_ci";
            $status=Grid::eventLabels($db,'j.reason',$labels);
            $sort=['path'=>$label,'sessions'=>'j.n','keys'=>'j.events','converted'=>'j.converted','status'=>$status];
            $filter=[$label,'j.label','j.n','j.events',"COALESCE(CAST(j.converted AS CHAR),'—')",$status];
            $input['detail_sort']??='sessions';
        }else{
            $caption=$tr('Заголовки страниц','Заголовки сторінок','Page titles');
            $hint=$tr('Заголовок или число','Заголовок або число','Title or number');
            $note=$tr('Один заголовок может объединять несколько URL. В файле нет числа сеансов по страницам.',
                'Один заголовок може об’єднувати кілька URL. У файлі немає кількості сеансів за сторінками.',
                'One title can represent multiple URLs. This file has no session counts per page.');
            $columns=['title'=>$tr('Заголовок','Заголовок','Title'),'views'=>$tr('Просмотры','Перегляди','Views'),
                'events'=>$tr('События','Події','Events'),'keys'=>$keys];
            $fields.=",raw_keys VARCHAR(22) PATH '$[3]'";
            $label="IF(OCTET_LENGTH(j.label)=0 OR BINARY j.label='(not set)',".$db->quote($blank).",j.label) COLLATE utf8mb4_unicode_ci";
            $sort=['title'=>$label,'views'=>'j.n','events'=>'j.events','keys'=>'CAST(j.raw_keys AS DECIMAL(21,10))'];
            $filter=[$label,'j.label','j.n','j.events','j.raw_keys',"REPLACE(j.raw_keys,'.',',')"];
            $input['detail_sort']??='views';
        }
        $grid=Grid::live($input,$lang,20,$columns,'detail',in_array($input['detail_sort'],['title','path','status'],true)?'asc':'desc');
        $order=$grid->order($sort,'j.ord ASC');
        if($grid->sort==='converted')$order='(j.converted IS NULL) ASC, '.$order;
        $params=$scope;
        if($landing){
            $zero=$tr('100+ сеансов без событий','100+ сеансів без подій','100+ sessions without key events');
            $issues=$tr('Расхождения','Розбіжності','Inconsistent rows');
            $notice='<div class="ga-presets">';
            foreach([''=>$tr('Все строки','Усі рядки','All rows'),$zero=>$zero,$issues=>$issues] as $term=>$text){
                $href='?'.http_build_query($base+['detail_q'=>$term,'detail_sort'=>$grid->sort,
                    'detail_dir'=>strtolower($grid->direction)]).'#detail_rows';
                $notice.='<a data-grid-preset="'.$escape($term).'" href="'.$escape($href).'"'
                    .($grid->search===$term?' aria-current="true"':'').'>'.$escape($text).'</a>';
            }
            $notice.='</div>';
            $where=match($grid->search){
                $zero=>" AND j.n>=100 AND j.events=0 AND j.reason='assigned'",
                $issues=>" AND j.converted IS NULL",
                default=>$grid->filter($filter,$params)
            };
        }else $where=$grid->filter($filter,$params);
        $kind=$landing?'landing':'titles';
        $sql="SELECT j.*,COUNT(*) OVER() AS total FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.detail.ga_table.rows[*]' COLUMNS($fields)) j"
            .ReportDetailGrid::WHERE."
            AND r.service_id='ga4' AND BINARY (r.report_json->>'$.detail.ga_table.kind')='$kind'
            $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $stmt=$db->prepare($sql);
        $stmt->execute($params);
        $rows='';
        $total=0;
        while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $name=in_array($row['label'],['','(not set)'],true)?($landing?$labels['unknown']:$blank):$row['label'];
            $rows.='<tr data-row-id="'.(int)$row['ord'].'"><td class="google-metric-url">'.$escape($name)
                .'</td><td class="google-metric-number">'.(int)$row['n'].'</td><td class="google-metric-number">'.(int)$row['events'].'</td>';
            if($landing){
                $rows.='<td class="google-metric-number">'.($row['converted']===null?'—':(int)$row['converted']).'</td><td>'
                    .$escape($labels[$row['reason']]??'—').'</td>';
            }else{
                $raw=$row['raw_keys'];
                $value=str_contains($raw,'.')?rtrim(rtrim($raw,'0'),'.'):$raw;
                $rows.='<td class="google-metric-number">'.$escape($lang==='en'?$value:str_replace('.',',',$value)).'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment)
            return self::render($db,$scope,$lang,['detail_page'=>1]+$input,$landing);
        $table=$grid->liveTable($base,$total,$caption,$columns,$rows,$tr('Совпадений нет.','Збігів немає.','No matches.'),$hint,$notice);
        if($grid->fragment)return $table;
        return '<section class="service-evidence" data-report-detail="'.$scope[3].'"><h4>'.$caption.'</h4><p>'.$note.'</p>'.$table.'</section>';
    }
}
