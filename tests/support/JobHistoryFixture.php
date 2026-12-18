<?php
declare(strict_types=1);
use AIVisiory\Services\OfflineJobLifecycle as Job;
require_once __DIR__.'/../../src/Services/OfflineJobLifecycle.php';

final class JobHistoryFixture {
    public static function seed(LargeDatasetFixture $f):void {
        $insert=$f->db->prepare('INSERT INTO offline_analysis_jobs(user_id,project_id,job_id,service_id,status,revision,snapshot_json) VALUES(?,?,?,?,?,?,?)');
        for($i=1;$i<=41;$i++){
            $job=Job::create('history-'.$i,'metadata');
            if($i>1)$job=Job::advance($job,'VALIDATED');
            if($i===41)$job=Job::advance(Job::advance($job,'RUNNING'),'FAILED','TEST_ERROR');
            $insert->execute([$f->user,$f->projects[0],$job['job_id'],'metadata',$job['status'],$job['revision'],Job::encodeSnapshot($job)]);
        }
    }
    public static function cleanup(LargeDatasetFixture $f):void {
        $f->db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=? AND project_id=?')->execute([$f->user,$f->projects[0]]);
    }
}
