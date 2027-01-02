<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/Discovery.php';

final class ResearchImport {
    public static function text(mixed $v,int $max=200):string {
        if(!is_string($v)||trim($v)===''||strlen($v)>$max||preg_match('/[\x00-\x1f]/u',$v)!==0)
            throw new \InvalidArgumentException('INVALID_TEXT');
        return trim($v);
    }
    /** Version names are limited in Unicode characters. Keep byte limits for URLs and payloads. */
    public static function label(string $value):string {
        $value=self::text($value,400);
        if(mb_strlen($value,'UTF-8')>100)throw new \InvalidArgumentException('INVALID_TEXT');
        return $value;
    }
    public static function url(mixed $v,?string $host=null):string {
        $url=self::text($v,2048);
        $p=parse_url($url);
        if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array($p['scheme']??'',['https','http'],true)
            ||isset($p['user'])||isset($p['port'])||($host!==null&&strtolower($p['host']??'')!==$host))
            throw new \InvalidArgumentException('INVALID_URL');
        return $url;
    }
    public static function decode(string $body):array {
        $body=trim(preg_replace('/^\xEF\xBB\xBF/','',$body)," \r\n");
        if($body===''||strlen($body)>1048576)throw new \InvalidArgumentException('SIZE');
        if(in_array($body[0],['[','{'],true)){
            try{
                $data=json_decode($body,true,16,JSON_THROW_ON_ERROR);
                if(!is_array($data))throw new \InvalidArgumentException();
                return array_is_list($data)?$data:($data['rows']??[$data]);
            }catch(\JsonException){
                return array_map(static fn($line)=>json_decode($line,true,12,JSON_THROW_ON_ERROR),explode("\n",$body));
            }
        }
        $f=fopen('php://memory','w+');
        fwrite($f,$body);rewind($f);
        $header=strtok($body,"\n");
        $sep=str_contains($header,"\t")?"\t":(str_contains($header,';')?';':',');
        $keys=fgetcsv($f,0,$sep,'"','');
        if(count($keys)!==count(array_unique($keys)))throw new \InvalidArgumentException('HEADER');
        $rows=[];
        while(($line=fgetcsv($f,0,$sep,'"',''))!==false){
            if(count($line)!==count($keys)||count($rows)>=5000)throw new \InvalidArgumentException('CSV');
            $rows[]=array_combine($keys,$line);
        }
        fclose($f);
        return $rows;
    }

    public static function keywords(array $rows,string $host):array {
        if(!$rows||count($rows)>5000)throw new \InvalidArgumentException('LIMIT');
        $out=[];
        foreach($rows as $r){
            if(!is_array($r))throw new \InvalidArgumentException();
            $term=mb_strtolower(preg_replace('/\s+/u',' ',self::text($r['keyword']??$r['query']??$r['DEMO keyword']??$r['keys'][0]??null)));
            $url=self::url($r['target']??$r['page']??$r['keys'][1]??null,$host);
            $row=['keyword'=>$term,'target'=>$url];
            foreach(['volume','clicks','impressions'] as $k){
                $v=$r[$k]??null;
                if($v===null||$v==='')continue;
                if(!is_int($v)&&!(is_string($v)&&preg_match('/^[0-9]{1,12}$/D',$v))||$v<0)throw new \InvalidArgumentException('METRIC');
                $row[$k]=(int)$v;
            }
            if(isset($out[$term])&&$out[$term]!==$row)throw new \InvalidArgumentException('CONFLICT');
            $out[$term]=$row;
        }
        return array_values($out);
    }

    public static function geo(array $rows,string $host):array {
        if(!$rows||count($rows)>500)throw new \InvalidArgumentException('LIMIT');
        $out=[];
        foreach($rows as $r){
            if(!is_array($r))throw new \InvalidArgumentException();
            $a=[];
            foreach(['system','model','mode','market','language','date','prompt','text'] as $key)
                $a[$key]=self::text($r[$key]??null,match($key){'text'=>12000,'prompt'=>1000,default=>100});
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$a['date']);
            if(!$date||$date->format('Y-m-d')!==$a['date']||$a['date']>gmdate('Y-m-d'))throw new \InvalidArgumentException('DATE');
            if(!is_int($r['version']??null)||$r['version']<1||!array_key_exists('links',$r))throw new \InvalidArgumentException('VERSION');
            $a['version']=$r['version'];
            foreach(['commercial','recommended'] as $key){
                if(!is_bool($r[$key]??null))throw new \InvalidArgumentException('FLAG');
                $a[$key]=$r[$key];
            }
            foreach(['entities','links'] as $key){
                if($key==='links'&&$r[$key]===null){$a[$key]=null;continue;}
                if(!is_array($r[$key]??null)||!array_is_list($r[$key])||count($r[$key])>50)throw new \InvalidArgumentException('LIST');
                $a[$key]=[];
                foreach($r[$key] as $v){
                    if($key==='links')$a[$key][]=self::url($v);
                    elseif(is_string($v)&&filter_var($v,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))$a[$key][]=strtolower($v);
                    else throw new \InvalidArgumentException('DOMAIN');
                }
            }
            $key=$a['prompt'].'@'.$a['version'];
            if(isset($out[$key])&&$out[$key]!==$a)throw new \InvalidArgumentException('CONFLICT');
            $out[$key]=$a;
        }
        $rows=array_values($out);
        Discovery::radar($rows,[$host]);
        return $rows;
    }
}
