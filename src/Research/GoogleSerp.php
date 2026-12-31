<?php
declare(strict_types=1);
namespace AIVisiory\Research;

require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../Security.php';
use AIVisiory\Dashboard\ProjectRepository;

final class GoogleSerp
{
    // Live desktop first ten, with automatic poisoned-result resolution.
    public const LIVE_USD=0.004;

    public static function approvalScope(int $tenant,int $user,int $project,string $host,string $keyword,string $market):string
    {
        self::task($keyword,$market);
        return json_encode([$tenant,$user,$project,$host,$keyword,$market.'/desktop/10',gmdate('Y-m-d'),number_format(self::LIVE_USD,3,'.','')],JSON_THROW_ON_ERROR);
    }

    public static function task(string $keyword,string $market='US/en'): array
    {
        // Plain phrases only. Search operators and optional chargeable features are excluded.
        if (!preg_match('/^[\pL\pN]+(?:[ -][\pL\pN]+)*$/uD',$keyword) || strlen($keyword)>120
            || preg_match('/\b(?:OR|AND|NOT|AROUND)\b/i',$keyword)) {
            throw new \InvalidArgumentException('INVALID_PHRASE');
        }
        [$country,$lang]=match($market){
            'US/en'=>[2840,'en'],
            'UA/uk'=>[2804,'uk'],
            default=>throw new \InvalidArgumentException('INVALID_MARKET')
        };
        return ['keyword'=>$keyword,'location_code'=>$country,'language_code'=>$lang,'device'=>'desktop','depth'=>10];
    }

    public static function parse(array $data,string $keyword,string $host,string $market='US/en'): array
    {
        $task=$data['tasks'][0]??[];
        $r=$task['result'][0]??[];
        $cost=$task['cost']??null;
        if (isset($data['_fixture']) || ($data['status_code']??null)!==20000 || ($data['tasks_error']??null)!==0
            || count($data['tasks']??[])!==1 || ($task['status_code']??null)!==20000
            || ($task['path']??null)!==['v3','serp','google','organic','live','advanced']
            || !preg_match('/^[a-f0-9-]{36}$/D',$task['id']??'')
            || (!is_float($cost) && !is_int($cost)) || !is_finite($cost) || round($cost,6)!=(float)$cost || $cost<=0 || $cost>0.01 || $cost!==($data['cost']??null)
            || count($task['result']??[])!==1 || ($r['type']??null)!=='organic'
            || !is_array($r['items']??null) || count($r['items'])!==($r['items_count']??null)) {
            throw new \UnexpectedValueException('INVALID_RECEIPT');
        }
        foreach (self::task($keyword,$market) as $k=>$v) {
            if (($task['data'][$k]??null)!==$v || (in_array($k,['keyword','location_code','language_code'],true)
                && ($r[$k]??null)!==$v)) throw new \UnexpectedValueException('WRONG_QUERY');
        }
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s P',$r['datetime']??'');
        if (!$time || $time->format('Y-m-d H:i:s P')!==$r['datetime']) throw new \UnexpectedValueException('INVALID_DATE');
        $rows=$questions=$related=$sources=$features=[];
        $position=null;
        $domainCited=false;
        $suggestion=$r['spell']['keyword']??'';
        foreach ($r['items'] as $item) {
            $type=$item['type'];
            $features[$type]=true;
            if ($type==='organic') {
                $rank=$item['rank_group']??null;
                if (!is_int($rank)||$rank<1||$rank>10||isset($rows[$rank])) throw new \UnexpectedValueException('INVALID_RANK');
                $url=$item['url']??'';
                $domain=self::directHost($url)??'';
                $redirect=in_array($domain,['google.com','www.google.com'],true)
                    && in_array(parse_url($url,PHP_URL_PATH),['/goto','/url'],true);
                if($redirect)$domain=self::displayDomain($item);
                if (!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) $domain='';
                if (!$redirect && $suggestion==='' && self::directHost($url)===$host) {
                    $position=min($position??11,$rank);
                }
                $rows[$rank]=[$rank,$domain,$item['title']??'',$redirect];
            } elseif ($type==='people_also_ask') {
                foreach ($item['items']??[] as $entry) $questions[]=$entry['title']??'';
            } elseif ($type==='related_searches') {
                $related=$item['items']??[];
            } elseif ($type==='ai_overview') {
                foreach ($item['references']??[] as $ref) {
                    $sources[]=$ref['source']??'';
                    // A source label alone is not evidence. Keep no reference URLs or tracking parameters.
                    if($suggestion==='' && self::directHost($ref['url']??null)===$host)$domainCited=true;
                }
            }
        }
        ksort($rows);
        foreach ([$questions,$related,$sources,[$suggestion]] as $strings) {
            foreach ($strings as $v) if (!is_string($v)) throw new \UnexpectedValueException('INVALID_LABEL');
        }
        foreach ($rows as $row) if (!is_string($row[2])) throw new \UnexpectedValueException('INVALID_TITLE');
        return ['task'=>$task['id'],'cost'=>$cost,'at'=>gmdate('Y-m-d H:i:s',$time->getTimestamp()),
            'report'=>['market'=>$market,'keyword'=>$keyword,'suggestion'=>$suggestion,'position'=>$position,'organic'=>array_values($rows),
                'questions'=>$questions,'related'=>$related,'sources'=>$sources,'domain_cited'=>$domainCited,'features'=>array_keys($features)]];
    }

