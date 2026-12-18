<?php
declare(strict_types=1);

// Listing data only. No external capture and no claim of report detail coverage.
final class NetworkArchiveFixture {
    public static function seed(LargeDatasetFixture $f):void {
        $url=$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
        $run=$f->db->prepare("INSERT INTO network_analysis_runs
            (tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json,completed_at)
            VALUES(?,?,?,?,?,?,'COMPLETE','CONTROLLED_HTTP_TEST','fixture',?,JSON_OBJECT('source','CONTROLLED_HTTP_TEST','status','SERVER_CAPTURE_ANALYZED'),UTC_TIMESTAMP())");
        for($i=1;$i<=21;$i++){
            $address='https://large.example/archive/'.$i;
            $hash=hash('sha256',$address,true);
            $url->execute([$f->tenant,$f->projects[0],$address,$hash]);
            $run->execute([$f->tenant,$f->projects[0],$f->db->lastInsertId(),$f->user,bin2hex(random_bytes(16)),$hash,$i%2]);
        }
    }
    public static function cleanup(LargeDatasetFixture $f):void {
        foreach(['network_analysis_runs','project_urls'] as $table)
            $f->db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$f->tenant,$f->projects[0]]);
    }
}
