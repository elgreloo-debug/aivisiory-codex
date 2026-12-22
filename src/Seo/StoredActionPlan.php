<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageReportIntegrity.php';
require_once __DIR__.'/PageReportPresenter.php';

final class StoredActionPlan
{
    // Support both stored layouts. Older live snapshots can be rebuilt in memory.
    public static function prepare(array $report):array
    {
        if (!isset($report['action_plan']) && is_array($report['actionable_summary']['action_plan']??null)) {
            $report['action_plan']=$report['actionable_summary']['action_plan'];
        }
        if (!array_key_exists('action_plan',$report) && !isset($report['actionable_summary']) && ($report['source']??null)==='LIVE_HTML') {
            try {
                PageReportIntegrity::validate($report);
                $report['action_plan']=PageReportPresenter::build($report)['action_plan'];
            } catch (\InvalidArgumentException) { /* Unsupported historical format. */ }
        }
        return $report;
    }
}
