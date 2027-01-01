<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/Input.php';
require_once __DIR__.'/ReportDetailGrid.php';
require_once __DIR__.'/RecommendationPolicy.php';
require_once __DIR__.'/ReportLocale.php';
require_once __DIR__.'/OpportunityRows.php';

/** Responses matched to links in a supplied HTML document. This view never visits the links. */
final class LinkResponseGrid
{
    public static function eligible(array $saved):bool
    {
        $r=$saved['result']??[];
        $d=$r['detail']??[];
        $analysis=$d['link_response_analysis']??[];
        $rows=$analysis['observations']??null;
        return ($saved['service_id']??null)==='broken_links'&&($r['service']??null)==='broken_links'
            &&($saved['state']??'PARTIAL')==='PARTIAL'&&($r['status']??null)==='PARTIAL'
            &&($r['source']??null)==='USER_SUPPLIED_HTML'&&($saved['source']??$r['source'])===$r['source']
            &&($analysis['source']??null)==='USER_IMPORTED_DATA'&&!isset($d['groq_import_receipt'])&&!isset($d['provider_execution'])
            &&is_array($rows)&&array_is_list($rows)&&count($rows)>0&&count($rows)<=200
            &&is_array($d['broken_links']??null)&&array_is_list($d['broken_links']);
    }

    /** Trim only duplicates that can be reconstructed from the same stored HTTP observations. */
    public static function compact(array $saved):array
    {
        if(!self::eligible($saved))return $saved;
        $r=$saved['result'];
        $d=$r['detail'];
        $analysis=$d['link_response_analysis'];
        $rows=$analysis['observations'];
        $bad=$d['broken_links'];
        if(($analysis['broken_links']??null)!==$bad||!is_array($r['recommendations']??null)||!is_array($r['checks']??null))return $saved;
        $all=$missing=$internal=[];
        foreach($rows as $item){
            $key=$item['url']??null;
            if(!is_string($key)||$key===''||isset($all[$key])||!is_bool($item['internal']??null))return $saved;
            $all[$key]=true;
            if($item['internal'])$internal[]=$item;
            if(($item['classification']??null)==='NOT_FOUND')$missing[$key]=$item;
        }
        $index=[];
        foreach($bad as $item){
            $key=$item['url']??null;
            if(!is_string($key)||!isset($missing[$key])||array_intersect_key($item,$missing[$key])!==$missing[$key])return $saved;
            $index[$key]=$item;
            unset($missing[$key]);
        }
        if($missing)return $saved;
        $checks=$advice=$index;
        $keptChecks=$keptRecs=[];
        foreach($r['checks'] as $check){
            $code=$check['code']??'';
            if($code==='BROKEN_LINK_TARGET'){
                $item=$check['evidence']??[];
                $key=$item['url']??null;
                if(!is_string($key)||($checks[$key]??null)!==$item)return $saved;
                unset($checks[$key]);
                continue;
            }
            if(in_array($code,['A21','E08'],true)&&($check['evidence']['observations']??null)===($code==='A21'?$rows:$internal))
                unset($check['evidence']['observations']);
            $keptChecks[]=$check;
        }
        foreach($r['recommendations'] as $rec){
            if(($rec['evidence']['rule']??null)!=='BROKEN_LINK_TARGET'){$keptRecs[]=$rec;continue;}
            $item=$rec['evidence']['observations']??[];
            $key=$item['url']??null;
            if(!is_string($key)||($advice[$key]??null)!==$item)return $saved;
            unset($advice[$key]);
        }
        if($checks||$advice)return $saved;
        foreach(['A21'=>$rows,'E08'=>$internal] as $code=>$subset){
            if(($d['link_response_factor_observations'][$code]['evidence']['observations']??null)===$subset)
                unset($d['link_response_factor_observations'][$code]['evidence']['observations']);
        }
        unset($d['link_response_analysis']['observations'],$d['link_response_analysis']['broken_links'],$d['broken_links']);
        $saved['detail_grid']=['key'=>'link_responses','count'=>count($rows),'checks_count'=>count($r['checks'])];
        if($bad)$saved['detail_grid']['recommendations_count']=count($r['recommendations']);
        $r['checks']=$keptChecks;
        $r['recommendations']=$keptRecs;
        $r['detail']=$d;
        $saved['result']=$r;
        unset($saved['presentation']['recommendations']);
        return $saved;
    }

