<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

require_once __DIR__.'/../Seo/PageCheckLimiter.php';
use AIVisiory\Seo\PageCheckLimiter;

/** Advisory only. The atomic reservation still decides whether a check can start. */
final class CheckAvailability
{
    public static function read(\PDO $db,int $tenant,int $user,int $url,int $now):array
    {
        $dimensions=PageCheckLimiter::dimensions($tenant,$user,$url,$now);
        $bindings=[];
        foreach($dimensions as $d){
            $bindings[]=$d['key'];
            $bindings[]=$d['start'];
        }
        $q=$db->prepare('SELECT scope_key,request_count FROM seo_check_limits
            WHERE (scope_key,window_start) IN ((?,?),(?,?),(?,?))');
        $q->execute($bindings);
        $counts=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
        // Tenant and user share the longer window. Do not expose other users’ counts.
        foreach($dimensions as $index=>$d){
            if(($counts[$d['key']]??0)<$d['max'])continue;
            $page=$index===2;
            return ['scope'=>$page?'page':'account','retry_after'=>$d['start']+($page?60:900)-$now];
        }
        return ['scope'=>null,'retry_after'=>0];
    }
}
