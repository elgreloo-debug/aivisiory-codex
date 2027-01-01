<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../Ui/Grid.php';

/** Compare the last two persisted checks of each URL. Never count a missing test as a fix. */
final class ProjectProgress
{
    private const COLUMNS=[
        'issues'=>'issues','url'=>'url','checked'=>'checked_at','before'=>'before_at',
        'fixed'=>'fixed','new'=>'new_issues','remaining'=>'remaining','removed'=>'removed'
    ];

    public static function page(\PDO $db,int $tenant,int $user,int $project,Grid $grid,mixed $cutoff):array
    {
        $active=ProjectRepository::activeProject($db,$tenant,$user,$project);
        if(!$active)throw new \RuntimeException('FORBIDDEN');
        if($cutoff===null){
            $q=$db->prepare('SELECT COALESCE(MAX(id),0) FROM seo_page_checks WHERE tenant_id=? AND project_id=?');
            $q->execute([$tenant,$project]);
            $cutoff=$q->fetchColumn();
        }
        $cutoff=filter_var($cutoff,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if($cutoff===false||!isset(self::COLUMNS[$grid->sort]))throw new \InvalidArgumentException('INVALID_QUERY');
        $field=self::COLUMNS[$grid->sort];
        $order="$field IS NULL,$field $grid->direction,url_id ASC";
        $args=[$cutoff,$tenant,$project];
        $search=$grid->filter(['u.url'],$args);
        // Keep JSON out of windows and sort buffers. Only two indexed IDs per URL can enter
        // the second step. Missing, malformed or out-of-order snapshots are never compared.
        $sql=<<<SQL
WITH recent AS (
    SELECT u.id url_id, s.id run_id, s.checked_at, s.issues, s.passed,
           ROW_NUMBER() OVER(PARTITION BY u.id ORDER BY s.id DESC) AS n
    FROM project_urls u
    JOIN LATERAL (
        SELECT id,checked_at,issues,passed FROM seo_page_checks FORCE INDEX (idx_seo_history_scope)
        WHERE tenant_id=u.tenant_id AND project_id=u.project_id AND url_id=u.id AND id<=?
        ORDER BY id DESC LIMIT 2
    ) s ON TRUE
    WHERE u.tenant_id=? AND u.project_id=? $search
), entries AS (
    SELECT r.url_id,r.run_id,r.checked_at,r.issues,r.passed,r.n,
        IF(c.report_json->>'$.source'='LIVE_HTML' AND BINARY (c.report_json->>'$.url')=BINARY u.url
           AND JSON_TYPE(c.report_json->'$.checks')='ARRAY' AND r.issues+r.passed BETWEEN 1 AND 100
           AND JSON_TYPE(c.report_json->'$.http_status')='INTEGER'
           AND c.http_status BETWEEN 100 AND 599 AND c.report_json->>'$.http_status'=c.http_status
           AND JSON_TYPE(c.report_json->'$.checks_total')='INTEGER'
           AND JSON_TYPE(c.report_json->'$.issues')='INTEGER' AND JSON_TYPE(c.report_json->'$.passed')='INTEGER'
           AND c.report_json->>'$.checks_total'=r.issues+r.passed
           AND JSON_TYPE(j.proof)='STRING' AND JSON_TYPE(j.raw_id)='STRING'
           AND r.issues+r.passed=JSON_LENGTH(c.report_json,'$.checks')
           AND c.report_json->>'$.issues'=r.issues AND c.report_json->>'$.passed'=r.passed
           AND REGEXP_LIKE(j.code,'^[a-z][a-z0-9_]{0,63}$','c') AND BINARY j.state_name IN ('ISSUE','PASS'),1,0) valid_entry,
        j.code,j.state_name
    FROM recent r JOIN seo_page_checks c ON c.id=r.run_id
    JOIN project_urls u ON u.id=r.url_id AND c.url_id=u.id AND u.tenant_id=c.tenant_id AND u.project_id=c.project_id
    LEFT JOIN JSON_TABLE(c.report_json,'$.checks[*]' COLUMNS(
        code VARCHAR(65) PATH '$.id',state_name VARCHAR(8) PATH '$.status',
        proof JSON PATH '$.evidence',raw_id JSON PATH '$.id'
    )) j ON TRUE
), per_test AS (
    SELECT url_id,code,MAX(IF(n=1,run_id,NULL)) run_id,
        MAX(IF(n=1,checked_at,NULL)) checked_at,MAX(IF(n=2,checked_at,NULL)) before_at,
        MAX(IF(n=1,issues,NULL)) issues,MAX(IF(n=2,issues,NULL)) prior_issues,
        MAX(IF(n=1,state_name,NULL)) now_state,MAX(IF(n=2,state_name,NULL)) prior_state,
        MIN(IF(n=1,valid_entry,1))=1 AND SUM(n=1)<=1 AS valid_now,
        MIN(IF(n=2,valid_entry,1))=1 AND SUM(n=2)<=1 AS valid_old
    FROM entries GROUP BY url_id,code
), per_page AS (
    SELECT url_id,MAX(run_id) run_id,MAX(checked_at) checked_at,MAX(before_at) before_at,
        MAX(issues) issues,
        MIN(valid_now)=1 AND SUM(IF(now_state='ISSUE',1,0))=MAX(issues) valid_now,
        MIN(valid_old)=1 AND SUM(IF(prior_state='ISSUE',1,0))=MAX(prior_issues)
            AND MAX(before_at)<=MAX(checked_at) valid_old,
        SUM(IF(prior_state='ISSUE' AND now_state='PASS',1,0)) fixed,
        SUM(IF(prior_state='PASS' AND now_state='ISSUE',1,0)) new_issues,
        SUM(IF(prior_state='ISSUE' AND now_state='ISSUE',1,0)) remaining,
        SUM(IF(prior_state='ISSUE' AND now_state IS NULL,1,0)) removed
    FROM per_test GROUP BY url_id
), changes AS (
    SELECT u.url,p.url_id,p.run_id,p.checked_at,p.before_at,
        IF(valid_now,issues,NULL) issues,IF(valid_now AND valid_old,fixed,NULL) fixed,
        IF(valid_now AND valid_old,new_issues,NULL) new_issues,
        IF(valid_now AND valid_old,remaining,NULL) remaining,
        IF(valid_now AND valid_old,removed,NULL) removed
    FROM per_page p JOIN project_urls u ON u.id=p.url_id
)
SELECT changes.*,COUNT(*) OVER() total,COUNT(fixed) OVER() comparable,
    SUM(fixed) OVER() total_fixed,SUM(new_issues) OVER() total_new, SUM(removed) OVER() total_removed
FROM changes ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset
SQL;
        $q=$db->prepare($sql);
        $q->execute($args);
        $items=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!$items&&$grid->offset)throw new \InvalidArgumentException('INVALID_PAGE');
        if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
        return ['host'=>$active['hostname'],'cutoff'=>$cutoff,'items'=>$items,'total'=>(int)($items[0]['total']??0)];
    }
}
