<?php
declare(strict_types=1);

/** Immutable Git snapshot. Never use working tree files as evidence for another SHA. */
final class AcceptanceBatch {
    private array $blobs = [];
    private array $hashes = [];
    private array $rows = [];
    private array $dependencies = [];
    private array $groups = [];
    private array $blocked = [];
    private array $changes = [];
    private array $counts = ['factor'=>0,'service'=>0,'gates'=>0];
    public readonly string $sha;
    private const ROOT = 'verification/full-acceptance/';

    public static function command(array $cmd): string {
        $p = proc_open($cmd, [['file','/dev/null','r'],['pipe','w'],STDERR], $pipes);
        if (!$p) throw new RuntimeException('Cannot start command');
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($p)!==0 || $out===false) throw new RuntimeException('Cannot read '. $cmd[0]);
        return $out;
    }

    private static function path(string $name): void {
        if (!preg_match('~^[a-zA-Z0-9_./-]+$~D',$name) || str_starts_with($name,'/') ||
            str_contains($name,'..') || str_contains($name,'//')) throw new RuntimeException("Invalid path $name");
    }

    private function read(string $path): string {
        self::path($path);
        if (!isset($this->blobs[$path])) throw new RuntimeException("Not a regular file at target SHA: $path");
        return self::command(['git','cat-file','blob',$this->blobs[$path]]);
    }

    private function digest(string $path): string {
        return $this->hashes[$path] ??= hash('sha256',$this->read($path));
    }

    public function __construct(string $target) {
        if (!preg_match('/^(HEAD|[a-f0-9]{7,40})$/D',$target)) throw new InvalidArgumentException('Expected commit SHA or HEAD');
        $this->sha=trim(self::command(['git','rev-parse','--verify',$target.'^{commit}']));
        $files=explode("\0",self::command(['git','ls-tree','-rz',$this->sha]));
        foreach ($files as $entry) {
            if (preg_match('/^100(?:644|755) blob ([a-f0-9]+)\t(.+)$/sD',$entry,$m)) $this->blobs[$m[2]]=$m[1];
            elseif (str_contains($entry,"\t".self::ROOT)) throw new RuntimeException('Non-regular acceptance record');
        }
        $seen=0;
        foreach ($this->blobs as $file=>$oid) {
            if (!str_starts_with($file,self::ROOT)) continue;
            $row=json_decode($this->read($file),true,512,JSON_THROW_ON_ERROR);
            $key=$row['object']??'';
            if (!preg_match('~^(service|factor)/[A-Za-z0-9_]+$~D',$key,$match) || $file!==self::ROOT.$key.'.json'
                || empty($row['sources']) || empty($row['evidence']) || empty($row['gates'])
                || ($row['ci']['status']??null)!=='PASS' || ($row['ci']['sha']??null)!==($row['sha']??'')
                || !isset($row['evidence'][$row['ci']['evidence']??''])) throw new RuntimeException("Invalid record $file");
            $seen++;
            $changed=[];
            foreach (['sources','evidence'] as $kind) foreach ($row[$kind] as $path=>$expected) {
                self::path($path);
                if (!preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new RuntimeException("Invalid digest $path");
                if (!isset($this->blobs[$path]) || ($kind==='evidence' && $this->digest($path)!==$expected)) {
                    $this->blocked[$path][]=$key;
                } elseif ($kind==='sources' && $this->digest($path)!==$expected) {
                    $changed[$path]=$this->digest($path);
                    $this->changes[$path]=($this->changes[$path]??0)+1;
                }
            }
            if (!$changed) continue;
            $this->rows[$key]=$row;
            $this->counts[$match[1]]++;
            foreach ($row['gates'] as $gate=>$proof) {
                $path=$proof['evidence']??'';
                if (($proof['status']??null)!=='PASS' || !isset($row['evidence'][$path])) throw new RuntimeException("Invalid gate $key $gate");
                $group=$proof["recheck_group"]??$path;
                if (!isset($row["evidence"][$group])) throw new RuntimeException("Unknown prior evidence $group");
                $this->groups[$group][$key][]=$gate;
                $this->counts['gates']++;
            }
            $this->dependencies[$key]=$changed;
        }
        if (!$seen) throw new RuntimeException('Missing acceptance inventory');
        ksort($this->groups);
        ksort($this->changes);
    }

    public function plan(): array {
        $jobs=[];
        $bySource=[];
        foreach ($this->dependencies as $key=>$paths) {
            foreach ($paths as $file=>$digest) $bySource[$file][]=$key;
        }
        ksort($bySource);
        foreach ($this->groups as $path=>$coverage) {
            $jobs[$path]=['coverage'=>$coverage,'status'=>'PENDING','runs'=>[],'results'=>['positive'=>'','negative'=>'','integration'=>''],'sources'=>[]];
        }
        return ['target'=>$this->sha,'affected'=>$this->counts,'changed_sources'=>$this->changes,
            'objects_by_source'=>$bySource,'blocked'=>$this->blocked,'reviewer'=>'','jobs'=>$jobs];
    }

    /** Suggest one review per workflow. Prior runs describe scope, never success on another SHA. */
    public function workflowPlan(?callable $lookup=null): array {
        $profiles=[]; $unknown=[]; $receipts=[];
        foreach ($this->rows as $key=>$row) {
            $receipt=$row['ci']['evidence'];
            if (isset($this->blocked[$receipt]) ||
                $receipt!=='verification/rechecks/'.$row['sha'].'.json') {
                $unknown[$key]='NO_VERIFIED_RECEIPT';
                continue;
            }
            $review=$receipts[$receipt]??=json_decode($this->read($receipt),true,512,JSON_THROW_ON_ERROR);
            foreach ($row['gates'] as $gate=>$proof) {
                $group=$proof['recheck_group']??'';
                $job=$review['jobs'][$group]??[];
                if (($review['target']??null)!==$row['sha'] || ($job['status']??null)!=='PASS' ||
                    !in_array($gate,$job['coverage'][$key]??[],true) || empty($job['runs']) || !is_array($job['runs'])) {
                    $unknown[$key]='REVIEW_GROUP_REQUIRED';
                    continue;
                }
                foreach ($job['runs'] as $path=>$id) {
                    if (!is_int($id) || $id<1 || !isset($this->blobs[$path]) ||
                        !preg_match('~^\.github/workflows/[\w.-]+\.ya?ml$~D',$path)) {
                        $unknown[$key]='REVIEW_WORKFLOW_REQUIRED';
                        continue;
                    }
                    $profiles[$path][$group]=true;
                }
            }
        }
        ksort($profiles);
        $runs=[]; $checked=false;
        if ($lookup && $profiles && !$this->blocked) {
            $result=$lookup($this->sha);
            $rows=$result['workflow_runs']??null;
            if (!is_array($rows) || !array_is_list($rows) || ($result['total_count']??null)!==count($rows))
                throw new RuntimeException('Incomplete run inventory');
            foreach ($rows as $run) {
                if (($run['head_sha']??null)!==$this->sha ||
                    ($run['repository']['full_name']??null)!=='elgreloo-debug/aivisiory-codex'
                    || !is_int($run['id']??null) || $run['id']<1 || !is_string($run['path']??null))
                    throw new RuntimeException('Unrelated run in inventory');
                if (!isset($profiles[$run['path']])) continue;
                $runs[$run['path']][$run['id']]=$run;
            }
            $checked=true;
        }
        $workflows=[];
        foreach ($profiles as $path=>$groups) {
            $found=$runs[$path]??[];
            $run=reset($found);
            $status=match(true) {
                !$checked=>'NOT_CHECKED',
                !$found=>'NO_RUN',
                count($found)>1=>'REVIEW_MULTIPLE',
                ($run['status']??null)!=='completed'=>'WAIT',
                ($run['conclusion']??null)==='success'=>'REVIEW_RESULT',
                default=>'INVESTIGATE'
            };
            $workflows[$path]=['status'=>$status,'run_ids'=>array_keys($found),'groups'=>array_keys($groups)];
        }
        return ['scope'=>'PLANNING_ONLY','target'=>$this->sha,'affected'=>$this->counts,
            'blocked'=>$this->blocked,'unmapped'=>$unknown,'groups'=>count($this->groups),
            'references'=>array_sum(array_map('count',$profiles)),'unique_workflows'=>count($profiles),
            'inventory_checked'=>$checked,'workflows'=>$workflows];
    }

    // A new file or a full-file replacement. Git checks all old lines before applying the patch.
    private static function diff(string $path,?string $old,string $new): string {
        self::path($path);
        $lines=static function(string $text,string $prefix): string {
            if ($text==='') return '';
            $end=str_ends_with($text,"\n");
            return $prefix.str_replace("\n","\n".$prefix,$end?substr($text,0,-1):$text)
                ."\n".($end?'':"\\ No newline at end of file\n");
        };
        $a=$old===null?"0,0":"1,".(substr_count($old,"\n")+(int)!str_ends_with($old,"\n"));
        $b=substr_count($new,"\n");
        return "diff --git a/$path b/$path\n".($old===null?"new file mode 100644\n--- /dev/null\n":"--- a/$path\n")
            ."+++ b/$path\n@@ -$a +1,$b @@\n".$lines($old??'','-').$lines($new,'+');
    }

    public function patch(array $review, callable $lookup): string {
        $plan=$this->plan();
        if ($this->blocked || !$this->rows || ($review['target']??null)!==$this->sha ||
            !is_string($review['reviewer']??null) || trim($review['reviewer'])==='' ||
            array_keys($review['jobs']??[])!==array_keys($plan['jobs'])) throw new RuntimeException('Incomplete or stale review');
        $proofs=[]; $sources=[];
        foreach (['affected','changed_sources','objects_by_source','blocked'] as $field) {
            if (($review[$field]??null)!==$plan[$field]) throw new RuntimeException("Stale $field");
        }
        foreach ($plan['jobs'] as $path=>$job) {
            $result=$review['jobs'][$path];
            if (($result['coverage']??null)!==$job['coverage'] || ($result['status']??null)!=='PASS'
                || empty($result['runs']) || !is_array($result['runs']) || !is_array($result['sources']??null))
                throw new RuntimeException("Unverified job $path");
            foreach ($job['results'] as $case=>$_) {
                $note=$result['results'][$case]??null;
                if (!is_string($note) || trim($note)==='') throw new RuntimeException("Missing $case result for $path");
            }
            foreach ($result['runs'] as $workflow=>$id) {
                if (!is_int($id) || $id<1 || !preg_match('~^\.github/workflows/[\w.-]+\.ya?ml$~D',$workflow)
                    || !isset($this->blobs[$workflow])) throw new RuntimeException("Invalid workflow for $path");
            }
            foreach ($result['sources'] as $object=>$files) {
                if (!isset($job['coverage'][$object]) || !is_array($files) || !array_is_list($files))
                    throw new RuntimeException("Unexpected dependency scope $object");
                foreach ($files as $file) {
                    if (!is_string($file) || str_starts_with($file,'verification/')) throw new RuntimeException('Invalid dependency');
                    $sources[$object][$file]=$this->digest($file);
                }
            }
            foreach ($job['coverage'] as $key=>$gates) {
                $sources[$key]??=[];
                foreach ($gates as $gate) $proofs[$key][$gate]=$path;
            }
        }
        // Check all local coverage before issuing even one read-only GitHub request.
        $verified=[];
        foreach ($review['jobs'] as $job) foreach ($job['runs'] as $workflow=>$id) {
            $run=$verified[$id]??=$lookup($id);
            if (($run['id']??null)!==$id || ($run['head_sha']??null)!==$this->sha || ($run['path']??null)!==$workflow
                || ($run['status']??null)!=='completed' || ($run['conclusion']??null)!=='success'
                || ($run['repository']['full_name']??null)!=='elgreloo-debug/aivisiory-codex')
                throw new RuntimeException("Unconfirmed GitHub run $id");
        }
        $encode=static fn(array $x)=>json_encode($x,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";
        $receipt='verification/rechecks/'.$this->sha.'.json';
        if (isset($this->blobs[$receipt])) throw new RuntimeException('Receipt exists');
        $body=$encode($review);
        $patch=self::diff($receipt,null,$body);
        foreach ($this->rows as $key=>$row) {
            $row['sha']=$this->sha;
            $row['reviewer']=$review['reviewer'];
            $row['ci']=['sha'=>$this->sha,'status'=>'PASS','evidence'=>$receipt];
            $row['sources']=$this->dependencies[$key]+$row['sources']+$sources[$key];
            $row['evidence'][$receipt]=hash('sha256',$body);
            foreach ($proofs[$key] as $gate=>$group) {
                $row['gates'][$gate]['recheck_group']=$group;
                $row['gates'][$gate]['evidence']=$receipt;
            }
            $file=self::ROOT.$key.'.json';
            $patch.=self::diff($file,$this->read($file),$encode($row));
        }
        return $patch;
    }
}
