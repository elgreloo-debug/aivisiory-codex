<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Seo\{FixVerification,PageCheckHistory,PageReportIntegrity};
require_once __DIR__.'/../Seo/PageCheckHistory.php';
require_once __DIR__.'/../Seo/FixVerification.php';

final class FixWindow
{
    // Caller has already checked membership, URL and the current Google selection.
    public static function forPage(\PDO $db,int $tenant,int $project,int $page,string $url):?array
    {
        if (!$page || !$url) return null;
        try {
            $pair=PageCheckHistory::latestPair($db,$tenant,$project,$page);
            if (count($pair)!==2) return null;
            foreach ($pair as $row) {
                if (($row['report']['url']??null)!==$url) return null;
                PageReportIntegrity::validate($row['report']);
            }
            $diff=FixVerification::verify(...$pair);
            if (!$diff['verified'] || $diff['baseline_at'] >= $diff['rechecked_at']) return null;
            $utc=new \DateTimeZone('UTC');
            $before=new \DateTimeImmutable(substr($diff['baseline_at'],0,10),$utc);
            $after=new \DateTimeImmutable(substr($diff['rechecked_at'],0,10),$utc);
            // Skip an extra day on each side for GA property and Pacific calendar offsets.
            $date=static fn($d,$offset)=>$d->modify("$offset days")->format('Y-m-d');
            return ['check'=>$pair[1]['id'],'available'=>$date($after,12),
                'periods'=>[
                    ['startDate'=>$date($before,-8),'endDate'=>$date($before,-2)],
                    ['startDate'=>$date($after,2),'endDate'=>$date($after,8)]
                ]];
        } catch (\InvalidArgumentException|\JsonException $e) {
            return null;
        }
    }
}
