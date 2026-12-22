<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Seo\{ActionProgress, PageReportIntegrity, StoredActionPlan};
require_once __DIR__.'/../Seo/ActionProgress.php';
require_once __DIR__.'/../Seo/StoredActionPlan.php';

final class DailyTask
{
    // Inspect a bounded shortlist; the full plan remains authoritative.
    public static function find(\PDO $db,int $tenant,int $project,int $user):?array
    {
        $q=$db->prepare("SELECT a.url_id,a.finding_id,a.fingerprint,a.due_on
            FROM seo_action_progress a
            JOIN projects p ON p.tenant_id=a.tenant_id AND p.id=a.project_id AND p.archived_at IS NULL
            JOIN project_memberships m ON m.tenant_id=a.tenant_id AND m.project_id=a.project_id AND m.user_id=a.user_id AND m.revoked_at IS NULL
            JOIN tenant_memberships t ON t.tenant_id=a.tenant_id AND t.user_id=a.user_id AND t.revoked_at IS NULL
            WHERE a.tenant_id=? AND a.project_id=? AND a.user_id=?
            AND a.status IN ('IN_PROGRESS','NOT_STARTED') AND a.due_on<=UTC_DATE()
            ORDER BY a.due_on,a.url_id,a.finding_id LIMIT 8");
        $q->execute([$tenant,$project,$user]);
        $latest=$db->prepare('SELECT u.url,c.report_json FROM project_urls u JOIN seo_page_checks c
            ON c.tenant_id=u.tenant_id AND c.project_id=u.project_id AND c.url_id=u.id
            WHERE u.tenant_id=? AND u.project_id=? AND u.id=? ORDER BY c.id DESC LIMIT 1');
        $page=null;
        foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if ($page!==$row['url_id']) {
                $page=$row['url_id'];
                $steps=[];
                $latest->execute([$tenant,$project,$page]);
                $check=$latest->fetch(\PDO::FETCH_ASSOC);
                if (!$check) continue;
                try {
                    $report=json_decode($check['report_json'],true,64,JSON_THROW_ON_ERROR);
                    if (($report['source']??'')!=='LIVE_HTML'||($report['url']??'')!==$check['url']) continue;
                    PageReportIntegrity::validate($report);
                    $steps=array_column(StoredActionPlan::prepare($report)['action_plan']??[],null,'finding_id');
                } catch (\InvalidArgumentException|\JsonException) {continue;}
            }
            $step=$steps[$row['finding_id']]??null;
            if (!$step || ActionProgress::fingerprint($step)!==$row['fingerprint']) continue;
            return ['url'=>$check['url'],'due'=>$row['due_on'],'id'=>$row['finding_id'],'uid'=>(int)$page];
        }
        return null;
    }
}
