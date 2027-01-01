<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Dashboard\ProjectRepository;

require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/StoredActionPlan.php';
require_once __DIR__.'/ActionProgress.php';
require_once __DIR__.'/ActionProgressRepository.php';
require_once __DIR__.'/FixVerification.php';

final class ProjectPlan
{
    private const PRIORITY=['critical'=>0,'high'=>1,'medium'=>2,'low'=>3];
    public const SIZE=25;

    public function __construct(private \PDO $db,private int $tenant,private int $project,private int $user) {}

    private function access():string
    {
        $row=ProjectRepository::activeProject($this->db,$this->tenant,$this->user,$this->project);
        if (!$row) throw new \RuntimeException('FORBIDDEN');
        return $row['hostname'];
    }

    /** Keyset batches bound the amount of raw report JSON in memory. */
    private function pages(bool $latestOnly,string $term):\Generator
    {
        // Partial list requests do not need project-wide totals. Avoid opening unrelated reports.
        $where=$term===''?'':' AND LOCATE(?, CONVERT(u.url USING utf8mb4) COLLATE utf8mb4_unicode_ci)>0 ';
        $q=$this->db->prepare('SELECT u.id AS uid,u.url,c.id,c.checked_at,c.report_json,
             b.id AS prior,b.checked_at AS prior_time,b.report_json AS prior_json
          FROM project_urls u
          LEFT JOIN seo_page_checks c ON c.id=(SELECT x.id FROM seo_page_checks x
             WHERE x.tenant_id=u.tenant_id AND x.project_id=u.project_id AND x.url_id=u.id ORDER BY x.id DESC LIMIT 1)
          LEFT JOIN seo_page_checks b ON b.id=(SELECT y.id FROM seo_page_checks y
             WHERE y.tenant_id=u.tenant_id AND y.project_id=u.project_id AND y.url_id=u.id AND y.id<c.id ORDER BY y.id DESC LIMIT 1)
          WHERE u.tenant_id=? AND u.project_id=? AND u.id>? '.$where.($latestOnly?'AND u.id=(SELECT z.url_id FROM seo_page_checks z WHERE z.tenant_id=? AND z.project_id=? ORDER BY z.id DESC LIMIT 1) ':'').'ORDER BY u.id LIMIT 10');
        $progress=$this->db->prepare('SELECT url_id,finding_id,status,fingerprint,updated_at,due_on FROM seo_action_progress
          WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id IN (?,?,?,?,?,?,?,?,?,?)');
        $cursor=0;
        do {
            $q->execute(array_merge([$this->tenant,$this->project,$cursor],$term===''?[]:[$term],$latestOnly?[$this->tenant,$this->project]:[]));
            $batch=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (!$batch) break;
            $last=(int)end($batch)['uid'];
            $progress->execute([$this->tenant,$this->project,$this->user,...array_pad(array_column($batch,'uid'),10,null)]);
            $saved=[];
            while ($r=$progress->fetch(\PDO::FETCH_ASSOC)) $saved[$r['url_id']][$r['finding_id']]=$r;
            foreach ($batch as $row) yield [$row,$saved[$row['uid']]??[]];
            $cursor=$last;
            $more=count($batch)===10;
            unset($batch);
        } while ($more);
    }

    private static function snapshot(string $json,string $url):array
    {
        $report=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($report)||($report['url']??null)!==$url) throw new \InvalidArgumentException();
        PageReportIntegrity::validate($report);
        return $report;
    }

    private static function results(array $row,array $current):array
    {
        if (!$row['prior']) return [];
        try {
            $before=self::snapshot($row['prior_json'],$row['url']);
            $diff=FixVerification::verify(
                ['id'=>(int)$row['prior'],'checked_at'=>$row['prior_time'],'report'=>$before],
                ['id'=>(int)$row['id'],'checked_at'=>$row['checked_at'],'report'=>$current]
            );
            return array_column($diff['changes'],null,'finding_id');
        } catch (\InvalidArgumentException|\JsonException) {
            return [];
        }
    }

    public function read(string $filter,string $search,string $sort,int $page,int $blocks=1,bool $latestOnly=false):array
    {
        return $this->query($filter,$search,$sort,$page,$blocks,$latestOnly,false);
    }

    /** Just one page. Never expose the partial counts as project totals. */
    public function listPage(string $filter,string $search,string $sort,int $page):array
    {
        $data=$this->query($filter,$search,$sort,$page,1,false,true);
        unset($data['counts']);
        return $data;
    }

    private function query(string $filter,string $search,string $sort,int $page,int $blocks,bool $latestOnly,bool $matchingOnly):array
    {
        $host=$this->access();
        $today=gmdate('Y-m-d');
        $counts=array_fill_keys(['pages','missing','invalid','open','late','IN_PROGRESS','DONE','DISMISSED','fixed','retry','pending'],0);
        // PHP verifies evidence and fingerprints. MySQL orders compact candidate keys.
        $candidates=[];
        $keys=[];
        $add=static function(array $item) use (&$candidates,&$keys):void {
            $keys[]=$item['rank'];
            unset($item['rank']);
            $candidates[]=$item;
        };
        foreach ($this->pages($latestOnly,$matchingOnly?$search:'') as [$row,$saved]) {
            $counts['pages']++;
            if (!$row['id']) { $counts['missing']++; continue; }
            try {
                $report=self::snapshot($row['report_json'],$row['url']);
                $plan=ActionProgress::apply(StoredActionPlan::prepare($report),$saved);
            } catch (\InvalidArgumentException|\JsonException) {
                $counts['invalid']++;
                continue;
            }
            if ($latestOnly) {
                $counts['url']=$row['url'];
                $counts['issues']=$report['issues'];
                $counts['live']=$report['source']==='LIVE_HTML';
            }
            $outcomes=self::results($row,$report);
            $issues=[];
            foreach($report['checks'] as $check){
                if($check['status']==='ISSUE')$issues[$check['id']]=true;
            }
            $score=$report['source']==='LIVE_HTML'&&($report['issues']+$report['passed'])>0
                ?100*$report['passed']/($report['issues']+$report['passed']):null;
            $base=['check_score'=>$score,'passed'=>$report['passed'],'issues'=>$report['issues'],'url'=>$row['url'],'uid'=>(int)$row['uid'],'check'=>(int)$row['id'],'time'=>$row['checked_at']];
            $matches=$search===''||mb_stripos($row['url'],$search)!==false;
            foreach ($outcomes as $id=>$change) {
                if ($change['outcome']!=='VERIFIED_FIXED') continue;
                $counts['fixed']++;
                if ($matches && $filter==='fixed') $add($base+['id'=>$id,'before_time'=>$row['prior_time'],'before'=>$change['before_evidence'],
                    'after'=>$change['after_evidence'],'rank'=>[0,0,'',0,-$base['check'],$id]]);
            }
            foreach ($plan['action_plan'] as $step) {
                $id=$step['finding_id'];
                $state=$saved[$id]??null;
                $due=($state['fingerprint']??null)===$step['fingerprint']?$state['due_on']:null;
                $status=$step['status'];
                // A manual completion remains visible in its own history. Equal-second
                // timestamps are ambiguous, so only a strictly newer HTML check can reopen it.
                $retry=$status==='DONE' && isset($step['status_updated_at'],$issues[$id])
                    && $report['source']==='LIVE_HTML' && $row['checked_at']>$step['status_updated_at'];
                $pending=$status==='DONE' && !$retry;
                if($pending)$counts['pending']++;
                if($retry)$counts['retry']++;
                $open=$retry||in_array($status,['NOT_STARTED','IN_PROGRESS'],true);
                $late=$open && $due && $due<$today;
                if ($open) $counts['open']++;
                if ($late) $counts['late']++;
                if ($status!=='NOT_STARTED') $counts[$status]++;
                if ($latestOnly || !$matches || !match ($filter) {
                    'pending'=>$pending,'open'=>$open,'retry'=>$retry,'late'=>$late,'all'=>true,default=>$filter===$status
                }) continue;
                $priority=self::PRIORITY[$step['priority']]??4;
                $deadline=$due??'9999-99-99';

                $add($base+['id'=>$id,'action'=>$step['action'],'priority'=>$step['priority'],
                    'verification'=>$step['verification'],'evidence'=>$step['evidence'],
                    'comparable'=>isset($issues[$id])&&$report['source']==='LIVE_HTML',
                    'retry'=>$retry,'status'=>$status,'due'=>$due,'late'=>$late,'outcome'=>$outcomes[$id]['outcome']??'',
                    'revision'=>ActionProgressRepository::revision($state),
                    'rank'=>[(int)!$open,$priority,$deadline,(int)($status!=='IN_PROGRESS'),$base['uid'],$id]]);
            }
        }
        $this->access();

        $total=count($keys);
        $pages=max(1,(int)ceil($total/self::SIZE));
        $page=min($pages,max(1,$page));
        $limit=self::SIZE*max(1,min(5,$blocks));
        $offset=($page-1)*self::SIZE;
        $order=$sort==='date'?'deadline,severity':'severity,deadline';
        if(!$total)return compact('host','counts','total','page','pages','today')+['items'=>[]];
        $q=$this->db->prepare("SELECT seq FROM JSON_TABLE(?, '$[*]' COLUMNS(
            seq FOR ORDINALITY, closed_flag INT PATH '$[0]',severity INT PATH '$[1]',
            deadline CHAR(10) PATH '$[2]', pending_flag INT PATH '$[3]',
            uid BIGINT PATH '$[4]',finding VARCHAR(191) PATH '$[5]')) AS tasks
            ORDER BY closed_flag,$order,pending_flag,uid,finding,seq LIMIT $limit OFFSET $offset");
        $q->execute([json_encode($keys,JSON_THROW_ON_ERROR)]);
        $items=[];
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $seq) $items[]=$candidates[$seq-1];
        return compact('host','items','counts','total','page','pages','today');
    }
}
