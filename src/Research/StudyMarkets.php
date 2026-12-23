<?php
declare(strict_types=1);
namespace AIVisiory\Research;

trait StudyMarkets {
    private function links(array $rows):array {
        $network=$addresses=$last=$out=$daily=$seen=$incomplete=$owners=$anchors=[];
        foreach($rows as $i=>$r){
            $ip=inet_pton($r['ip']);
            self::check($ip!==false&&$r['dnsDate']<=$r['date']&&$r['code']>=200&&$r['code']<=599);
            $domain=strtolower(parse_url($r['source'],PHP_URL_HOST));
            $subnet=strlen($ip)===4?inet_ntop(substr($ip,0,3)."\0").'/24':inet_ntop(substr($ip,0,8).str_repeat("\0",8)).'/64';
            $key=self::key($r,'index date');
            $network[$key][$subnet][$domain]=true;
            $owners[$key][$r['owner']][$domain]=true;
            if($r['anchor']!=='-'&&$r['linked'])$anchors[$key][$subnet][mb_strtolower($r['anchor'])][$domain]=true;
            if(in_array($r['code'],[408,429],true)||$r['code']>=500)$incomplete[$r['index']][$r['date']]=true;
            $addresses[$key][inet_ntop($ip)][$domain]=true;
            $rows[$i]+=compact('domain','subnet');
            $rows[$i]['ip']=inet_ntop($ip);
            $present=false;
            foreach(preg_split('/\s+/',trim($r['hrefs']),-1,PREG_SPLIT_NO_EMPTY) as $href){
                ResearchImport::url($href);
                if(strtolower(parse_url($href,PHP_URL_HOST))===$this->host)$present=true;
            }
            self::check($r['linked']===$present&&(!$present||in_array($r['target'],preg_split('/\s+/',$r['hrefs']),true)));
            $live=$present&&$r['code']<300;
            $rows[$i]['live']=$live;
            $daily[$r['index']][$r['date']]??=[];
            if($live)$daily[$r['index']][$r['date']][$domain]=true;
        }
        $stats=[];
        foreach($daily as $index=>$dates){
            $prior=$date=null;
            foreach($dates as $day=>$domains){
                $gap=$date?(strtotime($day.' UTC')-strtotime($date.' UTC'))/86400:null;
                $complete=!isset($incomplete[$index][$day]);
                $comparable=$complete&&$gap==1&&!isset($incomplete[$index][$date]);
                $stats[$index][$day]=['domains'=>$complete?count($domains):null,'interval days'=>$gap,
                    'gained'=>$comparable?count(array_diff_key($domains,$prior)):null,'lost'=>$comparable?count(array_diff_key($prior,$domains)):null];
                $past=$daily[$index];
                $priorWeek=gmdate('Y-m-d',strtotime($day.' UTC')-604800);
                $base=$past[$priorWeek]??null;
                $stats[$index][$day]['weekly Δ %']=$complete&&$base&&!isset($incomplete[$index][$priorWeek])?round(100*(count($domains)/count($base)-1),2):null;
                $stats[$index][$day]['anomaly']=isset($stats[$index][$day]['weekly Δ %'])?abs($stats[$index][$day]['weekly Δ %'])>=30:null;
                $date=$day;$prior=$domains;
            }
        }
        foreach($rows as $r){
            $key=self::key($r,'index date');
            $pair=self::key($r,'index source target');
            self::check(!isset($seen[$key][$pair]));
            $seen[$key][$pair]=true;
            $near=count($network[$key][$r['subnet']]);
            $same=count($addresses[$key][$r['ip']]);
            $retry=in_array($r['code'],[408,429],true)||$r['code']>=500;
            $lost=($last[$pair]['live']??false)&&!$r['live']&&!$retry;
            $sameAnchor=count($anchors[$key][$r['subnet']][mb_strtolower($r['anchor'])]??[])>1;
            $shared=count($owners[$key][$r['owner']])>1;
            $quality=$r['live']?40+30*(int)$r['topic']+20*(int)!preg_match('/\b(nofollow|ugc|sponsored)\b/i',$r['rel'])+10*(int)($r['anchor']!=='-'):0;
            $out[]=['date'=>$r['date'],'domain'=>$r['domain'],'action'=>$retry?'retry':($lost?($r['replacement']??'restore'):'monitor'),
                'score'=>$retry?null:$quality,'mention'=>!$r['linked']&&$r['code']<300&&mb_stripos($r['text'],$r['brand'])!==false,
                'same IP'=>$same,'same subnet'=>$near,'signal'=>$same>1?'shared IP':($near>1?'shared network':null),
                'same manager'=>$shared,'shared anchor'=>$sameAnchor,'confidence'=>$near>1?($sameAnchor&&$same>1?'medium':'low'):null,
                'changed'=>$r['live']&&isset($last[$pair])&&self::key($r,'anchor rel')!==self::key($last[$pair],'anchor rel')]+$stats[$r['index']][$r['date']]+$r;
            if(!$retry)$last[$pair]=$r;
        }
        return $out;
    }
    private function ranks(array $rows):array {
        $last=$series=$out=$seen=[];
        foreach($rows as $r){
            self::check(in_array($r['engine'],['Bing','Google','YouTube'],true)&&$r['threshold']>0);
            if($r['engine']==='YouTube')self::check($r['video']!==null&&$r['channel']!==null);
            if($r['pixel']!==null)self::check((bool)preg_match('/^[1-9]\d{1,4}x[1-9]\d{1,4}$/D',$r['screen']));
            self::check(!$r['owned']||$r['block']!=='-');
            $key=self::key($r,'engine country language device query competitor screen video channel');
            self::check(!isset($seen[$key][$r['date']]));
            $seen[$key][$r['date']]=true;
            $old=$last[$key]??null;
            self::check($r['rank']<=10000&&$r['rivalRank']<=10000);
            $delta=$old&&$old['rivalRank']&&$r['rivalRank']?$old['rivalRank']-$r['rivalRank']:null;
            $update=$r['confirmed']&&$r['engine']==='Google'?$r['update']:null;
            if($update!==null){
                ResearchImport::url($update);
                self::check(in_array(strtolower(parse_url($update,PHP_URL_HOST)),['status.search.google.com','developers.google.com'],true));
            }
            if(!$old||strtotime($r['date'].' UTC')-strtotime($old['date'].' UTC')!==86400)$series[$key]=[];
            $s=&$series[$key];
            $s[]=$r['rank']?100/$r['rank']:0;
            if(count($s)>30)array_shift($s);
            $n=count($s);
            $prediction=$range=$error=null;
            if($n>=7){
                // Persistence baseline. Backtest the same one-day forecast on preceding observations.
                $errors=[];
                for($j=1;$j<$n;$j++)$errors[]=abs($s[$j]-$s[$j-1]);
                $error=round(array_sum($errors)/count($errors),2);
                $prediction=round(end($s),2);
                $range=max(0,$prediction-max($errors)).' – '.min(100,$prediction+max($errors));
            }
            $out[]=['date'=>$r['date'],'engine'=>$r['engine'],'query'=>$r['query'],'rank'=>$r['rank']?:null,
                'previousDate'=>$old['date']??null,
                'ownMovement'=>$old&&$old['rank']&&$r['rank']?$old['rank']-$r['rank']:null,
                'rankDeficit'=>$r['rank']&&$r['rivalRank']?max(0,$r['rank']-$r['rivalRank']):null,
                'rival Δ'=>$delta,'alert'=>$delta!==null&&abs($delta)>=$r['threshold'],'previous block'=>$old['block']??null,
                'previous owned'=>$old['owned']??null,'update'=>$update,'gscClicks'=>$r['engine']==='Google'?$r['gscClicks']:null,
                'visibility +1d'=>$prediction,'range'=>$range,'MAE'=>$error,'review date'=>gmdate('Y-m-d',strtotime($r['date'].' UTC')+180*86400)]+$r;
            $last[$key]=$r;
            unset($s);
        }
        return $out;
    }
    private function branches(array $rows):array {
        $norm=fn($v)=>preg_replace('/[^\pL\pN]/u','',mb_strtolower($v));
        foreach($rows as &$r){
            $diff=[];
            foreach(['name','address','phone'] as $k){
                $ref=$norm($r[$k]);
                self::check($ref!=='');
                if($r['present']&&$ref!==$norm($r['listed'.ucfirst($k)]))$diff[]=$k;
            }
            $r=['action'=>!$r['present']?'missing':($diff?implode(', ',$diff):'match')]+$r;
        }
        return $rows;
    }
    private function reviews(array $rows):array {
        foreach($rows as $r)self::check($r['rating']>=1&&$r['rating']<=5&&in_array($r['stage'],['draft','reviewed','pending'],true));
        usort($rows,fn($a,$b)=>[$a['stage']==='reviewed',$a['rating']]<=>[$b['stage']==='reviewed',$b['rating']]);
        return $rows;
    }
    private function maps(array $rows):array {
        $own=$out=[];
        foreach($rows as $r){
            self::check(abs($r['lat'])<=90&&abs($r['lon'])<=180&&$r['radius']>0);
            $k=self::key($r,'date lat lon radius language query');
            if($r['own']){
                self::check(!isset($own[$k]));
                $own[$k]=$r['rank'];
            }
        }
        foreach($rows as $r){
            $rank=$own[self::key($r,'date lat lon radius language query')]??null;
            $out[]=['business'=>$r['business'],'rank'=>$r['rank']?:null,'gap'=>$rank&&$r['rank']?$rank-$r['rank']:null]+$r;
        }
        return $out;
    }
}
