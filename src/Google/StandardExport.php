<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Services\LocalDataProcessors as Processor;
use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/../Services/LocalDataProcessors.php';
require_once __DIR__.'/LandingFactors.php';
require_once __DIR__.'/SearchExportScope.php';

/** The property, dates and required columns were valid, but GA4 supplied no observations. */
final class EmptyGaExport extends \InvalidArgumentException
{
    public function __construct(public readonly string $source, public readonly array $period)
    {
        parent::__construct('EMPTY_GA4_EXPORT');
    }
}

/** Read independent Google report dimensions. Never infer a URL from a title or query. */
final class StandardExport
{
    public const MISSING_DATES = 'MISSING_GSC_DATES';

    private static function check(bool $ok): void
    {
        if (!$ok) throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
    }

    public static function rows(string $text): \Generator
    {
        self::check(strlen($text)<=2097152 && !str_contains($text,"\0") && mb_check_encoding($text,'UTF-8'));
        $fp=fopen('php://temp','w+');
        try {
            fwrite($fp,str_starts_with($text,"\xEF\xBB\xBF")?substr($text,3):$text);
            rewind($fp);
            while (($row=fgetcsv($fp,null,',','"',''))!==false) {
                if ($row!==[null]) yield $row;
            }
        } finally { fclose($fp); }
    }

    private static function countValue(string $s): int
    {
        self::check((bool)preg_match('/^\d{1,11}$/D',$s));
        return (int)$s;
    }

    private static function reportRows(string $text,string $host): \Generator
    {
        $dates=[];$header=false;$matched=false;
        foreach (self::rows($text) as $row) {
            if (!$header) {
                if (str_starts_with($row[0],'#')) {
                    if (preg_match('/^# (?:Ресурс|Property|Ресурс GA4):\s*(\S*)/ui',$row[0],$m)) {
                        self::check(!$matched && strtolower($m[1])===strtolower($host));
                        $matched=true;
                    }
                    if (preg_match('/^# (Дата начала|Дата окончания|Дата початку|Дата завершення|Start date|End date):(.*)$/iuD',$row[0],$m)) {
                        $boundary=preg_match('/начала|початку|Start/iu',$m[1])?'start':'end';
                        self::check(!isset($dates[$boundary]) && preg_match('/^(\d{4})(\d\d)(\d\d)$/D',trim($m[2]),$date));
                        $dates[$boundary]=Input::date("$date[1]-$date[2]-$date[3]");
                    }
                    continue;
                }
                self::check($matched && isset($dates['start'],$dates['end']) && $dates['start']<=$dates['end']);
                $header=true;
            }
            yield [$dates,$row];
        }
    }

    public static function landing(string $text,string $host,?callable $onRow=null): array
    {
        $sessions=$events=$converted=$unknown=$rows=0;
        $assigned=['rows'=>0,'sessions'=>0,'events'=>0,'converted'=>0];
        $inconsistent=['assigned'=>0,'unassigned'=>0,'excess'=>0,'fractional'=>0,'no_sessions'=>0,'examples'=>[]];
        $pages=$columns=$zero=[];
        foreach (self::reportRows($text,$host) as [$dates,$row]) {
            if (!$columns) {
                self::check(in_array($row[0],['Целевая страница','Цільова сторінка','Landing page'],true));
                $width=count($row);
                foreach ([['Сеансы','Сеанси','Sessions'],['Ключевые события','Ключові події','Key events'],
                    ['Доля сеансов с ключевыми событиями','Частка сеансів із ключовими подіями','Session key event rate']] as $labels) {
                    $indexes=array_keys(array_intersect($row,$labels));
                    self::check(count($indexes)===1);
                    $columns[]=$indexes[0];
                }
                continue;
            }
            self::check(count($row)===$width && ++$rows<=10000);
            $path=$row[0];
            $visits=self::countValue($row[$columns[0]]);
            $keys=self::countValue($row[$columns[1]]);
            $rate=$row[$columns[2]];
            self::check((bool)preg_match('/^(?:0(?:\.\d{1,24})?|1(?:\.0{1,24})?)$/D',$rate));
            $sessions+=$visits;
            $events+=$keys;
            $unassigned=$path==='(not set)';
            if ($unassigned) {
                // Multiple unassigned buckets can share a label. Never infer a landing page.
                $unknown+=$visits;
            } else {
                self::check(str_starts_with($path,'/') && strlen($path)<=4096 && !isset($pages[$path]));
                $pages[$path]=false; // An inconsistent row still reserves its path for duplicate detection.
            }
            // Recover a whole session count only within GA4's decimal precision.
            // Never round a positive fraction to zero, or a sub-100% rate to all sessions.
            $product=$visits*(float)$rate;
            $count=(int)round($product);
            $reason=match(true){
                !$visits && ($keys || (float)$rate>0) => 'no_sessions',
                abs($product-$count)>0.00001 || (!$count && (float)$rate>0) ||
                    ($visits>0 && $count===$visits && $rate[0]==='0') => 'fractional',
                $count>$keys => 'excess',
                default => null,
            };
            if($onRow)$onRow([$path,$visits,$keys,$reason===null?$count:null,$reason??($unassigned?'unknown':'assigned')]);
            if ($reason!==null) {
                ++$inconsistent[$unassigned?'unassigned':'assigned'];
                ++$inconsistent[$reason];
                if (count($inconsistent['examples'])<5) $inconsistent['examples'][]=$rows;
                continue;
            }
            $converted+=$count;
            if ($unassigned) continue;
            $pages[$path]=['sessions'=>$visits,'converted'=>$count,'events'=>$keys];
            ++$assigned['rows'];
            $assigned['sessions']+=$visits;
            $assigned['events']+=$keys;
            $assigned['converted']+=$count;
            if ($visits>=100 && !$keys) $zero[$path]=$visits;
        }
        if ($columns && !$rows) throw new EmptyGaExport('landing',$dates);
        self::check($rows>0 && $sessions>0);
        if ($inconsistent['assigned'] || $inconsistent['unassigned']) $converted=null;
        if (!$assigned['rows']) $assigned=null;
        else $assigned['rate']=$assigned['sessions']?$assigned['converted']/$assigned['sessions']:null;
        arsort($zero,SORT_NUMERIC);
        return $dates+compact('sessions','events','converted','unknown','zero','assigned','inconsistent')
            +LandingFactors::preview($dates,$pages,$rows,$unknown);
    }

