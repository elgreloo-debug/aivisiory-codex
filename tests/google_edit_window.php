<?php
declare(strict_types=1);

use AIVisiory\Google\FixWindow;

require_once __DIR__.'/../src/Google/FixWindow.php';

foreach ([
    ['2024-02-29','2024-02-21','2024-02-27','2024-03-02','2024-03-08'],
    ['2025-01-01','2024-12-24','2024-12-30','2025-01-03','2025-01-09'],
] as [$day,$start,$end,$from,$to]) {
    $actual=FixWindow::forEdit($day);
    if ($actual!==['change_date'=>$day,'periods'=>[
        ['startDate'=>$start,'endDate'=>$end],['startDate'=>$from,'endDate'=>$to],
    ]]) throw new RuntimeException('Unverified edits must only define time windows');
}
foreach (['2025-02-29','2024-04-31','2015-08-21','9999-01-01','2024-01-02T04:30:00Z','2024-1-1',"2025-01-01\0",''] as $bad) {
    try { FixWindow::forEdit($bad); }
    catch (InvalidArgumentException $e) { continue; }
    throw new RuntimeException('Expected a strictly validated calendar date');
}
echo "PASS Google edit dates, leap days, full weeks and no verified check ID\n";
