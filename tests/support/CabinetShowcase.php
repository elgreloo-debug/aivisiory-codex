<?php
declare(strict_types=1);

use AIVisiory\Research\{History,Study};
use AIVisiory\Dashboard\ProjectLifecycle;
require_once __DIR__.'/../../src/Dashboard/ProjectLifecycle.php';
require_once __DIR__.'/../../src/Research/History.php';

/** Synthetic rows for the isolated screenshot suite only. No HTTP entry point. */
final class CabinetShowcase
{
    private int $wallet=0;
    public array $versions=[];
    public function __construct(private LargeDatasetFixture $f){
        if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
            ||getenv('AIV_SHOWCASE')!=='1'||$f->db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')
            throw new RuntimeException('Isolated showcase database required');
    }
    public function seed():void {
        $f=$this->f;
        $p=$f->projects[0];
        $db=$f->db;
        ProjectLifecycle::archive($db,$f->tenant,$f->user,$p);
        ProjectLifecycle::restore($db,$f->tenant,$f->user,$p);
        ProjectLifecycle::archive($db,$f->tenant,$f->user,$f->projects[1]);
        $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',7500)")->execute([$f->user]);
        $this->wallet=(int)$db->lastInsertId();
        foreach([2500,5000] as $i=>$cents){
            $tag=bin2hex(random_bytes(10));
            $date='2026-11-'.($i?19:10).' 12:24:00';
            $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key,created_at) VALUES(?,?,?,?,'USD','COMPLETED',?,?)")
                ->execute([$this->wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$cents,$tag,$date]);
            $key='topup:'.$db->lastInsertId();
            $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference,created_at) VALUES(?,?,'TOPUP',?,0,?,?)")
                ->execute([$this->wallet,$key,$cents,'DEMO-capture-'.$tag,$date]);
        }
        $store=new History($db,$f->tenant,$f->user,$p,'large.example');
        $study=new Study('large.example');
        $terms=['кофе в зернах','кофе с доставкой','купить кофе','свежеобжаренный кофе','лучший кофе для эспрессо','кофе в зернах цена','арабика','кофе без кофеина','помол кофе для турки','капсулы для кофе','как выбрать кофе','кофе для фильтра','робуста','эфиопия иргачеффе','бразилия сантос','колумбия супремо','кофе для кофемашины','молотый кофе'];
        $changes=[-4,-3,-6,-1,-2,-4,-7,-2,-5,3,6,2,0,0,0,0,0,0];
        foreach(array_keys(Study::TYPES) as $type){
            $rows=json_decode(str_replace(['2026-03','Assistant'],['2026-02','Google AI Overview'],
                json_encode($study->examples($type),JSON_THROW_ON_ERROR)),true,32,JSON_THROW_ON_ERROR);
            if($type===10){
                foreach($rows as $i=>$row){
                    $rows[]=array_replace($row,['source'=>'DataForSEO','volume'=>1800+320*$i,'clicks'=>null,'url'=>null,'target'=>null]);
                }
            }
            if($type===13)$rows[]=array_replace($rows[0],['source'=>'https://journal.example/coffee','target'=>'https://large.example/old-catalog','hrefs'=>'https://large.example/old-catalog','code'=>404]);
            if($type===14){
                $rows=[];
                foreach($terms as $i=>$term)foreach($study->examples($type) as $j=>$row){
                    if($i===17&&!$j)continue;
                    $rows[]=array_replace($row,['date'=>$j?'2026-12-21':'2026-12-14','query'=>$term,'rank'=>10+$i%7+($j?$changes[$i]:0),'language'=>'ru']);
                }
            }
            $this->versions[$type]=$store->saveStudy($type,'Север · тестовые данные',$rows);
        }
        $signals=[];
        foreach(['catalog','guides/grind','delivery','coffee/ethiopia'] as $i=>$slug){
            $query=$terms[$i];
            $host=['beans.example','roasters.example','brew.example','beans.example'][$i];
            for($day=15;$day<=21;$day++){
                $row=['date'=>'2026-12-'.$day,'url'=>'https://large.example/'.$slug,'market'=>'US'];
                $signals[109][]=$row+['visits'=>95+14*$i+($day-15)*($i===2?-3:4)];
                if(!in_array($day,[15,21],true))continue;
                $d=$day===21?1:0;
                $pos=10+$i%7+$d*$changes[$i];
                $landing='https://'.$host.'/'.$slug;
                $signals[101][]=$row+['competitor'=>$host,'landing'=>$landing,'query'=>$query,'visits'=>850-110*$i+($i%2?23:-16)*$d,'rank'=>2+$i,'ownRank'=>$pos];
                $signals[102][]=$row+['query'=>$query,'difficulty'=>39+6*$i-$d,'cpc'=>1.25+$i/10,'currency'=>'USD','clicks'=>420-27*$i+12*$d];
                $signals[103][]=$row+['competitor'=>$host,'referrer'=>'https://coffee-news.example/'.$slug,'linked'=>(int)($i===$d),'topic'=>1];
                $signals[104][]=$row+['advertiser'=>$host,'query'=>$query,'ad'=>'Кофе свежей обжарки','position'=>2+$i+$d];
                $signals[105][]=$row+['engine'=>['ChatGPT','Gemini','Claude','Perplexity'][$i],'query'=>$query,'mentioned'=>(int)($i<2+$d),'tone'=>$i<2?'positive':'neutral','evidence'=>$landing];
                foreach(['page','domain'] as $scope)$signals[106][]=$row+['provider'=>'DEMO','scope'=>$scope,'score'=>$scope==='domain'?48+$d:28+$i*3+$d];
                $signals[107][]=$row+['query'=>$query,'rank'=>$pos,'landing'=>$landing];
                $signals[108][]=$row+['revenue'=>580-80*$i+($i%2?-60:50)*$d,'cost'=>160+48*$i,'currency'=>'USD'];
            }
        }
        foreach($signals as $kind=>$records)$store->saveSignals($kind,'Север · тестовые данные',json_encode($records,JSON_THROW_ON_ERROR));
    }
    public function cleanup():void {
        $db=$this->f->db;
        if($this->wallet){
            foreach(['wallet_ledger','wallet_topups'] as $table)$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$this->wallet]);
            $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$this->wallet]);
        }
        foreach(['research_history','project_lifecycle_events'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$this->f->tenant]);
    }
}
