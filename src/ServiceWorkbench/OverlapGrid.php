<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;

require_once __DIR__.'/Input.php';
require_once __DIR__.'/ReportDetailGrid.php';

/** A query may span hundreds of URLs. The paging unit is always a URL, not a query. */
final class OverlapGrid
{
    private const SIZE=20;

    public static function render(\PDO $db,array $scope,string $lang,array $input,array $record):string
    {
        $hasMatches=(int)$record['overlap_groups']>0;
        if(isset($input['detail_fragment'],$input['overlap_fragment']))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        if(isset($input['overlap_fragment'])&&!$hasMatches)
            throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
        $t=static fn(string $ru,string $uk,string $en):string=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $base=['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang];
        $summary=$t('Страницы по запросам','Сторінки за запитами','Pages by query');
        $matches=$t('Совпадения за день','Збіги за день','Same-day matches');
        if(isset($input['overlap_fragment']))
            return self::table($db,$scope,$base,$input,$matches,$t,true);
        $main=self::table($db,$scope,$base,$input,$summary,$t,false);
        if(isset($input['detail_fragment']))return $main;
        $html='<section class="service-evidence query-overlap" data-report-detail="'.$scope[3].'">'
            .'<h4>'.$summary.'</h4><p>'.self::e($record['period_start']).' – '.self::e($record['period_end']).'</p>'
            .'<p>'.$t(
                'Сравните страницы, получавшие показы по одному запросу. Доля рассчитана от суммы показов этих страниц, средняя позиция учитывает число показов.',
                'Порівняйте сторінки, які отримували покази за одним запитом. Частку розраховано від суми показів цих сторінок, середня позиція враховує кількість показів.',
                'Compare pages with impressions for the same query. The share uses the sum of their page impressions. Average position is weighted by impressions.'
            ).'</p>';
        if(($record['overlap_complete']??null)==='false'){
            $html.='<p class="muted">'.$t(
                'Выборка неполная. Расчёты относятся только к сохранённым строкам.',
                'Вибірка неповна. Розрахунки стосуються лише збережених рядків.',
                'This is a partial sample. Calculations cover only the saved rows.'
            ).'</p>';
        }
        if(!$hasMatches){
            return $html.'<p class="muted">'.$t(
                'По переданным данным совпадений за один день при одинаковых настройках страны и устройства нет.',
                'За наданими даними збігів за один день за однакових налаштувань країни та пристрою немає.',
                'No pages matched on the same day for the same country and device settings in the supplied data.'
            ).'</p>'.$main.'</section>';
        }
        return $html.'<p class="muted">'.$t(
                '«Да» означает, что по этому запросу было совпадение. Точные адреса и даты смотрите во второй таблице.',
                '«Так» означає, що за цим запитом був збіг. Точні адреси й дати дивіться у другій таблиці.',
                '“Yes” indicates a match for this query. The second table lists the exact URLs and dates.'
            ).'</p><div class="overlap-nav"><a href="#detail_rows">'.$summary.'</a><a href="#overlap_rows">'
            .$matches.' ↓</a></div>'.$main.'<h4>'.$matches.'</h4><p>'.$t(
                'Ниже только совпадения запроса, даты, устройства и страны. «Все» означает, что разбивки нет. Сравните назначение страниц перед изменениями. Само совпадение не доказывает потерю трафика.',
                'Нижче лише збіги запиту, дати, пристрою й країни. «Усі» означає, що розподілу немає. Порівняйте призначення сторінок перед змінами. Сам збіг не доводить втрату трафіку.',
                'Only rows with matching query, date, device and country are shown. “All” means no breakdown was provided. Compare the purpose of these pages before making changes. A match alone does not prove traffic loss.'
            ).'</p>'.self::table($db,$scope,$base,$input,$matches,$t,true).'</section>';
    }

    private static function e(string $s):string
    {
        return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    private static function table(\PDO $db,array $scope,array $base,array $input,string $title,callable $t,bool $daily):string
    {
        $prefix=$daily?'overlap':'detail';
        $lang=$base['lang'];
        $decimal=$t(',',',','.');
        $labels=['query'=>$t('Запрос','Запит','Query')];
        if($daily)$labels+=['date'=>$t('Дата','Дата','Date'),'device'=>$t('Устройство','Пристрій','Device'),
            'country'=>$t('Страна','Країна','Country')];
        $labels+=['url'=>'URL','impressions'=>$t('Показы','Покази','Impressions'),'clicks'=>$t('Клики','Кліки','Clicks'),
            ($daily?'position':'weighted_average_position')=>$t('Средняя позиция','Середня позиція','Average position')];
        if(!$daily)$labels+=['observed_days'=>$t('Дней с показами','Днів із показами','Days with impressions'),
            'impression_share_percent'=>$t('Доля показов','Частка показів','Impression share'),
            'same_context_overlap'=>$t('Совпадение за день','Збіг за день','Same-day match')];
        $input[$prefix.'_sort']??='impressions';
        $grid=Grid::live($input,$lang,self::SIZE,$labels,$prefix,'desc');
        if($grid->blocks!==1)throw new \InvalidArgumentException('INVALID_PAGE');

        $all=$t('Все','Усі','All');
        $yn=[$t('Нет','Ні','No'),$t('Да','Так','Yes')];
        $devices=['mobile'=>$t('Телефон','Телефон','Phone'),'desktop'=>$t('Компьютер',"Комп’ютер",'Desktop'),
            'tablet'=>$t('Планшет','Планшет','Tablet'),'all'=>$all];
        // Choose the paths here, never from the HTTP parameters. Flatten both levels
        // in MySQL to keep a very large single query out of the browser response.
        $group=$daily?'overlaps':'query_page_summaries';
        $outer=$daily?"day_text CHAR(10) PATH '$.date', device_name VARCHAR(20) PATH '$.device', country_name VARCHAR(20) PATH '$.country'":
            "matched TINYINT PATH '$.same_context_overlap'";
        $inner=$daily?"pos DOUBLE PATH '$.position'":
            "pos DOUBLE PATH '$.weighted_average_position', observed INT PATH '$.observed_days', share_pct DOUBLE PATH '$.impression_share_percent'";
        $fields=['query'=>'d.term','url'=>'d.address','impressions'=>'d.views_n','clicks'=>'d.clicks_n'];
        if($daily){
            $fields+=['date'=>'d.day_text','device'=>Grid::eventLabels($db,'LOWER(d.device_name)',$devices),
                'country'=>Grid::eventLabels($db,'UPPER(d.country_name)',['ALL'=>$all]),'position'=>'d.pos'];
        }else{
            $fields+=['weighted_average_position'=>'d.pos','observed_days'=>'d.observed',
                'impression_share_percent'=>'d.share_pct','same_context_overlap'=>'d.matched'];
        }
        $search=$select=[];
        $sort=$fields;
        foreach($fields as $key=>$field){
            if(in_array($key,['url','query','country','device'],true))
                $sort[$key]="CONVERT(($field) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            if($key==='same_context_overlap'){
                $field="CASE d.matched WHEN 1 THEN ".$db->quote($yn[1])." WHEN 0 THEN ".$db->quote($yn[0])." END";
            }elseif(in_array($key,['position','weighted_average_position','impression_share_percent'],true)){
                $field="CAST(CAST($field AS DECIMAL(16,2)) AS CHAR)";
                if($key==='impression_share_percent')$field="CONCAT($field,'%')";
                if($decimal===','){
                    $search[]=$field;
                    $field="REPLACE($field,'.',',')";
                }
            }
            $search[]=$field;
            $select[]="$field AS v_$key";
        }
        $params=$scope;
        $filters=$grid->filter($search,$params);
        $sql="SELECT d.group_n,d.row_n,COUNT(*) OVER() AS total,".implode(',',$select)
            ." FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.detail.{$group}[*]' COLUMNS(
             group_n FOR ORDINALITY, term LONGTEXT PATH '$.query', $outer,
             NESTED PATH '$.pages[*]' COLUMNS(
              row_n FOR ORDINALITY, address LONGTEXT PATH '$.url', views_n BIGINT PATH '$.impressions',
              clicks_n BIGINT PATH '$.clicks',$inner
             ))) d".ReportDetailGrid::WHERE."
             AND r.service_id='cannibalization' AND d.address IS NOT NULL AND d.views_n>0"
            .$filters.' ORDER BY '.$grid->order($sort,'d.group_n ASC,d.row_n ASC')
            .' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
        $statement=$db->prepare($sql);
        $statement->execute($params);
        $rows='';
        $total=0;
        while($row=$statement->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $rows.='<tr data-row-id="'.(int)$row['group_n'].'-'.(int)$row['row_n'].'">';
            foreach($labels as $key=>$label){
                $s=(string)($row['v_'.$key]??'—');
                if($key==='url'){
                    $rows.='<td class="google-metric-url">'.ReportDetailGrid::importedLink($s).'</td>';
                    continue;
                }
                $number=in_array($key,['impressions','clicks','weighted_average_position','position','observed_days','impression_share_percent'],true);
                $rows.='<td'.($number?' class="google-metric-number"':'').'>'.self::e($s).'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment){
            return self::table($db,$scope,$base,[$prefix.'_page'=>1]+$input,$title,$t,$daily);
        }
        return $grid->liveTable($base,$total,$title,$labels,$rows,$t('Нет строк.','Немає рядків.','No rows.'),
            $daily?$t('Поиск по совпадениям','Пошук за збігами','Search matches'):
                $t('Запрос или URL','Запит або URL','Query or URL'));
    }
}
