<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Research\{Study,ProjectSignals};
require_once __DIR__.'/../Research/Study.php';
require_once __DIR__.'/../Research/ProjectSignals.php';

/** Latest private import per metric. Never add two versions or mix demo and live data. */
final class ProjectSnapshot
{
    public static function load(\PDO $db,int $tenant,int $user,int $project):array
    {
        $query=$db->prepare('SELECT h.kind,h.payload,p.hostname FROM projects p
            JOIN project_memberships m ON m.project_id=p.id AND m.tenant_id=p.tenant_id
            JOIN tenant_memberships t ON t.tenant_id=m.tenant_id AND t.user_id=m.user_id
            JOIN research_history h ON h.project_id=p.id AND h.tenant_id=p.tenant_id
              AND h.user_id=m.user_id AND h.hostname=p.hostname
            WHERE p.tenant_id=? AND p.id=? AND m.user_id=? AND p.archived_at IS NULL
              AND m.revoked_at IS NULL AND t.revoked_at IS NULL AND h.kind IN (105,14,109,15)
              AND h.id=(SELECT MAX(s.id) FROM research_history s WHERE s.project_id=p.id
                AND s.tenant_id=p.tenant_id AND s.user_id=m.user_id AND s.hostname=p.hostname AND s.kind=h.kind)');
        $query->execute([$tenant,$project,$user]);
        $result=[];
        foreach($query as $row){
            $kind=(int)$row['kind'];
            try{
                $payload=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
                if(!is_string($payload['label']??null)||!is_array($payload['rows']??null))throw new \InvalidArgumentException();
                if(str_starts_with($payload['label'],'DEMO · '))continue;
                $result[$kind]=self::daily($kind,$row['hostname'],$payload['rows']);
            }catch(\InvalidArgumentException|\JsonException|\TypeError $error){
                $result[$kind]=['invalid'=>true];
            }
        }
        return $result;
    }

    public static function daily(int $kind,string $host,array $rows):array
    {
        if($kind===15||$kind===14){
            $study=new Study($host);
            $rows=$study->run($kind,$rows)['rows'];
            if($rows==$study->run($kind,$study->examples($kind))['rows'])return [];
        }else{
            $rows=ProjectSignals::validate($kind,$host,$rows);
        }
        $days=[];
        foreach($rows as $r){
            $date=$r['date'];
            if($date>gmdate('Y-m-d'))continue;
            $key=match($kind){
                105=>[$r['url'],$r['market'],$r['engine'],$r['query']],
                14=>[$r['engine'],$r['country'],$r['language'],$r['device'],$r['query'],$r['screen'],$r['video'],$r['channel']],
                109=>[$r['url'],$r['market']],
                15=>[$r['transaction']]
            };
            // Competitor rows can repeat a query. Do not weight it multiple times.
            $key=json_encode($key,JSON_THROW_ON_ERROR);
            if($kind===14&&isset($days[$date][$key])&&$days[$date][$key]!==$r['rank'])throw new \InvalidArgumentException();
            $days[$date][$key]=match($kind){
                105=>100*(int)$r['mentioned'],14=>(int)$r['rank'],109=>(int)$r['visits'],15=>1
            };
        }
        krsort($days);
        $series=[];
        $baseline=null;
        foreach($days as $date=>$values){
            // Rank 0 means unranked. Never convert it into a top position.
            if($kind===14&&in_array(0,$values,true))break;
            ksort($values);
            // No delta across different cohorts or a missing calendar day.
            if($baseline!==null && (($kind!==15 && $baseline!==array_keys($values))
                || strtotime(array_key_last($series).' UTC')-strtotime($date.' UTC')!==86400))break;
            $baseline=array_keys($values);
            $series[$date]=round(array_sum($values)/(in_array($kind,[105,14],true)?count($values):1),1);
            if(count($series)===14)break;
        }
        return $series;
    }
}
