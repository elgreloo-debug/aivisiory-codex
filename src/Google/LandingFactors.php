<?php
declare(strict_types=1);

namespace AIVisiory\Google;

use AIVisiory\Seo\CanonicalFactorCatalog;

require_once __DIR__.'/../Seo/CanonicalFactorCatalog.php';

/** GA4 Landing page CSV. The groups are report labels, never verified site URLs. */
final class LandingFactors
{
    public static function preview(array $dates,array $pages,int $rows,int $unassignedSessions):array
    {
        $sessions=$converted=$events=0;
        $measured=[];
        foreach ($pages as $path=>$counts) {
            // The parser reserves a key for inconsistent rows to detect duplicate paths.
            if (!$counts || !$counts['sessions']) continue;
            $sessions+=$counts['sessions'];
            $converted+=$counts['converted'];
            $events+=$counts['events'];
            $measured[$path]=$counts;
        }
        if (!$sessions) return ['factors'=>[],'leaders'=>[]];
        uasort($measured,static fn($a,$b)=>$b['sessions']<=>$a['sessions']);
        $scope=[
            'period'=>['start'=>$dates['start'],'end'=>$dates['end'],'kind'=>'SUPPLIED_DATE_RANGE'],
            'scope'=>'GA4_ASSIGNED_LANDING_GROUPS','url_dimension'=>'landingPage',
            'groups'=>count($measured),'excluded_rows'=>$rows-count($measured),
            'unassigned_sessions'=>$unassignedSessions,
            'sessions'=>$sessions,'converted_sessions'=>$converted,'key_events'=>$events,
            'session_conversion_rate'=>$converted/$sessions,
            'count_method'=>'RESTORED_FROM_SESSION_KEY_EVENT_RATE','provider_verified'=>false
        ];
        $groups=[];
        foreach ($measured as $counts) {
            // One anonymous tuple per distinct group. No actual path, traffic source or revenue.
            $groups[]=[$counts['sessions'],$counts['converted'],$counts['events']];
        }
        $items=[];
        foreach (['H25','O11'] as $id) {
            $evidence=$scope;
            if ($id==='O11') {
                $evidence['columns']=['sessions','converted_sessions','key_events'];
                $evidence['landing_groups']=$groups;
            }
            $items[$id]=['factor_id'=>$id,'status'=>'OBSERVED','source'=>'USER_IMPORTED_DATA',
                'evidence'=>$evidence,
                'limitation'=>'Consistent named GA4 landing groups with positive sessions only. Converted sessions reconstructed from the reported rate. No page-level URL association, revenue, order or site-wide claim.'];
        }
        static $catalog=null;
        $catalog??=CanonicalFactorCatalog::load(__DIR__.'/../../config/factors.json');
        $report=CanonicalFactorCatalog::report($catalog,['factors'=>$items]);
        return ['factors'=>array_intersect_key($report['factors'],$items),
            'leaders'=>array_slice($measured,0,25,true)];
    }
}
