<?php
declare(strict_types=1);
namespace AIVisiory\Impact;

/** The caller holds the project access lock. Restrict both snapshots to the same account and URL. */
final class PageCitations
{
    public static function read(\PDO $db,int $tenant,int $user,int $project,int $url,array $query):array
    {
        [$start,$end,$nextStart,$nextEnd]=ImpactDashboard::windows($query);
        $q=$db->prepare("SELECT s.id,s.report_json,u.url FROM service_runs s
            JOIN project_urls u ON s.url_id=u.id AND s.project_id=u.project_id AND s.tenant_id=u.tenant_id
            WHERE s.tenant_id=? AND s.project_id=? AND s.user_id=? AND s.url_id=? AND s.service_id='ai_mentions'
            ORDER BY s.id DESC LIMIT 2");
        $q->execute([$tenant,$project,$user,$url]);
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $scope=['project_id'=>$project,'url_id'=>$url,'metric'=>'page_citations','source'=>'GEO',
            'before_period'=>[$start,$end],'after_period'=>[$nextStart,$nextEnd]];
        $none=$scope+['status'=>'INSUFFICIENT_DATA'];
        if(count($rows)!==2)return $none;
        $before=json_decode($rows[1]['report_json'],true,64,JSON_THROW_ON_ERROR);
        $after=json_decode($rows[0]['report_json'],true,64,JSON_THROW_ON_ERROR);
        $comparison=self::compare($before,$after,$project,$rows[0]['url'],[$start,$end],[$nextStart,$nextEnd]);
        return !$comparison?$none:$scope+['status'=>'OBSERVED_CHANGE','comparison'=>$comparison,
            'reports'=>[(int)$rows[1]['id'],(int)$rows[0]['id']]];
    }

    private static function sample(array $report,int $project,string $page,array $window):array
    {
        if(($report['project_id']??null)!==$project||($report['service']??null)!=='ai_mentions'
            ||($report['status']??null)!=='PARTIAL'||($report['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'
            ||!empty($report['detail']['data_quality']['recommendations_suppressed']))return [];
        $rows=$report['detail']['observations']??null;
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>100)return [];
        $sample=[];
        foreach($rows as $r){
            $stamp=$r['observed_at']??'';
            if(!is_string($stamp)||!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D',$stamp)
                ||substr($stamp,0,10)<$window[0]||substr($stamp,0,10)>$window[1]
                ||!is_array($r['citations']??null)||!array_is_list($r['citations'])
                ||!is_bool($r['entity_text_match']??null))return [];
            foreach(['provider','model','prompt_sha256'] as $key)if(!is_string($r[$key]??null)||$r[$key]==='')return [];
            $key=json_encode([$r['provider'],$r['model'],$r['prompt_sha256']],JSON_THROW_ON_ERROR);
            if(isset($sample[$key]))return [];
            $sample[$key]=['mentions'=>(int)$r['entity_text_match'],'links'=>(int)in_array($page,$r['citations'],true)];
        }
        ksort($sample);
        return $sample;
    }

    public static function compare(array $a,array $b,int $project,string $page,array $first,array $second):?array
    {
        if(empty($a['version'])||$a['version']!==($b['version']??null)
            ||empty($a['detail']['entity'])||$a['detail']['entity']!==($b['detail']['entity']??null))return null;
        $old=self::sample($a,$project,$page,$first);
        $new=self::sample($b,$project,$page,$second);
        if(!$old||array_keys($old)!==array_keys($new))return null;
        $result=['sample'=>count($old)];
        foreach(['mentions','links'] as $field){
            $result[$field]=[array_sum(array_column($old,$field)),array_sum(array_column($new,$field))];
        }
        return $result;
    }
}
