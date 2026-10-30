<?php
declare(strict_types=1);
namespace AIVisiory\Impact;

/** Pure, side-effect-free aggregation; no network/API calls. */
final class ImpactCalculator {
    public static function summarize(array $rows, string $source, string $metric): array {
        $allowed = ['gsc'=>['clicks','impressions','ctr','average_position'], 'ga4'=>['organic_sessions','key_events','revenue']];
        if (!in_array($metric, $allowed[$source] ?? [], true)) throw new \InvalidArgumentException('Unsupported metric/source');
        if (!$rows) return ['status'=>'NO_DATA','value'=>null,'coverage'=>0];
        $sum = ['clicks'=>0.0,'impressions'=>0.0,'position_weighted_sum'=>0.0,'organic_sessions'=>0.0,'key_events'=>0.0,'revenue'=>0.0];
        $count=0;
        foreach ($rows as $r) {
            if (($r['source']??null)!==$source) throw new \InvalidArgumentException('Mixed sources');
            foreach (['clicks','impressions','position_weighted_sum','organic_sessions','key_events','revenue'] as $k) {
                $v=$r[$k]??0;
                if (!is_numeric($v) || $v<0 || !is_finite((float)$v)) throw new \InvalidArgumentException('Invalid '.$k);
                $sum[$k]+=(float)$v;
            }
            $count++;
        }
        $value = match($metric) {
            'ctr' => $sum['impressions']>0 ? $sum['clicks']/$sum['impressions'] : null,
            'average_position' => $sum['impressions']>0 ? $sum['position_weighted_sum']/$sum['impressions'] : null,
            default => $sum[$metric]
        };
        return ['status'=>$value===null?'INSUFFICIENT_DATA':'OK','value'=>$value,'coverage'=>$count];
    }
    public static function compare(array $before, array $after, string $metric, array $context): array {
        foreach (['project_id','url_id','source','device','country','search_type','metric_definition','method_version'] as $key) {
            if (($context['before'][$key]??null)!==($context['after'][$key]??null)) return ['status'=>'NOT_COMPARABLE','reason'=>'Mismatch: '.$key];
        }
        if (($context['before']['days']??null)!==($context['after']['days']??null)) return ['status'=>'NOT_COMPARABLE','reason'=>'Window length differs'];
        if (($context['before']['complete']??false)!==true || ($context['after']['complete']??false)!==true) return ['status'=>'NOT_COMPARABLE','reason'=>'Incomplete period'];
        if ($metric==='seo_score' && ($context['before']['score_version']??null)!==($context['after']['score_version']??null)) return ['status'=>'NOT_COMPARABLE','reason'=>'Score version differs'];
        if (($before['status']??null)!=='OK'||($after['status']??null)!=='OK') return ['status'=>'INSUFFICIENT_DATA','before'=>$before['value']??null,'after'=>$after['value']??null];
        $a=(float)$before['value'];$b=(float)$after['value'];$delta=$b-$a;
        return ['status'=>'OBSERVED_CHANGE','before'=>$a,'after'=>$b,'delta'=>$delta,
            'relative_pct'=>$a!=0.0?($delta/$a)*100:null,
            'percentage_points'=>in_array($metric,['ctr','conversion_rate'],true)?$delta*100:null,
            'direction'=>$delta==0.0?'UNCHANGED':(($metric==='average_position' ? $delta<0 : $delta>0)?'IMPROVED':'WORSENED'),
            'causality'=>'CAUSAL_EFFECT_NOT_ESTABLISHED'];
    }
    public static function verifiedIssues(array $before, array $after): int {
        $previous=[]; foreach($before as $i){if(($i['state']??'')==='OPEN')$previous[$i['fingerprint']]=true;}
        foreach($after as $i){if(($i['state']??'')==='OPEN'||($i['state']??'')==='UNKNOWN')unset($previous[$i['fingerprint']]);}
        // Missing issues are not automatically verified: require explicit VERIFIED_FIXED.
        $verified=[];foreach($after as $i){if(($i['state']??'')==='VERIFIED_FIXED')$verified[$i['fingerprint']]=true;}
        return count(array_intersect_key($previous,$verified));
    }
}
