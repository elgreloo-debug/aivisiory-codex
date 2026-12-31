<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\Seo\PageObservations as Evidence;

final class VisitReview
{
    private static function ratio(int $n,int $d):?float
    {
        Evidence::valid($n>=0&&$n<=$d);
        return $d?round(100*$n/$d,6):null;
    }
    private static function coord(mixed $v):int
    {
        return Input::integer($v,-100000,100000);
    }

    public static function run(array $data,string $url,callable $emit):void
    {
        foreach($data as $key=>$r){
            Evidence::valid(is_array($r)&&!array_is_list($r));
            switch($key){
                case 'layout':
                    $width=Input::integer($r['width']??null,1,20000);
                    $height=Input::integer($r['height']??null,1,20000);
                    // Each measurement is independent. An unobserved control has no result.
                    $facts=compact('width','height');
                    $inside=null;
                    if(isset($r['top'],$r['bottom'])){
                        $top=self::coord($r['top']);
                        $bottom=self::coord($r['bottom']);
                        Evidence::valid($bottom>$top);
                        $facts+=compact('top','bottom');
                        if(($r['scroll']??null)===0)$inside=$top>=0&&$bottom<=$height;
                    }
                    $emit('H04',$inside,$facts);
                    $right=isset($r['right'])?self::coord($r['right']):null;
                    $emit('P18',$width<=480&&$right!==null?$right>$width:null,$facts+['right'=>$right]);
                    $stable=($r['width_after']??null)===$width&&($r['height_after']??null)===$height
                        &&isset($r['scroll'],$r['scroll_after'],$r['y'],$r['y_after'])&&is_int($r['scroll'])&&$r['scroll']===$r['scroll_after'];
                    $emit('I09',$stable?self::coord($r['y_after'])-self::coord($r['y']):null,$facts+['unit'=>'css_px']);
                    $known=is_bool($r['actions']??null)&&isset($r['content_width']);
                    $emit('I16',$known?$r['actions']&&Input::integer($r['content_width'],1)<=$width:null,$facts);
                    $labels=$r['labels']??[];
                    Evidence::valid(is_array($labels)&&array_is_list($labels)&&count($labels)<=200);
                    $empty=0;
                    foreach($labels as $label)if(Input::text($label,200,true)==='')++$empty;
                    $emit('I18',$labels?$empty:null,['labels'=>count($labels)]);
                    break;
                case 'traffic':
                    $channel=Input::key(Input::text($r['channel']??null,80,true));
                    $type=match($channel){
                        'paid search','paid social','paid shopping','paid video','display','cross-network','paid other'=>'paid',
                        'referral'=>'referral','organic search'=>'organic','direct'=>'direct',default=>null
                    };
                    $emit('O10',$type,['channel'=>$channel]);
                    $n=0;
                    foreach(Input::rows($r['rows']??null,500,true) as $row){
                        $host=strtolower(Input::text($row['source']??null,180));
                        $sessions=Input::integer($row['sessions']??null);
                        if(($row['medium']??null)==='referral'&&in_array($host,['chatgpt.com','chat.openai.com','perplexity.ai','www.perplexity.ai','claude.ai','copilot.microsoft.com','gemini.google.com'],true))$n+=$sessions;
                    }
                    $emit('G19',$n,['unit'=>'sessions']);
                    break;
                case 'events':self::events($r,$url,$emit);break;
                case 'group':self::group($r,$emit);break;
                case 'sales':self::sales($r,$emit);break;
                default:Evidence::valid(false);
            }
        }
    }

    private static function events(array $r,string $url,callable $emit):void
    {
        $period=Input::period($r);
        $type=Input::text($r['type']??null,64);
        $button=Input::text($r['button']??null,64);
        $seen=$registrations=$deep=$rejected=$shows=$clicks=$starts=$ends=$targets=[];
        $allowed=($r['consent']??null)===true&&($r['closed']??null)===true;
        foreach(Input::rows($r['events']??null,500,true) as $event){
            Evidence::valid($allowed&&($event['url']??null)===$url);
            $stamp=Input::stamp($event['time']??null);
            $day=substr($stamp,0,10);
            Evidence::valid($day>=$period['start']&&$day<=$period['end']);
            $id=Input::text($event['id']??null,80);
            $name=Input::text($event['name']??null,80);
            ksort($event);
            if(isset($seen[$id])){Evidence::valid($seen[$id]===$event);continue;}
            $seen[$id]=$event;
            if($name===$type)$targets[$id]=true;
            if($name==='sign_up')$registrations[$id]=true;
            if($name==='scroll'&&Input::number($event['depth']??null,100)>=75)$deep[Input::text($event['visit']??null,80)]=true;
            if(in_array($name,['impression','click'],true)&&($event['button']??null)===$button){
                $show=Input::text($event['impression']??null,80);
                if($name==='click')$clicks[$show]=true;
                else $shows[$show]=true;
            }
            if(in_array($name,['form_start','form_complete','form_reject'],true)){
                $attempt=Input::text($event['attempt']??null,80);
                if($name==='form_start')$starts[$attempt]=true;
                elseif($name==='form_complete')$ends[$attempt]=true;
                else $rejected[$attempt]=true;
            }
        }
        Evidence::valid(!array_diff_key($clicks,$shows)&&!array_diff_key($ends,$starts));
        $emit('O12',$allowed?count($targets):null,$period+['event_type'=>$type]);
        $emit('O09',$allowed?count($registrations):null,$period);
        $emit('I12',$allowed?count($deep):null,$period);
        $emit('I13',$allowed?self::ratio(count($clicks),count($shows)):null,$period+['button'=>$button,'impressions'=>count($shows)]);
        $emit('I17',$allowed?count($rejected):null,$period);
        $emit('H22',$allowed?count($starts)-count($ends):null,$period+['started'=>count($starts),'completed'=>count($ends)]);
    }

