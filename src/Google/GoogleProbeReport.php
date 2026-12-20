<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/GoogleMetrics.php';

/** The diagnostic uses the same calendar dates, not identical time zones or metrics. */
final class GoogleProbeReport {
    public static function period(\DateTimeImmutable $now): array {
        $day=$now->setTimezone(new \DateTimeZone('America/Los_Angeles'));
        return ['startDate'=>$day->modify('-9 days')->format('Y-m-d'),
                'endDate'=>$day->modify('-3 days')->format('Y-m-d')];
    }

    public static function read(string $source,string $id,array $period,callable $request):string {
        if ($source==='GSC' && $id!=='') {
            $data=$request('https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($id).'/searchAnalytics/query',
                $period+['rowLimit'=>1,'dataState'=>'final']);
            $value=$data['rows'][0]['clicks']??null;
            $label='Клики';
            $zone='America/Los_Angeles';
        } elseif ($source==='GA4' && preg_match('~^properties/[1-9][0-9]*$~D',$id)) {
            $data=$request('https://analyticsdata.googleapis.com/v1beta/'.$id.':runReport',
                ['dateRanges'=>[$period],'metrics'=>[['name'=>'sessions']]]);
            GoogleMetrics::checkCoverage($data);
            if (($data['metricHeaders'][0]['name']??null)!=='sessions' || count($data['metricHeaders'])!==1)
                throw new \UnexpectedValueException('GOOGLE_RESPONSE_INVALID');
            $value=$data['rows'][0]['metricValues'][0]['value']??null;
            $label='Сеансы';
            $zone=$data['metadata']['timeZone']??'часовой пояс ресурса';
        } else throw new \InvalidArgumentException('INVALID_RESOURCE');
        $range=$period['startDate'].' — '.$period['endDate'].' ('.$zone.')';
        if (!isset($data['rows']) || $data['rows']===[]) return $range.' · Нет строк данных';
        if (count($data['rows'])!==1 || !(is_int($value) && $value>=0
                || is_float($value) && is_finite($value) && $value>=0 && floor($value)===$value
                || is_string($value) && ctype_digit($value)))
            throw new \UnexpectedValueException('GOOGLE_RESPONSE_INVALID');
        return $range.' · '.$label.' — '.$value;
    }
}
