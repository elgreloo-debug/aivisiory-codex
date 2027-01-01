<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\ServiceWorkbench\DeclineContentContext;
use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\ServiceWorkbench\PageFactorText;
require_once __DIR__.'/../ServiceWorkbench/DeclineContentContext.php';
require_once __DIR__.'/../ServiceWorkbench/Input.php';
require_once __DIR__.'/../ServiceWorkbench/PageFactorText.php';

/** Five recent click counts from a single-page Web export. Never infer completeness from a ZIP. */
final class ConfirmedPageDays
{
    public const INVALID='GSC_PAGE_DAYS_REQUIRED';
    private const ZONE='America/Los_Angeles';

    private function __construct(public readonly array $input) {}

    /** Only call after opt-in. StandardExport::search derives scope from Filters and Pages. */
    public static function fromExport(array $search,string $host):self
    {
        $scope=$search['scope']??[];
        $url=$scope['url']??null;
        $pages=$search['pages']??null;
        if (($scope['kind']??null)!=='page' || !is_string($url) || !is_array($pages) ||
            count($pages)!==1 || !isset($pages[$url])) throw new \InvalidArgumentException(self::INVALID);
        $domain=strtolower((string)parse_url($url,PHP_URL_HOST));
        if ($host==='' || ($domain!==$host && !str_ends_with($domain,'.'.$host)))
            throw new \InvalidArgumentException(self::INVALID);
        $content=DeclineContentContext::validate([
            'page_url'=>$url,'metric'=>'clicks','unit'=>'count','timezone'=>self::ZONE,
            'period'=>'day','complete'=>true,'source'=>'USER_DECLARED'
        ]);
        $days=$search['days']??null;
        $today=(new \DateTimeImmutable('today',new \DateTimeZone(self::ZONE)))->format('Y-m-d');
        if (!is_array($days) || count($days)<5 || count($days)>1000 ||
            array_key_first($days)!==($search['start']??null) || array_key_last($days)!==($search['end']??null) ||
            $search['end']>=$today) throw new \InvalidArgumentException(self::INVALID);
        $expected=new \DateTimeImmutable(Input::date($search['start']),new \DateTimeZone('UTC'));
        $clicks=$impressions=0;
        foreach ($days as $date=>$row) {
            if ($date!==$expected->format('Y-m-d')) throw new \InvalidArgumentException(self::INVALID);
            $expected=$expected->modify('+1 day');
            $c=Input::integer($row['clicks']??null);
            $i=Input::integer($row['impressions']??null);
            if ($c>$i) throw new \InvalidArgumentException(self::INVALID);
            $clicks+=$c;
            $impressions+=$i;
        }
        if ($impressions===0 || $clicks!==($pages[$url]['clicks']??null) ||
            $impressions!==($pages[$url]['impressions']??null)) throw new \InvalidArgumentException(self::INVALID);
        $history=[];
        foreach (array_slice($days,-5,null,true) as $date=>$row) $history[]=['date'=>$date,'value'=>$row['clicks']];
        return new self(['history'=>$history,'content_context'=>$content,
            '_source_context'=>['complete'=>true,'sampled'=>false,'timezone'=>self::ZONE],
            '_input_origin'=>'USER_IMPORTED']);
    }

    /** Bind only the server-created import. A generic upload cannot request this factor via JSON. */
    public function bind(array $report,?string $registered,array $input,string $lang):array
    {
        $quality=$report['detail']['data_quality']??[];
        $declaration=$quality['declared_contexts']['dataset']??[];
        if ($input!==$this->input || $report['service']!=='decline_detection' || $report['source']!=='USER_IMPORTED' ||
            $registered!==$this->input['content_context']['page_url'] ||
            ($declaration['sampled']??null)!==false || ($declaration['complete']??null)!==true ||
            ($quality['independently_verified']??null)!==false || ($quality['recommendations_suppressed']??null)!==false ||
            ($report['detail']['content_context']??null)!==$this->input['content_context'] ||
            ($report['detail']['points_checked']??null)!==5)
            throw new \InvalidArgumentException(self::INVALID);
        $report['url']=$registered;
        $report['scope']='SELECTED_SUPPLIED_PAGE';
        // The five-day rule is distinct from a 20% drop on a single day.
        // A percentage change from zero has no denominator.
        $declining=$this->input['history'][0]['value']===0?null:isset($report['detail']['sustained_decline']);
        $report['checks'][]=PageFactorText::row('P05',$declining,'flag',[
            'page'=>$registered,'period'=>$report['detail']['period'],'metric'=>'clicks',
            'values'=>array_column($this->input['history'],'value'),'timezone'=>self::ZONE,
            'complete'=>true,'sampled'=>false,'source'=>'USER_DECLARED','independently_verified'=>false,
            'checked_at'=>$report['analyzed_at'],'input_sha256'=>hash('sha256',json_encode($input,JSON_THROW_ON_ERROR))
        ],$declining===true,$lang);
        return $report;
    }
}
