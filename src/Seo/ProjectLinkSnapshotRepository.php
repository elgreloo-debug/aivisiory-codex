<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/SiteInternalLinkGraph.php';
require_once __DIR__.'/TrustedInternalLinks.php';

/** Only capture-derived link targets. An older worker must never replace newer evidence. */
final class ProjectLinkSnapshotRepository
{
    /** Run only after committing the check. Never mark a saved check as failed because optional evidence is missing. */
    public static function capture(\PDO $db,int $tenant,int $project,int $user,int $urlId,int $checkId,array $report,array $page):bool
    {
        if(($report['source']??null)!=='LIVE_HTML')return false;
        try {
            $links=TrustedInternalLinks::extract($page['html'],$report['url'],$page['effective_url']);
            self::store($db,$tenant,$project,$user,$urlId,$report,$links,$checkId);
            return true;
        } catch(\Throwable $error){
            error_log('SEO_LINK_SNAPSHOT_WRITE_FAILED: '.get_class($error));
            return false;
        }
    }

    public static function store(\PDO $db,int $tenant,int $project,int $user,int $urlId,array $report,array $links,int $checkId):void
    {
        if(min($tenant,$project,$user,$urlId,$checkId)<1||($report['source']??null)!=='LIVE_HTML'||!is_string($report['url']??null))
            throw new \InvalidArgumentException('INVALID_CAPTURE');
        if(count($links)>20000||!array_is_list($links))throw new \InvalidArgumentException('INVALID_LINKS');
        foreach($links as $link)if(!is_string($link)||strlen($link)>2048)throw new \InvalidArgumentException('INVALID_LINK');
        $json=json_encode(array_values(array_unique($links)),JSON_THROW_ON_ERROR);
        if(strlen($json)>1000000)throw new \InvalidArgumentException('LINK_PAYLOAD_TOO_LARGE');

        // Assign check_id last. For a delayed write the duplicate-key update changes no fields.
        $sql=<<<'SQL'
            INSERT INTO seo_page_link_snapshots (tenant_id,project_id,url_id,links_json,captured_at,check_id)
            SELECT pu.tenant_id,pu.project_id,pu.id,?,CURRENT_TIMESTAMP,c.id
            FROM project_urls pu
            JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id AND p.archived_at IS NULL
            JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL
            JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL
            JOIN seo_page_checks c ON c.tenant_id=pu.tenant_id AND c.project_id=pu.project_id AND c.url_id=pu.id
                AND c.user_id=tm.user_id AND c.id=? AND c.http_status BETWEEN 200 AND 299
            WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id=? AND BINARY pu.url=BINARY ?
                AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.source'))='LIVE_HTML'
                AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.url'))=BINARY pu.url
                AND c.id=(SELECT MAX(last_check.id) FROM seo_page_checks last_check
                    WHERE last_check.tenant_id=pu.tenant_id AND last_check.project_id=pu.project_id AND last_check.url_id=pu.id)
            ON DUPLICATE KEY UPDATE
                links_json=IF(check_id IS NULL OR check_id<c.id,?,links_json),
                captured_at=IF(check_id IS NULL OR check_id<c.id,CURRENT_TIMESTAMP,captured_at),
                check_id=IF(check_id IS NULL OR check_id<c.id,c.id,check_id)
            SQL;
        $q=$db->prepare($sql);
        $q->execute([$json,$user,$checkId,$tenant,$project,$urlId,$report['url'],$json]);
        if($q->rowCount()===0)throw new \DomainException('LINK_SNAPSHOT_WRITE_NOT_CONFIRMED');
    }

    public static function graph(\PDO $db,int $tenant,int $project,int $user,array $urlIds):array
    {
        if(min($tenant,$project,$user)<1||!array_is_list($urlIds)||count($urlIds)<2||count($urlIds)>100||count(array_unique($urlIds))!==count($urlIds))
            throw new \InvalidArgumentException('INVALID_GRAPH_SELECTION');
        foreach($urlIds as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('INVALID_GRAPH_ID');
        $marks=implode(',',array_fill(0,count($urlIds),'?'));
        $sql=<<<SQL
            SELECT pu.id,pu.url,s.links_json,s.captured_at,s.check_id
            FROM project_urls pu
            JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id AND p.archived_at IS NULL
            JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL
            JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL
            JOIN seo_page_link_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id
            JOIN seo_page_checks c ON c.tenant_id=pu.tenant_id AND c.project_id=pu.project_id AND c.url_id=pu.id AND c.id=s.check_id
            WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id IN ($marks)
                AND c.http_status BETWEEN 200 AND 299 AND s.captured_at>=c.checked_at
                AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.source'))='LIVE_HTML'
                AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.url'))=BINARY pu.url
                AND c.id=(SELECT MAX(last_check.id) FROM seo_page_checks last_check
                    WHERE last_check.tenant_id=pu.tenant_id AND last_check.project_id=pu.project_id AND last_check.url_id=pu.id)
            SQL;
        $q=$db->prepare($sql);
        $q->execute([$user,$tenant,$project,...$urlIds]);
        $found=$capturedAt=$checkIds=[];
        while($row=$q->fetch(\PDO::FETCH_ASSOC)){
            $id=(int)$row['id'];
            if(isset($found[$id]))throw new \DomainException('DUPLICATE_LINK_SNAPSHOT');
            $links=json_decode((string)$row['links_json'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($links)||!array_is_list($links)||!is_string($row['captured_at']??null))
                throw new \DomainException('CORRUPT_LINK_SNAPSHOT');
            $url=(string)$row['url'];
            $found[$id]=['url'=>$url,'links'=>$links];
            $capturedAt[$url]=$row['captured_at'];
            $checkIds[$id]=(int)$row['check_id'];
        }
        if(count($found)!==count($urlIds))throw new \DomainException('LINK_SNAPSHOT_NOT_FOUND_OR_FORBIDDEN');
        $analysis=SiteInternalLinkGraph::analyze(array_map(static fn(int $id):array=>$found[$id],$urlIds));
        ksort($capturedAt,SORT_STRING);
        ksort($checkIds,SORT_NUMERIC);
        $times=array_values($capturedAt);
        sort($times,SORT_STRING);
        $analysis['snapshot_provenance']=['captured_at_by_url'=>$capturedAt,'check_id_by_url_id'=>$checkIds,
            'earliest_captured_at'=>$times[0],'latest_captured_at'=>$times[count($times)-1],'timestamps_are_database_capture_times'=>true];
        return $analysis;
    }
}
