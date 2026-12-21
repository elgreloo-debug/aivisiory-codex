<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Platform\DataForSeoAdapter as DFS;
require_once __DIR__.'/../Platform/DataForSeoAdapter.php';

/** A closed, synthetic US bicycle market. Dates, prices and URLs are examples. */
final class Sample {
    public const MARKETS=['Seattle,Washington,United States','Portland,Oregon,United States'];
    public const RIVALS=['spokes.example','pedal.example'];
    // term, group, monthly volume, CPC (USD), KD, positions for three sites
    public const TERMS=[
        ['buy city bike','city',2400,1.3,42,4,2,7],
        ['best commuter bike','city',3600,1.1,52,14,3,1],
        ['city bike size guide','city',900,.62,22,8,11,3],
        ['buy bike helmet','safety',5400,1.7,64,6,2,13],
        ['how to fit a helmet','safety',1800,.4,31,22,7,6],
        ['bike helmet vs skate helmet','safety',720,.53,37,11,18,2],
        ['bike repair near me','repair',8100,2.8,71,3,8,5],
        ['how to fix a flat tire','repair',4400,.34,49,27,4,9],
        ['bike repair cost','repair',2600,1.9,45,16,6,8],
    ];
    public const CENTRES=[[47.6062,-122.3321],[45.5152,-122.6784]];
    public const DEVICES=['desktop','mobile'];
    public const PATHS=['/city','/guide/commute','/guide/size','/helmets','/guide/helmet','/guide/skate','/repair','/guide/tire','/repair/prices'];
    // Independent city listings, not a measurement at the centre of the grid.
    public const CITY_MAPS=[
        [[1,'City Gear',4.8],[2,'Velo',3.8],[5,'Bike Pro',4.1]],
        [[1,'Bike Pro',4.3],[3,'Velo',4.0],[6,'City Gear',4.6]],
    ];
    public const GRID=[[6,4,8,4,2,6,3,1,5],[8,7,9,5,4,8,3,2,6]];
    public const PORTLAND_REVIEWS=[
        [5,'Helpful fitting'],[3,'Long queue'],[4,'Good selection'],[2,'Missing part'],[1,'Late pickup']
    ];
    public const REVIEWS=[
        [5,'Fast service and helpful staff'],[4,'Good bikes'],[2,'Slow delivery'],[5,'Excellent repair'],[3,'Picked up on Tuesday']
    ];
    // source, path, anchor, first day, last day, response, relation, topic
    public const LINKS=[
        ['cycle.example/news','/city','Velo',1,30,200,'follow','city'],
        ['cycle.example/top','/city','city bikes',2,30,200,'follow','city'],
        ['sport.example/list','/helmets','Velo',1,19,200,'follow','safety'],
        ['citymag.example/bike','/old','Velo',4,30,404,'follow','city'],
        ['ride.example/review','/helmets','helmets',19,30,200,'nofollow','safety'],
        ['promo.example/post','/repair','buy cheap links',24,30,200,'follow','ads'],
        ['workshop.example/forum','/repair','Velo',12,30,200,'follow','repair'],
    ];
    public const DONORS=[
        ['cycle.example'=>'city','rider.example'=>'city','smith.example'=>'repair','promo.example'=>'ads'],
        ['sport.example'=>'safety','ride.example'=>'safety','west.example'=>'repair']
    ];
    // Market, device, then [advertiser, term, paid rank, title].
    public const ADS=[
        [
            [[0,0,1,'City bikes from $399'],[0,3,1,'Certified helmets'],[1,0,2,'Try a city bike'],[1,6,1,'Same day repair']],
            [[0,0,1,'City bikes nearby'],[0,6,1,'Book bike repair'],[1,3,1,'Shop helmets']],
        ],
        [
            [[0,3,1,'Portland helmets'],[1,6,1,'Portland repair'],[1,8,1,'Get a repair quote']],
            [[0,6,2,'Mobile repair booking'],[0,8,1,'Repair estimates'],[1,6,1,'Portland repair today']],
        ],
    ];
    // Source, keyword index, quote, day, link count, direct target (false = absent, null = unchecked).
    public const ARTICLES=[
        ['cycle.example/news',0,'Velo offers excellent city bikes',28,31,'/city'],
        ['citymag.example/test',0,'Velo delivery was slow',23,18,false],
        ['commute.example/top',1,'Best bikes for commuters',21,43,false],
        ['commute.example/size',2,'City bike size guide',20,0,null],
        ['ride.example/review',3,'Good helmets from Velo',27,24,'/helmets'],
        ['ride.example/fit',4,'How to fit a helmet',22,null,null],
        ['ride.example/sports',5,'Bike and skate helmets compared',20,12,false],
        ['workshop.example/forum',6,'Velo repair centre opens',25,9,'/repair'],
        ['cycling.example/flat',7,'Quick flat tire fixes',18,17,false],
        ['cycling.example/cost',8,'VELO repairs were good but slow',19,5,null],
    ];

    public static function envelope(array $task,array $result):array {
        return ['_fixture'=>['status'=>'DEMO','provider'=>'dataforseo','live'=>false,'cost_is_synthetic'=>true],
            'status_code'=>20000,'cost'=>0,'tasks'=>[['data'=>$task,'cost'=>0,'status_code'=>20000,'result'=>$result]]];
    }

    public const IDEA_INPUT=['location_name'=>'United States','language_name'=>'English',
        'keywords'=>['city bike','bike helmet','bike repair']];

    public static function difficultyTask():array {
        return ['location_code'=>2840,'language_code'=>'en','keywords'=>array_column(self::TERMS,0)];
    }

