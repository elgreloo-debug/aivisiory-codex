<?php
declare(strict_types=1);
namespace AIVisiory\Google;

require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Ui\Grid;

/** Read only the active user's saved snapshots. No provider requests. */
final class SavedSearchTable
{
    public static function render(\PDO $db,int $tenant,int $user,int $project,string $host,string $lang,array $query):string
    {
        [$title,$keyword,$position,$related,$empty]=match($lang){
            'ru'=>['Сохранённый топ-10 Google · США, компьютер','Запрос','Позиция','Связанные запросы','Сохранённых результатов пока нет.'],
            'uk'=>['Збережений топ-10 Google · США, комп’ютер','Запит','Позиція','Пов’язані запити','Збережених результатів ще немає.'],
            default=>['Saved Google Top 10 · US, desktop','Query','Position','Related searches','No saved results yet.']
        };
        $labels=['keyword'=>$keyword,'position'=>$position,'date'=>'UTC','related'=>$related];
        $grid=Grid::live($query,$lang,20,['date'=>'UTC']+$labels,'serp');
        $fields=['keyword'=>"s.report->>'$.keyword'",'date'=>'s.measured_at',
            'position'=>"CAST(NULLIF(s.report->>'$.position','null') AS UNSIGNED)",'related'=>"s.report->>'$.related'"];
        $params=[$tenant,$user,$project,$host];
        $where=' FROM google_serp_snapshots s
            JOIN projects p ON p.tenant_id=s.tenant_id AND p.id=s.project_id AND p.archived_at IS NULL
            JOIN tenant_memberships t ON t.tenant_id=s.tenant_id AND t.user_id=s.user_id AND t.revoked_at IS NULL
            JOIN project_memberships m ON m.tenant_id=s.tenant_id AND m.user_id=s.user_id
                AND m.project_id=s.project_id AND m.revoked_at IS NULL
            WHERE s.tenant_id=? AND s.user_id=? AND s.project_id=? AND BINARY s.hostname=?
                AND BINARY p.hostname=s.hostname AND s.report IS NOT NULL'.$grid->filter(array_values($fields),$params);
        $order=($grid->sort==='position'?$fields['position'].' IS NULL, ':'')
            .$grid->order($fields,'s.measured_at DESC,s.task_id DESC,s.request_hash DESC');
        $q=$db->prepare("SELECT HEX(s.request_hash) AS row_id, s.measured_at, ".$fields['keyword']." AS term, "
            .$fields['position']." AS ranking, ".$fields['related']." AS suggestions, COUNT(*) OVER() AS total"
            .$where." ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset");
        $q->execute($params);
        $total=0;
        $rows='';
        $e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        foreach($q as $row){
            $total=(int)$row['total'];
            $suggestions=json_decode($row['suggestions']??'[]',true,16,JSON_THROW_ON_ERROR);
            $rows.='<tr data-row-id="'.$row['row_id'].'"><td>'.$e($row['term']).'</td><td>'
                .$e((string)($row['ranking']??'—')).'</td><td>'.$e($row['measured_at']??'—')
                .'</td><td>'.$e(implode(', ',$suggestions??[])).'</td></tr>';
        }
        if(!$total && $grid->offset){
            $count=$db->prepare('SELECT COUNT(*)'.$where);
            $count->execute($params);
            $total=(int)$count->fetchColumn();
        }
        return $grid->liveTable(['google'=>1,'project_id'=>$project,'lang'=>$lang],$total,$title,$labels,$rows,$empty);
    }
}
