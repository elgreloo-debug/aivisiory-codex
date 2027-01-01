<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Seo\{FixVerification,PageCheckHistory,PageReportIntegrity};
require_once __DIR__.'/../Seo/PageCheckHistory.php';
require_once __DIR__.'/../Seo/FixVerification.php';

final class FixWindow
{
    // A customer's edit date defines periods only. It cannot verify a fix or create a check ID.
    public static function forEdit(string $date):array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) || $date<'2015-08-22' || $date>gmdate('Y-m-d')) {
            throw new \InvalidArgumentException('INVALID_EDIT_DATE');
        }
        $day=new \DateTimeImmutable($date,new \DateTimeZone('UTC'));
        if ($day->format('Y-m-d')!==$date) throw new \InvalidArgumentException('INVALID_EDIT_DATE');
        return ['change_date'=>$date]+self::periods($day,$day);
    }

    private static function periods(\DateTimeImmutable $before,\DateTimeImmutable $after):array
    {
        // Skip a day on either side for the GA property and Pacific calendar offsets.
        $date=static fn($d,$offset)=>$d->modify("$offset days")->format('Y-m-d');
        return ['periods'=>[
            ['startDate'=>$date($before,-8),'endDate'=>$date($before,-2)],
            ['startDate'=>$date($after,2),'endDate'=>$date($after,8)]
        ]];
    }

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
            return ['check'=>$pair[1]['id']]+self::periods($before,$after);
        } catch (\InvalidArgumentException|\JsonException $e) {
            return null;
        }
    }
}