    private static function group(array $r,callable $emit):void
    {
        $p=Input::period($r)+['cohort'=>Input::text($r['cohort']??null,100)];
        $closed=($r['closed']??null)===true;
        $n=[];
        foreach(['visits','views','carts','checkouts','purchases','engaged','leads','pending','qualified'] as $key)$n[$key]=Input::integer($r[$key]??null);
        $drops=[$n['views']-$n['carts'],$n['carts']-$n['checkouts'],$n['checkouts']-$n['purchases']];
        $consistent=$closed&&min($drops)>=0;
        $emit('H19',$consistent?$drops:null,$p+['counts'=>$n]);
        $emit('H29',$consistent?self::ratio($drops[1],$n['carts']):null,$p+['carts'=>$n['carts']]);
        $emit('P19',$consistent?$drops[2]:null,$p+['started'=>$n['checkouts']]);
        $emit('H08',$closed&&($r['device']??null)==='mobile'?self::ratio($n['purchases'],$n['visits']):null,$p+['visits'=>$n['visits']]);
        $criterion=Input::text($r['criterion']??null,120);
        $emit('I11',$closed?self::ratio($n['engaged'],$n['visits']):null,$p+compact('criterion'));
        $decided=$n['leads']-$n['pending'];
        $emit('H30',$closed?self::ratio($n['qualified'],$decided):null,$p+compact('decided'));
    }

    private static function sales(array $r,callable $emit):void
    {
        $p=Input::period($r);
        $currency=Input::text($r['currency']??null,3);
        $model=$r['model']??null;
        Evidence::valid(preg_match('/^[A-Z]{3}$/D',$currency)===1&&in_array($model,['first','last','linear'],true));
        $orders=$allocation=[];$net=$cost=0;$complete=true;
        foreach(Input::rows($r['orders']??null,200,true) as $order){
            $id=Input::text($order['id']??null,80);
            $day=Input::date($order['date']??null);
            Evidence::valid($day>=$p['start']&&$day<=$p['end']&&($order['currency']??null)===$currency);
            ksort($order);
            if(isset($orders[$id])){Evidence::valid($orders[$id]===$order);continue;}
            $orders[$id]=$order;
            $paid=Input::integer($order['paid']??null);
            $amount=$paid-Input::integer($order['refunded']??null,0,$paid);
            $net+=$amount;
            if(!isset($order['costs'])||($order['complete_costs']??null)!==true)$complete=false;
            else{
                Evidence::valid(is_array($order['costs'])&&array_is_list($order['costs'])&&count($order['costs'])<=20);
                foreach($order['costs'] as $value)$cost+=Input::integer($value);
            }
            $touches=Evidence::strings($order['touches']??null);
            $channels=match($model){'first'=>[$touches[0]],'last'=>[end($touches)],default=>$touches};
            foreach($channels as $i=>$name)$allocation[$name]=($allocation[$name]??0)+intdiv($amount,count($channels))+(int)($i<$amount%count($channels));
            Evidence::valid(count($allocation)<=50);
        }
        $count=count($orders);
        $p+=compact('currency','model','count')+['unit'=>'minor'];
        $emit('H24',$count,$p);
        $emit('O08',$net,$p+compact('allocation'));
        $emit('H28',$count?round($net/$count,6):null,$p);
        $emit('H32',$complete&&$count?$net-$cost:null,$p+compact('complete'));
        if(isset($r['quote'])){
            $q=$r['quote'];
            Evidence::valid(($q['currency']??null)===$currency&&is_array($q['parts']??null)&&array_is_list($q['parts'])&&count($q['parts'])<=100&&$q['parts']!==[]);
            $sum=0;
            foreach($q['parts'] as $part)$sum+=Input::integer($part);
            $emit('H07',$sum===Input::integer($q['total']??null),compact('sum','currency'));
        }
    }
}
