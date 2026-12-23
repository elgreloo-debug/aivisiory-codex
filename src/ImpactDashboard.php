<?php
declare(strict_types=1);
namespace AIVisiory\Impact;

interface DailyMetricStore {
    /** Returns day rows for a single scoped URL, source and dimension set. */
    public function read(int $tenant, int $project, int $url, string $source, string $start, string $end, string $country, string $device, string $searchType, string $definition, string $version): array;
}

final class PdoDailyMetricStore implements DailyMetricStore {
    public function __construct(private \PDO $db) {}
    public function read(int $tenant, int $project, int $url, string $source, string $start, string $end, string $country, string $device, string $searchType, string $definition, string $version): array {
        $sql='SELECT source,metric_date,data_state,clicks,impressions,position_weighted_sum,organic_sessions,key_events,revenue,currency FROM impact_daily_metrics WHERE tenant_id=:t AND project_id=:p AND url_id=:u AND source=:s AND metric_date>=:start AND metric_date<=:end AND country=:c AND device=:d AND search_type=:st AND metric_definition=:md AND method_version=:mv ORDER BY metric_date ASC';
        $stmt=$this->db->prepare($sql);
        $stmt->execute(['t'=>$tenant,'p'=>$project,'u'=>$url,'s'=>$source,'start'=>$start,'end'=>$end,'c'=>$country,'d'=>$device,'st'=>$searchType,'md'=>$definition,'mv'=>$version]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}

final class ImpactDashboard {
    public function __construct(private DailyMetricStore $store) {}
    public function report(array $auth, array $request): array {
        $tenant=self::positiveInt($auth['tenant_id']??null); $project=self::positiveInt($request['project_id']??null); $url=self::positiveInt($request['url_id']??null);
        // The caller must provide an authenticated, server-derived allow-list, NEVER request-supplied.
        if (!in_array($project,$auth['allowed_project_ids']??[],true)) throw new \RuntimeException('FORBIDDEN');
        if (!is_callable($auth['owns_url']??null) || !($auth['owns_url'])($tenant,$project,$url)) throw new \RuntimeException('FORBIDDEN');
        $source=$request['source']??'gsc';$metric=$request['metric']??'clicks';
        $valid=['gsc'=>['clicks','impressions','ctr','average_position'],'ga4'=>['organic_sessions','key_events','revenue']];
        if (!is_string($source) || !in_array($metric,$valid[$source]??[],true)) throw new \InvalidArgumentException('Invalid metric');
        $country=$request['country']??'ALL';$device=$request['device']??'ALL';$searchType=$source==='gsc'?($request['search_type']??'web'):'web';
        $definition=$request['metric_definition']??'default';$version=$request['method_version']??'v1';
        foreach ([$country,$device,$searchType,$definition,$version] as $v) if (!is_string($v)||!preg_match('/^[A-Za-z0-9_-]{1,32}$/D',$v)) throw new \InvalidArgumentException('Invalid dimension');
        [$start,$end,$nextStart,$nextEnd,$daysA]=self::windows($request);
        $fetch=fn($a,$b)=>$this->store->read($tenant,$project,$url,strtoupper($source),$a,$b,$country,$device,$searchType,$definition,$version);
        $beforeRows=$fetch($start,$end);$afterRows=$fetch($nextStart,$nextEnd);
        $currency=null;
        $currencyMismatch=false;
        if($metric==='revenue'){
            foreach([...$beforeRows,...$afterRows] as $row){
                $code=$row['currency']??null;
                if(!is_string($code)||!preg_match('/^[A-Z]{3}$/D',$code)||($currency!==null&&$currency!==$code)){
                    $currencyMismatch=true;
                    $currency=null;
                    break;
                }
                $currency=$code;
            }
        }
        $firstComplete=!$currencyMismatch && self::complete($beforeRows,$start,$end);
        $lastComplete=!$currencyMismatch && self::complete($afterRows,$nextStart,$nextEnd);
        $before=self::summarizeSafe($beforeRows,$source,$metric,$firstComplete);
        $after=self::summarizeSafe($afterRows,$source,$metric,$lastComplete);
        $base=['project_id'=>$project,'url_id'=>$url,'source'=>$source,'device'=>$device,'country'=>$country,'search_type'=>$searchType,'metric_definition'=>$definition,'method_version'=>$version,'days'=>$daysA];
        $comparison=ImpactCalculator::compare($before,$after,$metric,['before'=>$base+['complete'=>$firstComplete],'after'=>$base+['complete'=>$lastComplete]]);
        if($currencyMismatch)$comparison['reason']='Missing or inconsistent currency';
        $trend=[];
        if(($request['daily']??null)==='1'){
            $trend=['row_count'=>[count($beforeRows),count($afterRows)],
                'organic_only'=>$source==='ga4' && $metric==='organic_sessions','daily'=>[]];
            if($comparison['status']==='OBSERVED_CHANGE'){
                // Decompose clicks using the initial CTR, then change CTR at the new volume.
                // Both terms are observations, never attribution to a particular fix.
                if($source==='gsc'&&$metric==='clicks'){
                    $oldCtr=self::summarizeSafe($beforeRows,$source,'ctr',true);
                    $newCtr=self::summarizeSafe($afterRows,$source,'ctr',true);
                    if($oldCtr['status']==='OK'&&$newCtr['status']==='OK'){
                        $oldVolume=array_sum(array_column($beforeRows,'impressions'));
                        $newVolume=array_sum(array_column($afterRows,'impressions'));
                        $volume=($newVolume-$oldVolume)*$oldCtr['value'];
                        $trend['click_components']=['impressions'=>$volume,'ctr'=>$comparison['delta']-$volume,
                            'recoverable_at_previous_ctr'=>round(max(0,($oldCtr['value']-$newCtr['value'])*$newVolume),2)];
                    }
                }
                foreach([$beforeRows,$afterRows] as $rows){
                    $series=[];
                    foreach($rows as $row){
                        $point=self::summarizeSafe([$row],$source,$metric,true);
                        $series[]=['date'=>$row['metric_date'],'value'=>$point['value']];
                    }
                    $trend['daily'][]=$series;
                }
            }
        }
        return $trend+['currency'=>$currency,'status'=>$comparison['status'],'source'=>strtoupper($source),'metric'=>$metric,'project_id'=>$project,'url_id'=>$url,'before_period'=>[$start,$end],'after_period'=>[$nextStart,$nextEnd],'before'=>$before,'after'=>$after,'comparison'=>$comparison,'note'=>'Observed change, not proof of causation; GSC and GA4 are distinct measurement systems.'];
    }
    public static function windows(array $request):array {
        $start=self::date($request['before_start']??null);$end=self::date($request['before_end']??null);$nextStart=self::date($request['after_start']??null);$nextEnd=self::date($request['after_end']??null);
        $daysA=self::days($start,$end);$daysB=self::days($nextStart,$nextEnd);
        if ($daysA!==$daysB || $daysA>90) throw new \InvalidArgumentException('Windows must have equal length <=90 days');
        if ($end >= $nextStart) throw new \InvalidArgumentException('Overlapping or reversed windows');
        return [$start,$end,$nextStart,$nextEnd,$daysA];
    }

    private static function summarizeSafe(array $rows,string $source,string $metric,bool $complete):array {
        if (!$complete) return ['status'=>'INSUFFICIENT_DATA','value'=>null,'coverage'=>count($rows)];
        foreach ($rows as &$row) $row['source']=strtolower((string)$row['source']); unset($row);
        return ImpactCalculator::summarize($rows,$source,$metric);
    }
    private static function complete(array $rows,string $start,string $end):bool {
        if (count($rows)!==self::days($start,$end)) return false;
        $expected=new \DateTimeImmutable($start);$seen=[];
        foreach($rows as $r){$date=$r['metric_date']??'';if (($r['data_state']??'')!=='OK'||isset($seen[$date])||$date!==$expected->format('Y-m-d')) return false;$seen[$date]=true;$expected=$expected->modify('+1 day');}
        return true;
    }
    private static function positiveInt(mixed $v):int {if (!is_int($v)||$v<1) throw new \InvalidArgumentException('Invalid ID');return $v;}
    private static function date(mixed $v):string {if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new \InvalidArgumentException('Invalid date');$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v)throw new \InvalidArgumentException('Invalid date');return $v;}
    private static function days(string $start,string $end):int {$a=new \DateTimeImmutable($start);$b=new \DateTimeImmutable($end);$d=(int)$a->diff($b)->format('%r%a')+1;if($d<1)throw new \InvalidArgumentException('Invalid period');return $d;}
}
