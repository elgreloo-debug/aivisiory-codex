<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/ResearchImport.php';
require_once __DIR__.'/StudyMarkets.php';
require_once __DIR__.'/StudySources.php';
require_once __DIR__.'/StudyRevenue.php';
require_once __DIR__.'/../ServiceWorkbench/AttributedCount.php';

final class Study {
    use StudyMarkets, StudyRevenue;
    public const TYPES=[
        10=>'Семантика|Семантика|Keywords',11=>'GEO и факты|GEO та факти|GEO and facts',
        12=>'Роботы и переходы ИИ|Роботи й переходи ШІ|AI bots and referrals',
        13=>'Ссылки и размещения|Посилання й розміщення|Links and outreach',
        14=>'Позиции и конкуренты|Позиції й конкуренти|Ranks and competitors',
        15=>'Выручка и атрибуция|Виторг і атрибуція|Revenue and attribution',
        16=>'Прогноз и маржа|Прогноз і маржа|Forecast and margin',
        17=>'Эксперименты|Експерименти|Experiments',
        18=>'Филиалы и каталоги|Філії й каталоги|Branches and directories',
        19=>'Отзывы|Відгуки|Reviews',20=>'Карты и конкуренты|Мапи й конкуренти|Maps and rivals',
        21=>'Профиль компании|Профіль компанії|Business profile',
    ];
    public function __construct(private string $host){}
    public function examples(int $type):array {
        $url='https://'.$this->host.'/coffee';
        $row=match($type){
            10=>['date'=>'2026-03-01','country'=>'US','language'=>'en','query'=>'how to brew coffee','tag'=>'coffee','source'=>'GSC','url'=>$url,'target'=>$url,'clicks'=>42,'volume'=>null,'searches'=>null,'zero'=>null,'related'=>'coffee ratio'],
            11=>['date'=>'2026-03-01','engine'=>'Assistant','prompt'=>'Delivery time?','fact'=>'Delivery','approved'=>'24h','claim'=>'48h','citation'=>null,'url'=>$url,'review'=>'pending'],
            12=>['date'=>'2026-03-01','source'=>'GA4','url'=>$url,'referrer'=>'chatgpt.com','verified'=>true,'sessions'=>15,'events'=>3,'revenue'=>90.0,'currency'=>'USD','agent'=>null,'status'=>null,'bytes'=>null],
            13=>['date'=>'2026-03-01','index'=>'sample','source'=>'https://review.example/best','target'=>$url,'linked'=>true,'code'=>200,'anchor'=>'Coffee','rel'=>'follow','topic'=>true,'ip'=>'192.0.2.5','dnsDate'=>'2026-03-01','owner'=>'Alex','stage'=>'live','cost'=>15.0,'currency'=>'USD','replacement'=>null,'brand'=>'Coffee','text'=>'Try Coffee','hrefs'=>$url],
            14=>['date'=>'2026-03-01','engine'=>'Google','country'=>'US','language'=>'en','device'=>'desktop','query'=>'coffee','rank'=>7,'competitor'=>'review.example','rivalRank'=>6,'threshold'=>3,'block'=>'AI Overview','owned'=>false,'screen'=>'1440x900','pixel'=>342,'evidence'=>'https://review.example/results','update'=>null,'confirmed'=>false,'gscClicks'=>60,'video'=>null,'channel'=>null],
            15=>['date'=>'2026-03-01','transaction'=>'order-1','url'=>$url,'currency'=>'USD','amount'=>125.0,'refund'=>5.0,'channels'=>'Organic > Direct','query'=>'coffee','clicks'=>8],
            16=>['date'=>'2026-03-01','currency'=>'USD','visits'=>1000,'conversion'=>0.03,'average'=>60.0,'margin'=>0.35,'cost'=>115.0,'lowVisits'=>1100,'highVisits'=>1300,'seasonal'=>2000.0,'actual'=>1450.0,'complete'=>true],
            17=>['date'=>'2026-03-01','metric'=>'clicks','group'=>'test','url'=>$url,'before'=>50.0,'after'=>80.0],
            18=>['date'=>'2026-03-01','branch'=>'London','directory'=>'https://directory.example/shop','name'=>'Coffee Shop','address'=>'10 High Street','phone'=>'+44 20 1234 5678','listedName'=>'Coffee Shop','listedAddress'=>'10 High St','listedPhone'=>'+442012345678','present'=>true],
            19=>['date'=>'2026-03-01','branch'=>'London','source'=>'https://directory.example/review','rating'=>4,'review'=>'Good coffee','draft'=>'Thank you','stage'=>'draft'],
            20=>['date'=>'2026-03-01','query'=>'coffee','language'=>'en','lat'=>51.5,'lon'=>-0.12,'radius'=>2.0,'business'=>'Coffee Shop','rank'=>3,'own'=>true],
            21=>['date'=>'2026-03-01','location'=>'locations/123','branch'=>'London','name'=>'Coffee Shop','address'=>'10 High Street','phone'=>'+44 20 1234 5678','url'=>$url],
            default=>throw new \InvalidArgumentException()
        };
        $second=match($type){
            10=>['date'=>'2026-03-02','url'=>$url.'/guide','clicks'=>65],
            11=>['date'=>'2026-03-02','claim'=>'24h','citation'=>$url],
            12=>['source'=>'log','agent'=>'GPTBot','verified'=>false,'status'=>200,'bytes'=>4200,'referrer'=>null,'sessions'=>null,'events'=>null,'revenue'=>null],
            13=>['date'=>'2026-03-02','linked'=>false,'hrefs'=>'','stage'=>'lost','replacement'=>$url.'/guide'],
            14=>['date'=>'2026-03-02','rank'=>4,'rivalRank'=>11,'owned'=>true],
            15=>['query'=>'coffee shop','clicks'=>2],
            16=>['date'=>'2026-03-02','complete'=>false,'actual'=>null],
            17=>['group'=>'control','url'=>$url.'/other','before'=>60.0,'after'=>65.0],
            18=>['directory'=>'https://other.example/shop','present'=>false],
            19=>['source'=>'https://directory.example/2','rating'=>5,'stage'=>'reviewed'],
            21=>['location'=>'locations/456','branch'=>'Manchester','address'=>'1 King Street'],
            20=>['own'=>false,'rank'=>1,'business'=>'Tea House']
        };
        return [$row,array_replace($row,$second)];
    }
    public function normalize(int $type,array $rows):array {
        $schema=$this->examples($type)[0];
        if($type===12)$schema['quality']=null;
        if(!$rows||!array_is_list($rows)||count($rows)>($type===10?5000:1000))throw new \InvalidArgumentException('LIMIT');
        $unique=[];
        foreach($rows as $i=>$r){
            if($type===12&&is_array($r)){
                $r+=['quality'=>null];
                if($r['quality']!==null&&(!is_string($r['quality'])||!preg_match('/^(?:PARTIAL|THRESHOLDED|SAMPLED|GROUPED)(?:, (?:PARTIAL|THRESHOLDED|SAMPLED|GROUPED)){0,3}$/D',$r['quality'])))
                    throw new \InvalidArgumentException('QUALITY');
            }
            if(!is_array($r)||array_diff_key($r,$schema)||array_diff_key($schema,$r))throw new \InvalidArgumentException('HEADER');
            $row=[];
            foreach($schema as $key=>$sample){
                $v=$r[$key];
                if($type===10&&is_string($r['source'])&&strtoupper($r['source'])==='DATAFORSEO'&&in_array($key,['url','target','clicks'],true)&&($v===null||$v==='')){$row[$key]=null;continue;}
                if(($sample===null||in_array($key,['actual','revenue','events','sessions','referrer','gscClicks','pixel'],true))&&($v===null||$v==='')){$row[$key]=null;continue;}
                if(in_array($key,['hrefs','listedName','listedAddress','listedPhone','draft'],true)&&$v===''){$row[$key]='';continue;}
                if($type===12&&$key==='events'){
                    $v=\AIVisiory\ServiceWorkbench\AttributedCount::normalize($v);
                    self::check($v<=1000000000);
                }elseif(is_bool($sample)){
                    $v=match($v){'true',true,'1',1=>true,'false',false,'0',0=>false,default=>throw new \InvalidArgumentException('BOOLEAN')};
                }elseif(is_int($sample)||in_array($key,['zero','volume','searches','pixel','bytes','sessions','events','status','gscClicks'],true)){
                    $v=filter_var(is_bool($v)?null:$v,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000000]]);
                    if($v===false)throw new \InvalidArgumentException('INTEGER');
                }elseif(is_float($sample)||in_array($key,['actual','revenue'],true)){
                    if(is_bool($v)||!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1e9||($v<0&&!in_array($key,['lat','lon'],true)))throw new \InvalidArgumentException('NUMBER');
                    $v=(float)$v;
                }else{
                    $v=ResearchImport::text($v,2048);
                    if(in_array($key,['date','dnsDate'],true)&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||gmdate('Y-m-d',strtotime($v.' UTC')?:0)!==$v))throw new \InvalidArgumentException('DATE');
                    if(in_array($key,['url','target','replacement','citation','evidence','directory'],true)||($key==='source'&&in_array($type,[13,19],true)))
                        ResearchImport::url($v,in_array($key,['url','target','replacement'],true)?$this->host:null);
                    if($key==='ip'&&!filter_var($v,FILTER_VALIDATE_IP))throw new \InvalidArgumentException('IP');
                    if($key==='currency'&&!preg_match('/^[A-Z]{3}$/D',$v))throw new \InvalidArgumentException('CURRENCY');
                }
                if(is_string($v)&&strlen($v)>256&&!in_array($key,['source','query','target','url','citation','prompt','text','claim','hrefs','review','draft','directory','evidence','replacement','update'],true))throw new \InvalidArgumentException('SIZE');
                $row[$key]=$v;
            }
            if($type===10){
                $row['query']=mb_strtolower($row['query']);
                $row['country']=strtoupper($row['country']);
                $row['language']=strtolower($row['language']);
                $row['source']=strtoupper($row['source']);
            }
            $unique[hash('sha256',serialize($row))]=$row;
        }
        $out=array_values($unique);
        usort($out,fn($a,$b)=>strcmp($a['date'],$b['date']));
        return $out;
    }
    public function run(int $type,array $input):array {
        $rows=$this->normalize($type,$input);
        $data=match($type){
            10=>$this->terms($rows),11=>$this->facts($rows),12=>$this->traffic($rows),
            13=>$this->links($rows),14=>$this->ranks($rows),15=>$this->sales($rows),
            16=>$this->profit($rows),17=>$this->experiment($rows),18=>$this->branches($rows),
            19=>$this->reviews($rows),20=>$this->maps($rows),21=>$this->locations($rows)
        };
        return ['rows'=>$rows,'result'=>$data,'duplicates'=>count($input)-count($rows)];
    }
    private static function check(bool $ok):void {if(!$ok)throw new \InvalidArgumentException('INCONSISTENT');}
    private static function key(array $r,string $fields):string {
        return json_encode(array_map(fn($k)=>$r[$k],explode(' ',$fields)),JSON_THROW_ON_ERROR);
    }
    private function locations(array $rows):array {
        $keys=[];
        foreach($rows as $r){
            self::check(preg_match('~^locations/[0-9]+$~D',$r['location'])===1&&!isset($keys[$r['location']]));
            $keys[$r['location']]=true;
        }
        return $rows;
    }
    private function terms(array $rows):array {
        $groups=$out=$last=[];
        foreach($rows as $r){
            self::check(($r['zero']===null&&$r['searches']===null)||($r['searches']>0&&$r['zero']!==null&&$r['zero']<=$r['searches']&&!in_array(strtoupper($r['source']),['GA4','GSC'],true)));
            self::check($r['volume']===null||$r['source']!=='GSC');
            $key=self::key($r,'country language query source tag');
            $group=&$groups[$r['date']][$key];
            self::check(!isset($group[$r['url']]));
            $group[$r['url']]=$r;
            unset($group);
        }
        foreach($groups as $day=>$queries)foreach($queries as $key=>$pages){
            uasort($pages,fn($a,$b)=>$b['clicks']<=>$a['clicks']?:strcmp($a['url'],$b['url']));
            $r=reset($pages);
            $question=preg_match('/[?？]$|^(?:who|where|what|which|when|why|how|is|can|does|как|зачем|когда|сколько|что|где|почему|кто|як|скільки|що|коли|чому|де|хто)\b/iu',$r['query'])===1;
            $out[]=['query'=>$r['query'],'target'=>$r['target'],'question'=>$question,'volume'=>$r['volume'],'pages'=>$r['url']===null?null:count($pages),'previous'=>$last[$key]??null,'conflict'=>count(array_unique(array_column($pages,'target')))>1,
                'zero %'=>$r['searches']?round(100*$r['zero']/$r['searches'],2):null]+$r;
            $last[$key]=$r['url'];
        }
        return $out;
    }
    private function facts(array $rows):array {
        $last=$out=[];
        foreach($rows as $r){
            self::check(in_array($r['review'],['pending','reviewed','rejected'],true));
            if($r['review']==='rejected'){
                $out[]=$r+['conflict'=>null,'previous'=>null,'cited'=>null,'suggestion'=>null,'action'=>'rejected'];
                continue;
            }
            $key=self::key($r,'engine prompt fact url');
            $cited=$r['citation']===$r['url'];
            $out[]=$r+['conflict'=>$r['claim']!==$r['approved'],'previous'=>$last[$key]??null,'cited'=>$cited,
                'suggestion'=>$cited?null:$r['fact'].' — '.$r['approved'],
                'action'=>$r['claim']!==$r['approved']?'review':($cited?'monitor':'publish evidence')];
            $last[$key]=$cited;
        }
        return $out;
    }
    private function traffic(array $rows):array {
        foreach($rows as &$r){
            self::check(in_array($r['source'],['log','GA4'],true));
            if($r['source']==='log'){
                self::check($r['sessions']===null&&$r['events']===null&&$r['revenue']===null);
                self::check($r['agent']!==null&&$r['status']>=100&&$r['status']<600&&$r['bytes']!==null);
                $r['classification']=$r['verified']?'verified log':'unverified agent';
            }else{
                self::check($r['agent']===null&&$r['bytes']===null&&$r['status']===null&&$r['sessions']!==null&&$r['events']!==null&&$r['revenue']!==null);
                $r['classification']=$r['verified']&&in_array(strtolower($r['referrer']??''),['chatgpt.com','perplexity.ai','www.perplexity.ai','gemini.google.com','claude.ai','copilot.microsoft.com'],true)?'AI referral':'unverified referral';
            }
        }
        return $rows;
    }
}
