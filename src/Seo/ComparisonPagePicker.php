<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Ui\Grid;

/** Shared eligibility for the URL picker and submissions. A failed recheck invalidates the old links. */
final class ComparisonPagePicker
{
    // Pick the latest check first, then test eligibility. Never fall back to a success before a later failure.
    // Unknown legacy captures require a recheck. A matching timestamp alone is ambiguous.
    private const SCOPE = <<<'SQL'
        FROM project_urls pu
        JOIN projects p ON p.tenant_id=pu.tenant_id AND p.id=pu.project_id AND p.archived_at IS NULL
        JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id
            AND pm.user_id=? AND pm.revoked_at IS NULL
        JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL
        JOIN seo_page_link_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id
        JOIN seo_page_checks c ON c.id=(
            SELECT last_check.id FROM seo_page_checks last_check
            WHERE last_check.tenant_id=pu.tenant_id AND last_check.project_id=pu.project_id AND last_check.url_id=pu.id
            ORDER BY last_check.id DESC LIMIT 1
        )
        WHERE pu.tenant_id=? AND pu.project_id=?
          AND s.check_id=c.id AND c.http_status BETWEEN 200 AND 299 AND s.captured_at>=c.checked_at
          AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.source'))='LIVE_HTML'
          AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.report_json,'$.url'))=BINARY pu.url
        SQL;

    public static function rows(\PDO $db,int $tenant,int $project,int $user,Grid $grid,?int $snapshot=null):array
    {
        if($grid->limit!==20||!in_array($grid->sort,['url','date'],true)||($snapshot!==null&&$snapshot<1))
            throw new \InvalidArgumentException('INVALID_PICKER_SCOPE');
        if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
        $params=[$user,$tenant,$project];
        if($snapshot===null){
            $cursor='(SELECT MAX(id) FROM seo_page_checks WHERE tenant_id=? AND project_id=?)';
            array_unshift($params,$tenant,$project);
            $bound='';
        }else{
            $cursor=(string)$snapshot;
            $bound=' AND c.id<=?';
            $params[]=$snapshot;
        }
        $filter=$grid->filter(['pu.url','s.captured_at'],$params);
        $order=$grid->order(['url'=>'pu.url','date'=>'s.captured_at'],'pu.id DESC');
        $q=$db->prepare("SELECT pu.id,pu.url,c.id AS check_id,s.captured_at AS snapshot_at,
                COUNT(*) OVER() AS total,$cursor AS snapshot "
            .self::SCOPE.$bound.$filter." ORDER BY $order LIMIT 20 OFFSET $grid->offset");
        $q->execute($params);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Never silently replace an additional page's pinned check with a newer one. */
    public static function selectedChecks(array $others, string $json):array
    {
        $versions=json_decode($json,false,3,JSON_THROW_ON_ERROR);
        if(!is_array($versions)||count($versions)!==count($others))
            throw new \InvalidArgumentException('INVALID_CHECK_SELECTION');
        foreach($versions as $version)
            if(!is_int($version)||$version<1)throw new \InvalidArgumentException('INVALID_CHECK_SELECTION');
        return array_combine($others,$versions);
    }

    /** Resolve the draft again under current membership. No saved URLs or report content in session. */
    public static function review(\PDO $db,int $tenant,int $project,int $user,array $checks):array
    {
        $ids=array_keys($checks);
        if(count($ids)<2||count($ids)>26)throw new \InvalidArgumentException('INVALID_SELECTION');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $q=$db->prepare('SELECT pu.id,pu.url,c.id AS check_id '.self::SCOPE." AND pu.id IN ($marks)");
        $q->execute([$user,$tenant,$project,...$ids]);
        $current=$q->fetchAll(\PDO::FETCH_UNIQUE|\PDO::FETCH_ASSOC);
        $pages=[];
        foreach($checks as $id=>$check){
            $row=$current[$id]??null;
            $pages[]=$row?['id'=>(string)$id,'url'=>$row['url'],'checkId'=>(string)$row['check_id'],
                'updated'=>$check!==(int)$row['check_id']]:null;
        }
        return $pages;
    }

    /** Recheck every selected URL, including URLs no longer present in the visible page. */
    public static function assertCurrent(\PDO $db,int $tenant,int $project,int $user,int $target,int $check,array $others,?array $capturedChecks=null):void
    {
        if(min($tenant,$project,$user,$target,$check)<1||!array_is_list($others)||!$others||count($others)>25)
            throw new \InvalidArgumentException('INVALID_SELECTION');
        $ids=[$target,...$others];
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('INVALID_COMPARISON_ID');
        if(count(array_unique($ids))!==count($ids))throw new \InvalidArgumentException('DUPLICATE_COMPARISON_ID');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $q=$db->prepare('SELECT pu.id,c.id AS check_id '.self::SCOPE." AND pu.id IN ($marks)");
        $q->execute([$user,$tenant,$project,...$ids]);
        $current=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
        if($capturedChecks!==null){
            foreach($ids as $id)if(($capturedChecks[$id]??null)!==(int)($current[$id]??0))
                throw new \DomainException('COMPARISON_PAGES_CHANGED');
        }
        if(count($current)!==count($ids)||(int)($current[$target]??0)!==$check)
            throw new \DomainException('COMPARISON_PAGES_CHANGED');
    }
}