    public static function ga4(string $text,string $host,?callable $onRow=null): array
    {
        $views=$events=$keys=0;
        $columns=[];$titles=[];$header=null;
        foreach (self::reportRows($text,$host) as [$dates,$row]) {
            if (!$header) {
                self::check(in_array($row[0],['Заголовок страницы и класс экрана','Назва сторінки й клас екрана','Page title and screen class'],true));
                $header=$row;
                foreach ([['Просмотры','Перегляди','Views'],['Количество событий','Кількість подій','Event count'],['Ключевые события','Ключові події','Key events']] as $labels) {
                    $indexes=array_keys(array_intersect($header,$labels));
                    self::check(count($indexes)===1);
                    $columns[]=$indexes[0];
                }
                continue;
            }
            self::check(count($row)===count($header) && count($titles)<10000 && !isset($titles[$row[0]]) && strlen($row[0])<=4096);
            $titles[$row[0]]=self::countValue($row[$columns[0]]);
            $views+=$titles[$row[0]];
            $events+=self::countValue($row[$columns[1]]);
            self::check((bool)preg_match('/^\d{1,11}(?:\.\d{1,10})?$/D',$row[$columns[2]]));
            $keys+=(float)$row[$columns[2]];
            if($onRow)$onRow([$row[0],$titles[$row[0]],(int)$row[$columns[1]],$row[$columns[2]]]);
        }
        if ($columns && !$titles) throw new EmptyGaExport('ga4',$dates);
        self::check((bool)$titles);
        arsort($titles,SORT_NUMERIC);
        return $dates+compact('views','events','keys','titles');
    }