    public static function render(\PDO $db,array $scope,string $lang,array $input):string
    {
        [,,$project,$id]=$scope;
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'ua','uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $caption=$tr('Проверка ссылок','Перевірка посилань','Link checks');
        $labels=[
            'NOT_FOUND'=>$tr('Не найдено','Не знайдено','Not found'),
            'AVAILABLE'=>$tr('Доступно','Доступно','Available'),
            'ACCESS_RESTRICTED'=>$tr('Доступ ограничен','Доступ обмежено','Restricted access'),
            'RATE_LIMITED'=>$tr('Лимит запросов','Ліміт запитів','Rate limited'),
            'SERVER_ERROR'=>$tr('Ошибка сервера','Помилка сервера','Server error'),
            'REDIRECT_UNVERIFIED'=>$tr('Перенаправление','Перенаправлення','Redirect'),
            'unknown'=>$tr('Нет подтверждения','Немає підтвердження','Unverified'),
        ];
        $kinds=['1'=>$tr('Внутренняя','Внутрішнє','Internal'),'0'=>$tr('Внешняя','Зовнішнє','External')];
        $columns=['url'=>$tr('Адрес ссылки','Адреса посилання','Link URL'),'status'=>'HTTP',
            'result'=>$tr('Результат','Результат','Result'),'kind'=>$tr('Тип','Тип','Type'),
            'occurrences'=>$tr('На странице','На сторінці','Occurrences'),'position'=>$tr('№ первой ссылки','№ першого посилання','First position'),
            'date'=>$tr('Дата проверки','Дата перевірки','Checked')];
        $input['detail_sort']??='occurrences';
        $grid=Grid::live($input,$lang,20,$columns,'detail');
        $fields=['url'=>'j.url','status'=>'j.http_code','result'=>Grid::eventLabels($db,'j.outcome',$labels),
            'kind'=>'CASE j.is_internal WHEN 1 THEN '.$db->quote($kinds[1]).' WHEN 0 THEN '.$db->quote($kinds[0]).' END','occurrences'=>'b.hits','position'=>'b.first_pos',
            'date'=>"REPLACE(REPLACE(j.at_utc,'T',' '),'Z',' UTC')"];
        $params=$scope;
        $filter=$grid->filter([...array_values($fields),'j.at_utc'],$params);
        $order=$grid->order($fields,'j.seq ASC');
        if(in_array($grid->sort,['occurrences','position'],true))$order='('.$fields[$grid->sort].' IS NULL), '.$order;
        $sql="SELECT j.seq,j.url,j.http_code,j.outcome,j.is_internal,j.at_utc,b.hits,b.first_pos,COUNT(*) OVER() AS total
            FROM service_runs r".ReportDetailGrid::SCOPE."
            JOIN JSON_TABLE(r.report_json,'$.detail.link_response_analysis.observations[*]' COLUMNS(
                seq FOR ORDINALITY,url TEXT PATH '$.url',http_code INT PATH '$.status',outcome VARCHAR(40) PATH '$.classification',
                is_internal TINYINT PATH '$.internal',at_utc VARCHAR(40) PATH '$.observed_at')) j ON TRUE
            LEFT JOIN JSON_TABLE(r.report_json,'$.detail.broken_links[*]' COLUMNS(
                url TEXT PATH '$.url',hits INT PATH '$.link_occurrences',first_pos INT PATH '$.first_link_position')) b
                ON j.outcome='NOT_FOUND' AND BINARY b.url=BINARY j.url".
            ReportDetailGrid::WHERE." AND r.service_id='broken_links' $filter ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $q=$db->prepare($sql);
        $q->execute($params);
        $window=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!$window&&$grid->page>1&&!$grid->fragment)
            return self::render($db,$scope,$lang,['detail_page'=>'1','detail_blocks'=>'1']+$input);
        $advice=self::advice($db,$scope,$lang,$window);
        $rows='';
        foreach($window as $row){
            $seq=(int)$row['seq'];
            $stamp=(string)$row['at_utc'];
            $rows.='<tr data-row-id="'.$seq.'"><td class="opportunity-query">'.ReportDetailGrid::importedLink($row['url'])
                .($advice[$seq]??'').'</td><td><span class="link-status '.($row['outcome']==='NOT_FOUND'?'missing':($row['outcome']==='AVAILABLE'?'available':'uncertain')).'">'.(int)$row['http_code'].'</span></td><td>'.$e($labels[$row['outcome']]??$labels['unknown'])
                .'</td><td class="link-origin">'.$e($kinds[$row['is_internal']]??'—').'</td><td>'.$e($row['hits']??'—').'</td><td>'.$e($row['first_pos']??'—')
                .'</td><td><time datetime="'.$e($stamp).'">'.$e(str_replace(['T','Z'],[' ',' UTC'],$stamp)).'</time></td></tr>';
        }
        $table=$grid->liveTable(['project_id'=>$project,'service_report_id'=>$id,'lang'=>$lang],(int)($window[0]['total']??0),
            $caption,$columns,$rows,$tr('Нет строк.','Немає рядків.','No rows.'),
            $tr('Адрес или код','Адреса або код','URL or code'));
        if($grid->fragment)return $table;
        $note=$tr('Данные из загруженных ответов HTTP. Для 404 и 410 показаны число ссылок на странице и порядковый номер первой ссылки.',
            'Дані із завантажених відповідей HTTP. Для 404 і 410 наведено кількість посилань на сторінці та порядковий номер першого посилання.',
            'Based on imported HTTP responses. For 404 and 410, the table shows how many times the link appears and its first position on the page.');
        return '<section class="service-evidence" data-report-detail="'.$id.'"><h4>'.$caption.'</h4><p>'.$note.'</p>'.$table.'</section>';
    }

    /** Advice is sorted separately from observations. Match the full case-sensitive URL and verify the capture. */
    private static function advice(\PDO $db,array $scope,string $lang,array $rows):array
    {
        [,,$project,$id]=$scope;
        $targets=[];
        foreach($rows as $row)if($row['outcome']==='NOT_FOUND')$targets[$row['url']]=$row;
        if(!$targets)return [];
        $slots=implode(',',array_fill(0,count($targets),'?'));
        $sql="SELECT JSON_EXTRACT(r.report_json,CONCAT('$.recommendations[',a.seq-1,']'))
            FROM service_runs r".ReportDetailGrid::SCOPE."
            JOIN JSON_TABLE(r.report_json,'$.recommendations[*]' COLUMNS(
                seq FOR ORDINALITY,rule_code VARCHAR(60) PATH '$.evidence.rule',
                url TEXT PATH '$.evidence.observations.url')) a ON TRUE".
            ReportDetailGrid::WHERE." AND r.service_id='broken_links' AND a.rule_code='BROKEN_LINK_TARGET'
                AND BINARY a.url IN ($slots)";
        $q=$db->prepare($sql);
        $q->execute([...$scope,...array_keys($targets)]);
        $out=[];
        while(($raw=$q->fetchColumn())!==false){
            $rec=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            $item=$rec['evidence']['observations']??[];
            $row=$targets[$item['url']??'']??null;
            if(!$row||($item['status']??null)!==(int)$row['http_code']||($item['observed_at']??null)!==$row['at_utc']
                ||($item['link_occurrences']??null)!==(int)$row['hits']||($item['first_link_position']??null)!==(int)$row['first_pos']
                ||($item['internal']??null)!==(bool)$row['is_internal']||($item['classification']??null)!=='NOT_FOUND')continue;
            $signal=RecommendationPolicy::signal('broken_links','BROKEN_LINK_TARGET',$item,'USER_IMPORTED_DATA',$row['at_utc']);
            $position=(int)$row['seq'];
            $out[$position]=OpportunityRows::render(ReportLocale::recommendation($rec,$lang,$signal),$project,$id,$position,$lang);
        }
        return $out;
    }
}
