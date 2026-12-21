<?php
declare(strict_types=1);
namespace AIVisiory\Research;

final class StudySources {
    public static function parse(int $type,string $body,string $host):array {
        if(strlen($body)>1048576)throw new \InvalidArgumentException('SIZE');
        $text=ltrim(preg_replace('/^\xEF\xBB\xBF/','',$body));
        if(str_starts_with($text,'{')&&in_array($type,[10,12],true)){
            try{$data=json_decode($text,true,30,JSON_THROW_ON_ERROR);}
            catch(\JsonException){return ResearchImport::decode($body);}
            if($type===10&&isset($data['tasks']))return self::suggestions($data);
            if($type===12&&isset($data['dimensionHeaders']))return self::referrals($data,$host);
        }
        return ResearchImport::decode($body);
    }
    private static function requireValue(bool $valid):void {
        if(!$valid)throw new \InvalidArgumentException('SOURCE');
    }
    private static function suggestions(array $data):array {
        self::requireValue(($data['status_code']??0)===20000&&is_array($data['tasks']));
        $rows=[];
        foreach($data['tasks'] as $task){
            self::requireValue(($task['status_code']??0)===20000&&is_array($task['result']??null));
            foreach($task['result'] as $result){
                $market=$result['location_code']??$task['data']['location_code']??null;
                $language=$result['language_code']??$task['data']['language_code']??null;
                self::requireValue(is_int($market)&&$market>0&&is_string($language)&&is_array($result['items']??null));
                foreach($result['items'] as $item){
                    $kw=$item['keyword_data']??$item;
                    $info=$kw['keyword_info']??null;
                    self::requireValue(is_array($info)&&($kw['location_code']??$market)===$market&&($kw['language_code']??$language)===$language);
                    $seed=$result['seed_keyword']??$task['data']['keyword']??null;
                    self::requireValue(is_string($seed)&&is_string($info['last_updated_time']??null));
                    $rows[]=['date'=>substr($info['last_updated_time'],0,10),'country'=>'location-'.$market,
                        'language'=>$language,'query'=>$kw['keyword']??null,'tag'=>$seed,'source'=>'DataForSEO',
                        'url'=>null,'target'=>null,'clicks'=>null,'volume'=>$info['search_volume']??null,
                        'searches'=>null,'zero'=>null,'related'=>$seed];
                    self::requireValue(count($rows)<=5000);
                }
            }
        }
        return $rows;
    }
    private static function values(array $headers,array $values):array {
        $keys=array_column($headers,'name');
        $fields=array_column($values,'value');
        self::requireValue(count($keys)===count($headers)&&count(array_unique($keys))===count($keys)&&count($keys)===count($fields)&&count($values)===count($fields));
        return array_combine($keys,$fields);
    }
    private static function referrals(array $data,string $host):array {
        $currency=$data['metadata']['currencyCode']??null;
        self::requireValue(is_array($data['rows']??null)&&is_string($currency)&&count($data['rows'])<=1000);
        $meta=$data['metadata'];
        $flags=[];
        if(array_key_exists('rowCount',$data)){
            $count=$data['rowCount'];
            self::requireValue(is_int($count)&&$count>=count($data['rows']));
            if($count>count($data['rows']))$flags[]='PARTIAL';
        }
        foreach(['subjectToThresholding'=>'THRESHOLDED','dataLossFromOtherRow'=>'GROUPED'] as $key=>$flag){
            if(!array_key_exists($key,$meta))continue;
            self::requireValue(is_bool($meta[$key]));
            if($meta[$key])$flags[]=$flag;
        }
        if(array_key_exists('samplingMetadatas',$meta)){
            self::requireValue(is_array($meta['samplingMetadatas']));
            if($meta['samplingMetadatas'])$flags[]='SAMPLED';
        }
        $out=[];
        foreach($data['rows'] as $r){
            $d=self::values($data['dimensionHeaders'],$r['dimensionValues']??[]);
            $m=self::values($data['metricHeaders']??[],$r['metricValues']??[]);
            $path=$d['landingPagePlusQueryString']??$d['landingPage']??'';
            $date=$d['date']??'';
            self::requireValue(strtolower($d['hostName']??'')===$host&&preg_match('~^/(?!/)~',$path)===1
                &&preg_match('/^\d{8}$/D',$date)===1&&isset($d['sessionSource'],$d['sessionMedium'],$m['sessions'],$m['keyEvents'],$m['totalRevenue']));
            $out[]=['date'=>substr($date,0,4).'-'.substr($date,4,2).'-'.substr($date,6),'source'=>'GA4','url'=>'https://'.$host.$path,
                'referrer'=>$d['sessionSource'],'verified'=>$d['sessionMedium']==='referral','sessions'=>$m['sessions'],
                'events'=>$m['keyEvents'],'revenue'=>$m['totalRevenue'],'currency'=>$currency,'quality'=>$flags?implode(', ',$flags):null,'agent'=>null,'status'=>null,'bytes'=>null];
        }
        return $out;
    }
}
