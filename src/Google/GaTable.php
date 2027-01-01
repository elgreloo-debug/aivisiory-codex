<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/StandardExport.php';
require_once __DIR__.'/../ServiceWorkbench/Store.php';

/** A separate CSV opt-in. A GA4 label does not establish a checked project URL. */
final class GaTable
{
    public const VERSION='ga4-csv-table-v1';

    private function __construct(
        public readonly string $host,
        public readonly array $summary,
        public readonly array $table,
        public readonly string $digest,
        public readonly int $bytes
    ) {}

    public static function parse(string $csv,string $host):self
    {
        $landing=null;
        foreach(StandardExport::rows($csv) as $header){
            if(str_starts_with($header[0],'#'))continue;
            $landing=in_array($header[0],['Целевая страница','Цільова сторінка','Landing page'],true);
            break;
        }
        $rows=[];
        $append=static function(array $row)use(&$rows):void{$rows[]=$row;};
        if($landing){
            $r=StandardExport::landing($csv,$host,$append);
            $data=['ga4_export'=>'landing_totals','start'=>$r['start'],'end'=>$r['end'],
                'sessions'=>$r['sessions'],'key_events'=>$r['events']];
        }else{
            $r=StandardExport::ga4($csv,$host,$append);
            $data=['ga4_export'=>'title_totals','start'=>$r['start'],'end'=>$r['end'],
                'views'=>$r['views'],'event_count'=>$r['events'],'key_events'=>$r['keys'],'title_count'=>count($rows)];
        }
        // Canonical ordinals provide deterministic paging even for labels sharing long prefixes.
        usort($rows,static fn($a,$b)=>strcmp($a[0],$b[0])?:($a<=>$b));
        $table=['version'=>self::VERSION,'kind'=>$landing?'landing':'titles','rows'=>$rows];
        $json=json_encode($table,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(!$rows||count($rows)>10000||strlen($json)>12582912)throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
        return new self($host,$data+['_input_origin'=>'USER_IMPORTED'],$table,hash('sha256',$json),strlen($json));
    }

    public function save(\PDO $db,int $tenant,int $user,int $project,string $lang,string $nonce):array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new \InvalidArgumentException('INVALID_EXPORT_KEY');
        $key=substr(hash('sha256',self::VERSION.'/'.$nonce.'/'.$this->digest.'/'.json_encode($this->summary,JSON_THROW_ON_ERROR)),0,32);
        $db->beginTransaction();
        try{
            Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
            $result=Store::saveWithinTransaction($db,$tenant,$user,$project,'ga4',$this->summary,$key,$lang,gaTable:$this);
            $db->commit();
            return $result;
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }

    public static function eligible(array $r):bool
    {
        $d=$r['detail']??[];
        $table=$d['ga_table']??null;
        $rows=$table['rows']??null;
        if(($r['service']??null)!=='ga4'||($r['source']??null)!=='USER_IMPORTED'||($r['scope']??null)!=='SUPPLIED_DATASET'
            ||($r['status']??null)!=='PARTIAL'||($r['billing_status']??null)!=='NOT_BILLABLE'
            ||($r['input_provenance']['fixture_is_demo']??null)!==false||($r['url']??null)!==null
            ||($r['checks']??null)!==[]||($r['recommendations']??null)!==[]
            ||!is_array($d)||array_diff(array_keys($d),['metrics','period','method','ga_table'])
            ||!is_array($r['metrics']??null)||($d['metrics']??null)!==$r['metrics']
            ||!is_array($table)||count($table)!==3||($table['version']??null)!==self::VERSION
            ||!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>10000)return false;
        return match([$table['kind']??null,$r['version']??null,$d['method']??null]){
            ['titles','ga4-title-totals-v1','PROJECT_TITLE_TOTALS']=>count($rows)===($r['metrics']['title_count']??null),
            ['landing','ga4-landing-totals-v1','PROJECT_LANDING_TOTALS']=>isset($r['metrics']['sessions']),
            default=>false
        };
    }
}
