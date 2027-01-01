<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/SavesProjectTable.php';

/** A single project ZIP contains independent series. Only the daily series defines project KPIs. */
final class GscTable
{
    use SavesProjectTable;
    public const SERVICE='gsc',KEY='gsc_table',VERSION='gsc-project-tables-v1';
    public const SETS=['pages','queries','countries','devices','appearance'];
    private function __construct(
        public readonly string $host,
        public readonly array $summary,
        public readonly array $table,
        public readonly string $digest,
        public readonly int $bytes
    ) {}

    public static function parse(string $file,string $host):self
    {
        $report=StandardExport::search($file,$host);
        if($report['scope']['kind']!=='project')throw new \InvalidArgumentException(SearchExportScope::FILTERED);
        $sets=[];
        foreach(self::SETS as $name){
            if(!isset($report[$name]))continue;
            $source=$report[$name];
            // A stable secondary key also covers URLs with long identical prefixes.
            ksort($source,SORT_STRING);
            foreach($source as $label=>$row){
                $label=(string)$label;
                if(preg_match('/(?![\r\n\t])\p{Cc}/u',$label)||($name==='pages'&&
                    (str_contains($label,'\\')||parse_url($label,PHP_URL_USER)!==null||parse_url($label,PHP_URL_PASS)!==null)))
                    throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
                $sets[$name][]=[$label,$row['clicks'],$row['impressions'],$row['position']];
            }
        }
        $rows=[];
        foreach($report['days'] as $day=>$values)$rows[]=['date'=>$day]+$values;
        $data=['gsc_export'=>'project_date','start'=>$report['start'],'end'=>$report['end'],'rows'=>$rows,
            'projections'=>$report['projections'],'_input_origin'=>'USER_IMPORTED'];
        $table=['version'=>self::VERSION,'sets'=>$sets];
        $json=json_encode($table,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(strlen($json)>16777216)throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
        return new self($host,$data,$table,hash('sha256',$json),strlen($json));
    }

    public static function eligible(array $r):bool
    {
        $d=$r['detail']??[];
        $table=$d[self::KEY]??null;
        $sets=$table['sets']??null;
        if(($r['service']??null)!==self::SERVICE||($r['source']??null)!=='USER_IMPORTED'
            ||($r['version']??null)!=='gsc-project-export-v2'||($r['scope']??null)!=='SUPPLIED_DATASET'
            ||($r['status']??null)!=='PARTIAL'||($r['billing_status']??null)!=='NOT_BILLABLE'
            ||($r['input_provenance']['fixture_is_demo']??null)!==false||isset($r['url'])
            ||!is_array($r['checks']??null)||($r['recommendations']??null)!==[]
            ||!is_array($d)||array_diff(array_keys($d),['method','metrics','rows','period','projections','dimension','dataset_factor_observations','dataset_factor_counts',self::KEY])
            ||($d['method']??null)!=='PROJECT_DAILY_TOTALS'||($d['dimension']??null)!=='date'
            ||!is_array($r['metrics']??null)||($d['metrics']??null)!==$r['metrics']
            ||!is_array($table)||count($table)!==2||($table['version']??null)!==self::VERSION
            ||!is_array($sets)||array_diff(array_keys($sets),self::SETS)||!isset($sets['pages'],$sets['queries']))return false;
        foreach($sets+['days'=>$d['rows']??null] as $name=>$rows){
            if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>1000)return false;
            $projection=['pages'=>'page','countries'=>'country','devices'=>'device'][$name]??null;
            if($projection!==null&&($d['projections'][$projection]['rows']??0)!==count($rows))return false;
        }
        return true;
    }
}