    // Offline, caller-supplied evidence. Never follow, persist or display a Google redirect.
    public static function pageInput(array $receipt,array $conversion,string $keyword,string $market,string $page):array
    {
        $host=self::directHost($page);
        if(!$host||str_contains($page,'#'))throw new \InvalidArgumentException('INVALID_PAGE');
        $parsed=self::parse($receipt,$keyword,$host,$market);
        if($parsed['report']['suggestion']!=='')throw new \UnexpectedValueException('CORRECTED_QUERY');
        $items=$receipt['tasks'][0]['result'][0]['items'];
        $redirects=$destinations=[];
        foreach($items as $item){
            if($item['type']!=='organic')continue;
            $url=$item['url']??'';
            if(in_array(self::directHost($url),['google.com','www.google.com'],true)&&parse_url($url,PHP_URL_PATH)==='/goto')
                $redirects[$url]=true;
        }
        if($conversion!==[]){
            $task=$conversion['tasks'][0]??[];
            $requested=$task['data']['goto_urls']??[];
            $results=$task['result']??[];
            if(isset($conversion['_fixture'])||($conversion['status_code']??null)!==20000||
                ($conversion['tasks_error']??null)!==0||count($conversion['tasks']??[])!==1||
                ($task['status_code']??null)!==20000||($task['path']??null)!==['v3','appendix','goto_url_converter']||
                !is_array($requested)||!array_is_list($requested)||!$requested||count($requested)>10||
                !is_array($results)||!array_is_list($results)||count($requested)!==count($results)||
                count($results)!==($task['result_count']??null))throw new \UnexpectedValueException('BAD_CONVERSION');
            foreach($results as $row){
                $key=$row['goto']??null;
                if(!is_string($key)||!isset($redirects[$key])||!in_array($key,$requested,true)||
                    array_key_exists($key,$destinations)||!array_key_exists('url',$row))
                    throw new \UnexpectedValueException('UNBOUND_REDIRECT');
                $destinations[$key]=$row['url'];
            }
        }
        $match=null;
        foreach($items as $item){
            if($item['type']!=='organic')continue;
            $url=$item['url']??'';
            $to=isset($redirects[$url])?($destinations[$url]??null):$url;
            if(self::directHost($to)!==$host)continue;
            // Only an appended Google tracking parameter may differ. Preserve business parameters verbatim.
            $suffix=str_contains($page,'?')?'&':'?';
            if($to!==$page&&!(str_starts_with($to,$page.$suffix)&&
                preg_match('/^srsltid=[a-zA-Z0-9_-]{1,256}$/D',substr($to,strlen($page)+1))&&
                !preg_match('/[?&]srsltid=/i',$page)))continue;
            $position=$item['rank_group'];
            if($match===null||$position<$match['position'])$match=['url'=>$page,'position'=>$position,'title'=>$item['title']??''];
        }
        if(!$match)throw new \UnexpectedValueException('PAGE_POSITION_UNCONFIRMED');
        return ['observed_at'=>str_replace(' ','T',$parsed['at']).'Z','keyword'=>$keyword,
            'location'=>$market.' desktop','rows'=>[$match]];
    }

