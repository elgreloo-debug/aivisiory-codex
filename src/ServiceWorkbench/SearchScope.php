<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** A missing GSC dimension means the segment is not split along that axis. */
final class SearchScope {
    private array $index=[];

    private static function base(string $date,string $query,string $url):string {
        return hash('sha256',json_encode([$date,Input::key($query),$url],JSON_THROW_ON_ERROR),true);
    }

    /** Exact duplicates retain their existing errors. Only test different levels of detail. */
    public function add(string $date,string $query,string $url,string $device,string $country):void {
        $key=self::base($date,$query,$url);
        // Flat keys keep preflight memory bounded without retaining queries or URLs.
        $d=$device!=='all';
        $c=$country!=='all';
        $total=isset($this->index[$key.'total']);
        if($d&&$c){
            $conflict=$total||isset($this->index[$key.'device:'.$device])||isset($this->index[$key.'country:'.$country]);
            $this->index[$key.'detailDevice:'.$device]=true;
            $this->index[$key.'detailCountry:'.$country]=true;
        }elseif($d){
            $conflict=$total||isset($this->index[$key.'countries'])||isset($this->index[$key.'detailDevice:'.$device]);
            $this->index[$key.'devices']=true;
            $this->index[$key.'device:'.$device]=true;
        }elseif($c){
            $conflict=$total||isset($this->index[$key.'devices'])||isset($this->index[$key.'detailCountry:'.$country]);
            $this->index[$key.'countries']=true;
            $this->index[$key.'country:'.$country]=true;
        }else{
            $conflict=isset($this->index[$key.'segments']);
            $this->index[$key.'total']=true;
        }
        if($d||$c)$this->index[$key.'segments']=true;
        if($conflict)throw new \InvalidArgumentException('OVERLAPPING_GSC_ROWS');
    }

    /** Called while the parent session is locked. Compare only against earlier committed chunks. */
    public static function checkChunk(\PDO $db,string $id,array $rows,bool $large):array {
        $table=$large?'large_dataset_rows':'service_import_row_keys';
        $owner=$large?'dataset_id':'session_id';
        $keys=[];
        foreach($rows as $row){
            $base=hash('sha256',$id.self::base($row['date'],$row['query'],$row['url']));
            $keys[]=[$base,
                $row['device']==='all'?null:hash('sha256',$base.'d'.$row['device']),
                $row['country']==='all'?null:hash('sha256',$base.'c'.$row['country'])];
        }
        // An unfinished pre-migration batch cannot establish disjointness.
        $legacy=$db->prepare("SELECT 1 FROM $table WHERE $owner=? AND gsc_scope IS NULL LIMIT 1");
        $legacy->execute([$id]);
        if($legacy->fetchColumn())throw new \DomainException('GSC_REIMPORT_REQUIRED');
        $sql="SELECT 1 FROM JSON_TABLE(?, '$[*]' COLUMNS(
            scope_key CHAR(64) PATH '$[0]', device_key CHAR(64) PATH '$[1]', country_key CHAR(64) PATH '$[2]'
        )) AS incoming STRAIGHT_JOIN $table AS prior
          ON prior.$owner=? AND prior.gsc_scope=UNHEX(incoming.scope_key)
        WHERE (prior.gsc_device IS NULL OR incoming.device_key IS NULL OR prior.gsc_device=UNHEX(incoming.device_key))
          AND (prior.gsc_country IS NULL OR incoming.country_key IS NULL OR prior.gsc_country=UNHEX(incoming.country_key))
          AND ((prior.gsc_device IS NULL)<>(incoming.device_key IS NULL)
            OR (prior.gsc_country IS NULL)<>(incoming.country_key IS NULL))
        LIMIT 1";
        $query=$db->prepare($sql);
        $query->execute([json_encode($keys,JSON_THROW_ON_ERROR),$id]);
        if($query->fetchColumn())throw new \InvalidArgumentException('OVERLAPPING_GSC_ROWS');
        return $keys;
    }
}