    /** Bind the offline Labs response to the same request as the API preview. */
    public static function difficulty(?array $fixture=null):array {
        require_once __DIR__.'/SandboxFeed.php';
        $task=self::difficultyTask();
        if($fixture===null){
            $items=[];
            foreach(self::TERMS as $row)$items[]=['keyword'=>$row[0],'keyword_difficulty'=>$row[4]];
            $fixture=['tasks_error'=>0]+self::envelope($task,[['items_count'=>count($items),'items'=>$items]]);
        }
        DFS::assertFixtureBinding($task,$fixture);
        SandboxFeed::metrics('difficulty',$fixture);
        $values=array_fill_keys($task['keywords'],null);
        $seen=[];
        foreach($fixture['tasks'][0]['result'][0]['items'] as $item){
            $keyword=$item['keyword']??null;
            if(!is_string($keyword)||!array_key_exists($keyword,$values)||isset($seen[$keyword]))
                throw new \UnexpectedValueException('AMBIGUOUS_DIFFICULTY_KEYWORD');
            $seen[$keyword]=true;
            $values[$keyword]=$item['keyword_difficulty'];
        }
        return $values;
    }

    public static function ideas(int $market,?array $cityFixture=null):array {
        require_once __DIR__.'/SandboxFeed.php';
        $task=DFS::prepare('keyword_ideas',self::IDEA_INPUT)['body'][0];
        $cityTask=DFS::prepare('search_volume',['keywords'=>array_column(self::TERMS,0),
            'location_name'=>self::MARKETS[$market],'language_name'=>'English'])['body'][0];
        $items=$cityRows=[];
        foreach(self::TERMS as [$term,,$volume,$price]){
            $series=[];
            foreach([.84,.79,.93,1.07,1.13,1] as $m=>$weight){
                $series[]=['year'=>2026,'month'=>6+$m,'search_volume'=>(int)round($volume*$weight*($market?.8:1))];
            }
            $items[]=['keyword'=>$term,'keyword_info'=>['cpc'=>$price]];
            $cityRows[]=['keyword'=>$term,'search_volume'=>$series[5]['search_volume'],'monthly_searches'=>$series];
        }
        $fixture=self::envelope($task,[['items'=>$items]]);
        $cityFixture??=['tasks_error'=>0]+self::envelope($cityTask,$cityRows);
        DFS::assertFixtureBinding($task,$fixture);
        DFS::assertFixtureBinding($cityTask,$cityFixture);
        SandboxFeed::metrics('volume',$cityFixture);
        foreach($cityFixture['tasks'][0]['result'] as $result){
            if(!is_string($result['keyword']??null)||!array_key_exists('search_volume',$result))
                throw new \UnexpectedValueException('INCOMPLETE_DEMO_KEYWORDS');
        }
        return self::joinIdeas(DFS::normalize('keyword_ideas',$fixture)['items'],
            DFS::normalize('search_volume',$cityFixture)['items']);
    }

    /** Closed demo catalog. Never substitute national volume for a missing city result. */
    public static function joinIdeas(array $national,array $local):array {
        $ideas=array_column($national,null,'keyword');
        $volumes=array_column($local,null,'keyword');
        if(count($ideas)!==count($national)||count($volumes)!==count($local)
            ||count($ideas)!==count(self::TERMS)||count($volumes)!==count(self::TERMS))
            throw new \UnexpectedValueException('AMBIGUOUS_DEMO_KEYWORDS');
        $rows=[];
        foreach(self::TERMS as [$term]){
            $row=$ideas[$term]??null;
            $metrics=$volumes[$term]??null;
            if(!is_array($row)||!array_key_exists('cpc_usd',$row)||!is_array($metrics)
                ||!array_key_exists('search_volume',$metrics)||!array_key_exists('monthly_searches',$metrics)
                ||($metrics['search_volume']!==null&&(!is_int($metrics['search_volume'])||$metrics['search_volume']<0))
                ||($metrics['monthly_searches']!==null&&!is_array($metrics['monthly_searches']))
                ||($metrics['source']??null)!=='DataForSEO Google Ads')
                throw new \UnexpectedValueException('INCOMPLETE_DEMO_KEYWORDS');
            $row['search_volume']=$metrics['search_volume'];
            $row['trend']=$metrics['monthly_searches']??[];
            $row['volume_source']=$metrics['source'];
            $rows[]=$row;
        }
        return $rows;
    }

    public static function serp(string $host,int $index,int $market,int $device,int $day,int $depth=100):array {
        $term=self::TERMS[$index];
        $input=['keyword'=>$term[0],'location_name'=>self::MARKETS[$market],'device'=>self::DEVICES[$device],'depth'=>$depth,'language_name'=>'English'];
        $task=DFS::prepare('organic_serp',$input)['body'][0];
        $sites=[$host,...self::RIVALS];
        $placed=[];
        foreach($sites as $n=>$domain){
            $rank=max(1,$term[5+$n]+($market*($n+1))+$device*(2-$n)+[3,2,4,1,2,-1,0][$day]*($n===1?-1:1));
            while(isset($placed[$rank]))$rank++;
            $placed[$rank]=$domain;
        }
        $items=[];
        for($p=1;$p<=$depth;$p++){
            $domain=$placed[$p]??"result-$index-$p.example";
            $items[]=['type'=>'organic','rank_absolute'=>$p,'domain'=>$domain,'url'=>'https://'.$domain.self::PATHS[$index]];
        }
        return DFS::scopedSerpFixture($input,self::envelope($task,[['items'=>$items]]))['items'];
    }
}