    // Read provider labels, never fetch a redirect or infer the rank of a specific URL.
    private static function displayDomain(array $item):string
    {
        $hosts=[];
        foreach(['domain','breadcrumb'] as $key){
            $label=$item[$key]??'';
            if(!is_string($label))continue;
            $first=preg_split('/[\s›»]+/u',trim($label))[0]??'';
            $host=self::directHost(str_contains($first,'://')?$first:'https://'.$first);
            if(!$host||!str_contains($host,'.')||filter_var($host,FILTER_VALIDATE_IP)
                ||!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))continue;
            $host=preg_replace('/^www\./','',$host);
            if($host==='google.com'||str_ends_with($host,'.google.com'))continue;
            $hosts[$host]=true;
        }
        return count($hosts)===1?array_key_first($hosts):'';
    }

    private static function directHost(mixed $url):?string
    {
        if(!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||str_contains($url,'\\'))return null;
        $parts=parse_url($url);
        if(!isset($parts['host'],$parts['scheme'])||isset($parts['user'])||isset($parts['pass'])
            ||!in_array(strtolower($parts['scheme']),['http','https'],true))return null;
        return strtolower($parts['host']);
    }

    /** One reservation per day, project and phrase. Never retry an uncertain payment. */
    public static function collect(\PDO $db,int $tenant,int $user,int $project,string $host,string $keyword,callable $send,?callable $preflight=null,string $market='US/en'): array
    {
        if (PHP_SAPI!=='cli' || $db->inTransaction() || !$db->getAttribute(\PDO::ATTR_AUTOCOMMIT)
            || (ProjectRepository::activeProject($db,$tenant,$user,$project)['hostname']??null)!==$host) {
            throw new \RuntimeException('INVALID_SCOPE');
        }
        $input=self::task($keyword,$market);
        $key=hash('sha256',json_encode([$tenant,$project,$host,$input,gmdate('Y-m-d')],JSON_THROW_ON_ERROR));
        // Never hold database locks over a network request. Check permission again on arrival.
        $guard=static function(callable $write)use($db,$tenant,$user,$project,$host):void {
            $db->beginTransaction();
            try {
                \AIVisiory\Security\Security::lockProjectAccess($db,$tenant,$user,$project,true);
                if ((ProjectRepository::activeProject($db,$tenant,$user,$project)['hostname']??null)!==$host) {
                    throw new \RuntimeException('INVALID_SCOPE');
                }
                $write();
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        };
        $cached=null;
        $lookup=static function()use($db,$key,$tenant,$user,$project,$host,&$cached) {
            // Project access is locked. A pending receipt must never trigger a second provider call.
            $q=$db->prepare('SELECT user_id,task_id,measured_at,cost_usd,report FROM google_serp_snapshots
                WHERE request_hash=UNHEX(?) AND tenant_id=? AND project_id=? AND BINARY hostname=? FOR UPDATE');
            $q->execute([$key,$tenant,$project,$host]);
            if ($row=$q->fetch(\PDO::FETCH_ASSOC)) {
                if ((int)$row['user_id']!==$user || !$row['report'] || !$row['task_id'] || !$row['measured_at']
                    || (float)$row['cost_usd']<=0) throw new \RuntimeException('RECONCILE');
                $cached=['task'=>$row['task_id'],'at'=>$row['measured_at'],'cost'=>0.0,'cached'=>true,
                    'original_cost_usd'=>(float)$row['cost_usd'],'report'=>json_decode($row['report'],true,16,JSON_THROW_ON_ERROR)];
                return;
            }
        };
        // Recheck after the price request. Another worker may have finished in the meantime.
        $expected=null;
        if ($preflight!==null) {
            $guard($lookup);
            if ($cached!==null) return $cached;
            $expected=$preflight();
            if ($expected!==self::LIVE_USD) throw new \RuntimeException('PRICE_REVIEW_REQUIRED');
        }
        $guard(static function()use($db,$key,$tenant,$user,$project,$host,$lookup,&$cached){
            $lookup();
            if ($cached!==null) return;
            $db->prepare('INSERT INTO google_serp_snapshots (request_hash,tenant_id,user_id,project_id,hostname)
                VALUES (UNHEX(?),?,?,?,?)')->execute([$key,$tenant,$user,$project,$host]);
        });
        if ($cached!==null) return $cached;
        $parsed=self::parse($send($input),$keyword,$host,$market);
        $mismatch=$expected!==null && $parsed['cost']!==$expected;
        $guard(static function()use($db,$parsed,$key,$mismatch) {
            $save=$db->prepare('UPDATE google_serp_snapshots SET task_id=?,measured_at=?,cost_usd=?,report=?
                WHERE request_hash=UNHEX(?) AND report IS NULL');
            $save->execute([$parsed['task'],$parsed['at'],$parsed['cost'],$mismatch?null:json_encode($parsed['report'],JSON_THROW_ON_ERROR),$key]);
            if ($save->rowCount()!==1) throw new \RuntimeException('RECONCILE');
        });
        // Keep the receipt for reconciliation. Never display or retry an unapproved cost.
        if ($mismatch) throw new \RuntimeException('PRICE_REVIEW_REQUIRED');
        return $parsed;
    }

    public static function history(\PDO $db,int $tenant,int $user,int $project,string $host): array
    {
        $q=$db->prepare('SELECT s.measured_at,s.report FROM google_serp_snapshots s
            JOIN projects p ON p.tenant_id=s.tenant_id AND p.id=s.project_id AND p.archived_at IS NULL
            JOIN tenant_memberships tm ON tm.tenant_id=s.tenant_id AND tm.user_id=s.user_id AND tm.revoked_at IS NULL
            JOIN project_memberships pm ON pm.tenant_id=s.tenant_id AND pm.user_id=s.user_id
                AND pm.project_id=s.project_id AND pm.revoked_at IS NULL
            WHERE s.tenant_id=? AND s.user_id=? AND s.project_id=? AND BINARY s.hostname=?
                AND BINARY p.hostname=s.hostname AND s.report IS NOT NULL
            ORDER BY s.measured_at DESC,s.task_id DESC LIMIT 20');
        $q->execute([$tenant,$user,$project,$host]);
        return array_map(static fn($row)=>['at'=>$row['measured_at']]+json_decode($row['report'],true,16,JSON_THROW_ON_ERROR),$q->fetchAll(\PDO::FETCH_ASSOC));
    }
}
