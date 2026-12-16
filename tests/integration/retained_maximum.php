<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\ServiceWorkbench\LargeDataset as D;

if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES'
    || getenv('AIVISIORY_PILOT_LIMITS') !== 'NO' || getenv('AIVISIORY_ENV') !== 'test'
    || getenv('AIVISIORY_LARGE_DATASET_ENABLED') !== 'YES' || ($argv[1] ?? '') !== '--million') exit(77);
passthru('python3 '.escapeshellarg(__DIR__.'/../../scripts/local_capacity_budget_20261116.py').' --profile fresh_maximum', $rc);
if ($rc !== 0) exit($rc);
$f = new LargeDatasetFixture();
try {
    $db = $f->db;
    $ctx = [$db, $f->tenant, $f->user, $f->projects[0]];
    $start = hrtime(true);
    $hash = hash('sha256','synthetic-gsc-million');
    $session = D::create(...[...$ctx,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31'],$hash,bin2hex(random_bytes(16))]);
    $id = $session['id'];
    for ($seq=0; $seq<2000; ++$seq) {
        if ($seq%50===0 && disk_free_space(__DIR__) < 1200*1024*1024) throw new RuntimeException('DISK_RESERVE');
        $rows = [];
        for ($i=0; $i<500; ++$i) {
            $rows[] = ['date'=>'2026-10-20','query'=>'sample-'.($seq*500+$i),'url'=>'https://example.org/',
                'clicks'=>1,'impressions'=>2,'position'=>3];
        }
        $result = D::append(...[...$ctx,$id,$seq,$rows]);
        if ($result['rows'] !== ($seq+1)*500) throw new RuntimeException('ROW_COUNT');
    }
    $extra = $rows[0];
    $extra['query'] = 'over-limit';
    try {
        D::append(...[...$ctx,$id,2000,[$extra]]);
        throw new RuntimeException('OVERFLOW_ACCEPTED');
    } catch (InvalidArgumentException $e) {
        if ($e->getMessage() !== 'LARGE_TOTAL_LIMIT') throw $e;
    }
    $query = $db->prepare('SELECT COUNT(*) FROM large_dataset_rows WHERE dataset_id=?');
    $query->execute([$id]);
    if ((int)$query->fetchColumn() !== 1000000) throw new RuntimeException('STORAGE_COUNT');
    foreach ([false,true] as $replay) {
        $done = D::finish(...[...$ctx,$id,1000000,2000,$hash]);
        if ($done['state'] !== 'COMPLETED' || $done['replayed'] !== $replay) throw new RuntimeException('FINISH');
    }
    $seconds = (hrtime(true)-$start)/1e9;
} finally {
    $f->cleanup();
}
$query->execute([$id]);
if ((int)$query->fetchColumn() !== 0) throw new RuntimeException('CLEANUP');
echo json_encode(['rows'=>1000000,'overflow_rejected'=>true,'finish_replay'=>true,'cleanup'=>true,
    'seconds'=>$seconds,'maxrss_linux_kib'=>getrusage()['ru_maxrss']], JSON_THROW_ON_ERROR)."\n";
