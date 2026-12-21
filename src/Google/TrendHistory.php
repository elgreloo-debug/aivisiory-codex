<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;

// Browser observations are private notes, never a trusted source for scoring or billing.
final class TrendHistory
{
    private const KIND = 80; // Private comparison, outside the scheduled research types.
    private const GROUPS = ['', 'events', 'near-top', 'no-clicks'];

    public static function run(\PDO $db, int $tenant, int $project, int $user, array $input): array
    {
        $source=$input['source']??null;
        $key=$input['key']??null;
        $days=$input['days']??null;
        $group=$input['group']??null;
        $action=$input['trend']??null;
        if (!in_array($source,['ga4','gsc'],true) || !is_string($key) || $key==='' ||
            !in_array($days,['28','90'],true) || !in_array($group,self::GROUPS,true) ||
            !in_array($action,['save','list'],true)) throw new \InvalidArgumentException();
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$tenant,$user,$project,true);
            $args=[$tenant,$project,$user,$source];
            $choice=$db->prepare('SELECT resource_key FROM project_report_choices
                WHERE tenant_id=? AND project_id=? AND user_id=? AND source=? FOR UPDATE');
            $choice->execute($args);
            if ($choice->fetchColumn()!==$key) throw new \RuntimeException('FORBIDDEN');
            $host=$db->prepare('SELECT hostname FROM projects WHERE tenant_id=? AND id=?');
            $host->execute([$tenant,$project]);
            $scope=[$tenant,$user,$project,$host->fetchColumn(),self::KIND];
            $series=self::series($scope,$source,$key,$days,$group);
            if ($action==='save') self::write($db,$scope,$series,$input);
            $q=$db->prepare("SELECT payload FROM research_history
                WHERE tenant_id=? AND user_id=? AND project_id=? AND hostname=? AND kind=?
                AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.series'))=? ORDER BY id DESC LIMIT 12");
            $q->execute([...$scope,$series]);
            $rows=[];
            foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $json) {
                $row=json_decode($json,true,8,JSON_THROW_ON_ERROR);
                unset($row['series']);
                $rows[]=$row;
            }
            $db->commit();
            return $rows;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private static function series(array $scope,string $source,string $key,string $days,string $group): string
    {
        return hash('sha256',json_encode([...$scope,$source,$key,$days,$group],JSON_THROW_ON_ERROR));
    }

    private static function requestHash(string $series,string $day): string
    {
        return hash('sha256',"google-trend/$series/$day",true);
    }

    // Look up only seven UTC days via the unique request_hash index.
    public static function alerts(\PDO $db,int $tenant,int $project,int $user): array
    {
        $active=\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$tenant,$user,$project);
        if (!$active) return [];
        $scope=[$tenant,$user,$project,$active['hostname'],self::KIND];
        $seriesMap=$hashes=[];
        $today=new \DateTimeImmutable('today',new \DateTimeZone('UTC'));
        foreach (ProjectReports::choices($db,$tenant,$project,$user) as $source=>$key) {
            if (!in_array($source,['gsc','ga4'],true)) continue;
            foreach (['28','90'] as $days) foreach (self::GROUPS as $group) {
                $series=self::series($scope,$source,$key,$days,$group);
                $seriesMap[$series]=compact('source','days','group');
                for ($i=0;$i<7;$i++) {
                    $hashes[]=self::requestHash($series,$today->modify("-$i days")->format('Y-m-d'));
                }
            }
        }
        if (!$hashes) return [];
        $marks=implode(',',array_fill(0,count($hashes),'?'));
        $q=$db->prepare("SELECT payload FROM research_history
            WHERE tenant_id=? AND user_id=? AND project_id=? AND hostname=? AND kind=?
            AND request_hash IN ($marks) ORDER BY id DESC");
        $q->execute([...$scope,...$hashes]);
        $alerts=[];
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $json) {
            $row=json_decode($json,true,8,JSON_THROW_ON_ERROR);
            $series=$row['series'];
            if (!isset($seriesMap[$series])) continue;
            $meta=$seriesMap[$series];
            unset($seriesMap[$series]); // A recovery supersedes every older warning.
            $before=$row['previous_value'];
            $loss=$before-$row['current_value'];
            if ($before>=20 && $loss*5 >= $before) {
                unset($row['series']);
                $alerts[]=$meta+$row;
            }
        }
        return $alerts;
    }

    private static function write(\PDO $db, array $scope, string $series, array $input): void
    {
        $end=$input['period_end']??'';
        if (!is_string($end)||!preg_match('/^20\d\d-\d\d-\d\d$/D',$end)
            ||!checkdate((int)substr($end,5,2),(int)substr($end,8,2),(int)substr($end,0,4))
            ||$end>gmdate('Y-m-d')) throw new \InvalidArgumentException();
        $values=[];
        foreach (['total','matched','falling','rising','before','now','limited'] as $field) {
            $v=$input[$field]??null;
            $max=match($field){'before','now'=>9007199254740991,'limited'=>1,default=>10000000};
            if (!is_string($v)||!preg_match('/^(0|[1-9]\d{0,15})$/D',$v)||(int)$v>$max)
                throw new \InvalidArgumentException();
            $values[]=(int)$v;
        }
        [$total,$matched,$down,$up,$before,$now,$limited]=$values;
        if (!$matched||$matched>$total||$down+$up>$matched||$down>$before||$up>$now||
            (!$down&&$now-$before<$up)||(!$up&&$before-$now<$down)||($total>$matched&&!$limited))
            throw new \InvalidArgumentException();
        $day=gmdate('Y-m-d');
        $row=['series'=>$series,'saved_day'=>$day,'period_end'=>$end,'total_pages'=>$total,
            'matched_pages'=>$matched,'falling'=>$down,'rising'=>$up,'previous_value'=>$before,
            'current_value'=>$now,'limited'=>$limited];
        $payload=json_encode($row,JSON_THROW_ON_ERROR);
        $q=$db->prepare('INSERT INTO research_history
            (tenant_id,user_id,project_id,hostname,kind,payload,request_hash)
            VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=?');
        $q->execute([...$scope,$payload,self::requestHash($series,$day),$payload]);
    }
}