    public static function search(string $path,string $host): array
    {
        self::check(filesize($path)<=2097152 && class_exists(\ZipArchive::class));
        $zip=new \ZipArchive();
        self::check($zip->open($path,\ZipArchive::RDONLY)===true);
        $tables=[];$filters=null;
        $remaining=8388608;
        try {
            self::check($zip->numFiles<=20);
            for ($i=0;$i<$zip->numFiles;$i++) {
                $name=$zip->getNameIndex($i);
                if (!str_ends_with(strtolower($name),'.csv')) continue;
                $info=$zip->statIndex($i);
                $remaining-=$info['size'];
                self::check($remaining>=0 && $info['size']<=2097152 && !$info['encryption_method']);
                $text=$zip->getFromIndex($i,2097153);
                self::check(is_string($text) && strlen($text)===$info['size'] && crc32($text)===$info['crc']);
                $rows=self::rows($text);
                $header=$rows->current();
                $isFilter=in_array($header[0]??'',['Filter','Фильтр','Фільтр'],true);
                if ($isFilter || in_array(mb_strtolower(basename($name)),['filters.csv','фильтры.csv','фільтри.csv'],true)) {
                    self::check($isFilter && count($header)===2 && in_array($header[1],['Value','Значение','Значення'],true) && $filters===null);
                    $filters=SearchExportScope::filters($rows);
                    continue;
                }
                $type=match($header[0]??''){
                    'Дата','Date'=>'days',
                    'Популярные запросы','Найпопулярніші запити','Top queries'=>'queries',
                    'Популярные страницы','Найпопулярніші сторінки','Top pages'=>'pages',
                    'Страна','Країна','Country'=>'countries',
                    'Устройство','Пристрій','Device'=>'devices',
                    'Вид в поиске','Вигляд у пошуку','Вигляд у результатах пошуку','Search appearance'=>'appearance',
                    default=>null
                };
                if (!$type) continue;
                self::check(!isset($tables[$type]) && count($header)===5 &&
                    in_array($header[1],['Kлики','Клики','Clicks','Кліки'],true) &&
                    in_array($header[2],['Показы','Покази','Impressions'],true) &&
                    $header[3]==='CTR' && in_array($header[4],['Позиция','Позиція','Position'],true));
                $table=[];$labels=[];
                foreach ($rows as $index=>$row) {
                    if (!$index) continue;
                    self::check(count($row)===5 && $index<=1000);
                    [$label,$c,$n,$ctr,$p]=$row;
                    self::check(trim($label)!=='' && strlen($label)<=4096 && !isset($table[$label]));
                    if ($type==='days') Input::date($label);
                    if ($type==='devices' || $type==='countries') {
                        $key=Input::key(Input::text($label,128));
                        self::check(!isset($labels[$key]) && !in_array($key,['all','все','усі','всі'],true));
                        $labels[$key]=true;
                    }
                    if ($type==='pages') {
                        $domain=strtolower((string)parse_url($label,PHP_URL_HOST));
                        self::check(in_array(parse_url($label,PHP_URL_SCHEME),['http','https'],true) &&
                            ($domain===$host || str_ends_with($domain,'.'.$host)));
                    }
                    $clicks=self::countValue($c);
                    $impressions=self::countValue($n);
                    if ($impressions===0) {
                        // A measured day without exposure has no CTR or average position.
                        self::check($type==='days' && $clicks===0 &&
                            preg_match('/^(?:0(?:\.0+)?%?|—|-)?$/D',$ctr) &&
                            preg_match('/^(?:0(?:\.0+)?|—|-)?$/D',$p));
                        $position=null;
                    } else {
                        $position=(float)$p;
                        self::check($clicks<=$impressions && is_numeric($p) && $position>=1 && $position<=1000 &&
                            str_ends_with($ctr,'%') && is_numeric(substr($ctr,0,-1)) && abs(100*$clicks/$impressions-(float)$ctr)<=0.00501);
                    }
                    $table[$label]=compact('clicks','impressions','position');
                }
                if ($type==='appearance' && !$table) continue;
                self::check((bool)$table);
                $tables[$type]=$table;
            }
        } finally { $zip->close(); }
        self::check(isset($tables['days'],$tables['pages'],$tables['queries']));
        ['days'=>$days,'pages'=>$pages,'queries'=>$queries]=$tables;
        ksort($days);
        $start=array_key_first($days);$end=array_key_last($days);
        // The input contains calendar dates, independent of the server's local time zone.
        $utc=new \DateTimeZone('UTC');
        $length=(new \DateTimeImmutable($start,$utc))->diff(new \DateTimeImmutable($end,$utc))->days+1;
        if ($length!==count($days)) throw new \InvalidArgumentException(self::MISSING_DATES);
        $clicks=array_sum(array_column($days,'clicks'));
        $impressions=array_sum(array_column($days,'impressions'));
        self::check($impressions>0);
        $position=0;
        foreach ($days as $date=>$row) {
            $position+=($row['position']??0)*$row['impressions'];
            $history[]=['date'=>$date,'value'=>$row['clicks']];
        }
        $position/=$impressions;
        foreach ($queries as $query=>$row) $metrics[]=['query'=>(string)$query]+$row;
        $result=compact('start','end','clicks','impressions','position','days','pages','queries');
        $result['scope']=SearchExportScope::classify($filters,$pages,$clicks,$impressions,$position);
        $result['calendar_weeks']=SearchExportScope::weeks($days);
        if (isset($tables['appearance'])) $result['appearance']=$tables['appearance'];
        // Summary imports exclude these labels. Explicit table imports keep each dimension separate.
        foreach (['page'=>'pages','device'=>'devices','country'=>'countries'] as $dimension=>$key) {
            if (!isset($tables[$key])) continue;
            $result[$key]=$tables[$key];
            $result['projections'][$dimension]=array_values($tables[$key]);
        }
        foreach (['ctr_opportunities','ranking_opportunities'] as $service) {
            $run=Processor::run($service,['gsc_metrics'=>$metrics])['result'];
            $result[$service]=$run['opportunities'];
        }
        // The processor accepts up to 365 points. Overlap one day at chunk boundaries.
        $history=array_values($history);
        $result['alerts']=[];
        for ($i=0;$i<count($history)-1;$i+=364) {
            $batch=array_slice($history,$i,365);
            $alerts=Processor::run('decline_detection',['history'=>$batch])['result']['alerts'];
            array_push($result['alerts'],...$alerts);
        }
        if ($length>=14) {
            $windows=[];
            foreach ([array_slice($days,0,7,true),array_slice($days,-7,null,true)] as $week) {
                $windows[]=['start'=>array_key_first($week),'end'=>array_key_last($week),
                    'clicks'=>array_sum(array_column($week,'clicks')),
                    'impressions'=>array_sum(array_column($week,'impressions'))];
            }
            $result['windows']=$windows;
            foreach (['clicks','impressions'] as $metric) {
                $series=[];
                foreach ($windows as $week) $series[]=['date'=>$week['end'],'value'=>$week[$metric]];
                // Only compare aggregate totals. No query can be attributed to either week.
                $result['growth'][$metric]=Processor::run('growth_opportunities',[
                    'history'=>$series,'keywords'=>[]
                ])['result']['trend'];
            }
        }
        return $result;
    }
}
