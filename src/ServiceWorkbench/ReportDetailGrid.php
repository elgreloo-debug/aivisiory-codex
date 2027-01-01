<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';
require_once __DIR__.'/DeclineObservations.php';
require_once __DIR__.'/MetricText.php';

/** Project access is checked by the controller and again in each scoped report query. */
final class ReportDetailGrid
{
    private const SETS=[
        'decline_detection'=>'alerts',
        'revenue_attribution'=>'allocations',
        'rank_tracking'=>'observations',
    ];
    private const SCOPE=" JOIN projects p ON p.id=r.project_id AND p.tenant_id=r.tenant_id AND p.archived_at IS NULL
        JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id
            AND pm.user_id=r.user_id AND pm.revoked_at IS NULL
        JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL";
    private const WHERE=" WHERE r.tenant_id=? AND r.user_id=? AND r.project_id=? AND r.id=?
        AND BINARY (r.report_json->>'$.service')=BINARY r.service_id
        AND BINARY (r.report_json->>'$.source')=BINARY r.source";

    public static function eligible(?array $saved):bool
    {
        $key=self::SETS[$saved['service_id']??'']??null;
        return $key!==null&&!empty($saved['result']['detail'][$key]);
    }

    private static function escape(mixed $value):string
    {
        return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function render(\PDO $db,int $tenant,int $user,int $project,int $id,string $lang,array $input):string
    {
        if(min($tenant,$user,$project,$id)<1)throw new \InvalidArgumentException('INVALID_REPORT');
        $scope=[$tenant,$user,$project,$id];
        $meta=$db->prepare("SELECT r.service_id,r.report_json->>'$.detail.currency' AS currency,
            r.report_json->>'$.detail.model' AS model,r.report_json->>'$.detail.source_label' AS source_label
            FROM service_runs r".self::SCOPE.self::WHERE.' LIMIT 1');
        $meta->execute($scope);
        $record=$meta->fetch(\PDO::FETCH_ASSOC);
        $service=$record['service_id']??'';
        if(!isset(self::SETS[$service]))throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $e=self::escape(...);
        $before=$after=$unit='';
        if($service==='decline_detection'){
            $columns=DeclineObservations::labels($lang);
            $caption=$columns['caption'];
            unset($columns['caption']);
            $class='decline-observations';
            $before='<h4>'.$e($caption).'</h4>';
            $numeric=['previous','current','change_percent','comparison_days'];
        }elseif($service==='revenue_attribution'){
            $labels=MetricText::labels($lang);
            $columns=['url'=>$labels['url'],'channel'=>$labels['channel'],'revenue_cents'=>$labels['attributed_revenue']];
            $numeric=['revenue_cents'];
            $unit=' '.$labels['minor_currency_units'].' '.($record['currency']??'');
            $model=$record['model']??'';
            $caption=$labels['attribution_model'].': '.($labels[$model]??$model);
            $class='allocation-evidence';
            $before='<h4>'.$e($labels['allocation_breakdown']).'</h4><p>'.$e($caption).'</p>';
        }else{
            $caption=$tr('Снимок SERP из импорта','Імпортований знімок SERP','Imported SERP snapshot');
            $columns=['position'=>$tr('Позиция','Позиція','Position'),'url'=>'URL',
                'title'=>$tr('Заголовок','Заголовок','Title'),'snippet'=>$tr('Фрагмент','Фрагмент','Snippet'),
                'features'=>$tr('Особенности результата','Особливості результату','Result features')];
            $numeric=['position'];
            $class='service-evidence';
            $source=($record['source_label']??'')?:$tr('Импортировано пользователем','Імпортовано користувачем','User import');
            $before='<h4>'.$e($caption).'</h4><p>'.$e($tr('Подпись источника','Мітка джерела','Source label')).': '.$e($source).'</p>';
            $after='<small class="muted">'.$e($tr(
                'Позиции и описания взяты из загруженной выдачи. Независимая проверка не проводилась. Каждая пара позиции и URL учитывается один раз. Отсутствие адреса в файле ничего не говорит о других результатах поиска.',
                'Позиції й описи взято із завантаженої видачі. Незалежної перевірки не проводили. Кожну пару позиції та URL враховано один раз. Відсутність адреси у файлі не дає відомостей про інші результати пошуку.',
                'Positions and descriptions come from the uploaded search results and have not been independently verified. Each position and URL pair counts once. A missing URL may still appear in other searches.'
            )).'</small>';
        }
        $sorts=['original'=>$tr('Исходный порядок','Початковий порядок','Original order')]+$columns;
        $grid=Grid::live($input,$lang,20,$sorts,'detail','asc');
        // Column and path names come only from the finite sets above. Project, owner, search
        // and report identifiers are always bound parameters. Never deserialize the entire
        // report for an AJAX page. Only the requested window is sent to PHP.
        $path='$.detail.'.self::SETS[$service];
        $rowPath="CONCAT('{$path}[',d.seq-1,']')";
        $fields=['seq FOR ORDINALITY'];
        $order=['original'=>'d.seq'];
        $search=[];
        foreach(array_keys($columns) as $index=>$key){
            if($key==='features'){
                $expr="JSON_UNQUOTE(JSON_EXTRACT(r.report_json,CONCAT($rowPath,'.features')))";
            }else{
                $fields[]="f$index LONGTEXT PATH '$.$key'";
                $expr='d.f'.$index;
            }
            $search[]=$key==='revenue_cents'?'CONCAT('.$expr.','.$db->quote($unit).')':$expr;
            $order[$key]=in_array($key,$numeric,true)?($key==='revenue_cents'?"CAST($expr AS SIGNED)":"($expr+0e0)"):$expr;
        }
        $from=' FROM service_runs r'.self::SCOPE." CROSS JOIN JSON_TABLE(r.report_json,'{$path}[*]' COLUMNS(".
            implode(',',$fields).')) d'.self::WHERE.' AND r.service_id=?';
        $params=[...$scope,$service];
        $from.=$grid->filter($search,$params);
        $sql="SELECT d.seq,JSON_EXTRACT(r.report_json,$rowPath) AS datum,COUNT(*) OVER() AS total".$from.
            ' ORDER BY '.$grid->order($order,'d.seq ASC').' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
        $statement=$db->prepare($sql);
        $statement->execute($params);
        $rows='';
        $total=0;
        while($entry=$statement->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$entry['total'];
            $row=json_decode($entry['datum'],true,32,JSON_THROW_ON_ERROR);
            $rows.='<tr data-row-id="'.(int)$entry['seq'].'">';
            foreach($columns as $key=>$label){
                $value=$row[$key]??'—';
                if($key==='features')$value=is_array($value)?implode(', ',$value):'—';
                if($service==='decline_detection'&&(is_int($value)||is_float($value)))$value=DeclineRecommendations::number($value);
                $cell=$e($value).($key==='revenue_cents'?$e($unit):'');
                if($key==='url'&&$service==='rank_tracking'&&preg_match('~^https?://~i',(string)$value))
                    $cell='<a rel="nofollow noreferrer" href="'.$cell.'">'.$cell.'</a>';
                $rows.='<td>'.$cell.'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment){
            return self::render($db,$tenant,$user,$project,$id,$lang,['detail_page'=>1]+$input);
        }
        $table=$grid->liveTable(['project_id'=>$project,'service_report_id'=>$id,'lang'=>$lang],$total,
            $caption,$columns,$rows,$tr('Нет строк.','Немає рядків.','No rows.'),
            $tr('Поиск по всем столбцам','Пошук у всіх стовпцях','Search all columns'));
        if($grid->fragment)return $table;
        return '<section class="'.$class.'" data-report-detail="'.$id.'">'.$before.$table.$after.'</section>';
    }
}
