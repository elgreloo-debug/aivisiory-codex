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
    private function pages():\Generator
    {
        $q=$this->db->prepare('SELECT u.id AS uid,u.url,c.id,c.checked_at,c.report_json,
             b.id AS prior,b.checked_at AS prior_time,b.report_json AS prior_json
          FROM project_urls u
          LEFT JOIN seo_page_checks c ON c.id=(SELECT x.id FROM seo_page_checks x
             WHERE x.tenant_id=u.tenant_id AND x.project_id=u.project_id AND x.url_id=u.id ORDER BY x.id DESC LIMIT 1)
          LEFT JOIN seo_page_checks b ON b.id=(SELECT y.id FROM seo_page_checks y
             WHERE y.tenant_id=u.tenant_id AND y.project_id=u.project_id AND y.url_id=u.id AND y.id<c.id ORDER BY y.id DESC LIMIT 1)
          WHERE u.tenant_id=? AND u.project_id=? AND u.id>? ORDER BY u.id LIMIT 10');
        $progress=$this->db->prepare('SELECT url_id,finding_id,status,fingerprint,updated_at,due_on FROM seo_action_progress
          WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id>? AND url_id<=?');
        $cursor=0;
        do {
            $q->execute([$this->tenant,$this->project,$cursor]);
            $batch=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (!$batch) break;
            $last=(int)end($batch)['uid'];
            $progress->execute([$this->tenant,$this->project,$this->user,$cursor,$last]);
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
            return array_column($diff['changes'],'outcome','finding_id');
        } catch (\InvalidArgumentException|\JsonException) {
            return [];
        }
    }

    public function read(string $filter,string $search,string $sort,int $page):array
    {
        $host=$this->access();
        $today=gmdate('Y-m-d');
        $counts=array_fill_keys(['pages','missing','invalid','open','late','IN_PROGRESS','DONE','DISMISSED','fixed'],0);
        // Keep only the requested prefix, not every recommendation in the project.
        $keep=new \SplPriorityQueue();
        $total=0;
        $limit=max(1,$page)*self::SIZE;
        $add=static function(array $item) use ($keep,$limit,&$total):void {
            $total++;
            $keep->insert($item,$item['rank']);
            if ($keep->count()>$limit) $keep->extract();
        };
        foreach ($this->pages() as [$row,$saved]) {
            $counts['pages']++;
            if (!$row['id']) { $counts['missing']++; continue; }
            try {
                $report=self::snapshot($row['report_json'],$row['url']);
                $plan=ActionProgress::apply(StoredActionPlan::prepare($report),$saved);
            } catch (\InvalidArgumentException|\JsonException) {
                $counts['invalid']++;
                continue;
            }
            $outcomes=self::results($row,$report);
            $base=['url'=>$row['url'],'uid'=>(int)$row['uid'],'check'=>(int)$row['id'],'time'=>$row['checked_at']];
            $matches=$search===''||mb_stripos($row['url'],$search)!==false;
            foreach ($outcomes as $id=>$outcome) {
                if ($outcome!=='VERIFIED_FIXED') continue;
                $counts['fixed']++;
                if ($matches && $filter==='fixed') $add($base+['id'=>$id,'rank'=>[-$base['check'],$id]]);
            }
            foreach ($plan['action_plan'] as $step) {
                $id=$step['finding_id'];
                $state=$saved[$id]??null;
                $due=($state['fingerprint']??null)===$step['fingerprint']?$state['due_on']:null;
                $status=$step['status'];
                $open=in_array($status,['NOT_STARTED','IN_PROGRESS'],true);
                $late=$open && $due && $due<$today;
                if ($open) $counts['open']++;
                if ($late) $counts['late']++;
                if ($status!=='NOT_STARTED') $counts[$status]++;
                if (!$matches || !match ($filter) {
                    'open'=>$open,'late'=>$late,'all'=>true,default=>$filter===$status
                }) continue;
                $priority=self::PRIORITY[$step['priority']]??4;
                $deadline=$due??'9999-99-99';
                $rank=$sort==='date'?[$deadline,$priority]:[$priority,$deadline];
                $add($base+['id'=>$id,'action'=>$step['action'],'priority'=>$step['priority'],
                    'status'=>$status,'due'=>$due,'late'=>$late,'outcome'=>$outcomes[$id]??'',
                    'revision'=>ActionProgressRepository::revision($state),
                    'rank'=>[!$open,...$rank,$status!=='IN_PROGRESS',$base['uid'],$id]]);
            }
        }
        $this->access();

        $pages=max(1,(int)ceil($total/self::SIZE));
        $page=min($pages,max(1,$page));
        $items=[];
        while ($keep->count()>($page-1)*self::SIZE) $items[]=$keep->extract();
        $items=array_reverse($items);
        return compact('host','items','counts','total','page','pages','today');
    }
}
