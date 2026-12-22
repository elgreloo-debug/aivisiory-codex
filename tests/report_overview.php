<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/ReportOverview.php';
use AIVisiory\Research\ReportOverview;

$t=static fn(string $line)=>explode('|',$line)[2]??$line;
function checkOverview(bool $ok):void {
    if(!$ok)throw new RuntimeException('Report overview regression');
}
$rows=[['<unsafe>',1,0,''],['example.org',2,75,'']];
$html=ReportOverview::sample(47,['Domain','Count','%'],$rows,$t,null);
checkOverview(!str_contains($html,'<unsafe>')&&str_contains($html,'&lt;unsafe&gt;'));
checkOverview(strpos($html,'example.org')<strpos($html,'&lt;unsafe&gt;'));
checkOverview(str_contains($html,'max="100" value="75"')&&str_contains($html,'value="0"'));
checkOverview(ReportOverview::sample(47,[],[],$t,null)==='');
$report=['rows'=>[[],[],[],[]],'measured'=>3,'improved'=>1,'worse'=>0];
$first=[0,'<host>','https://example.org','2026-01-01',5,null,0,5,'','<script>','Changed'];
$html=ReportOverview::site($report,$t,-1,'Rank',$first);
checkOverview(str_contains($html,'0 → 5')&&str_contains($html,'3 / 4')&&!str_contains($html,'<script>'));
checkOverview(substr_count($html,'max="4" value="1"')===2&&str_contains($html,'max="4" value="2"'));
$html=ReportOverview::site($report,$t,0,'Count',$first);
checkOverview(!str_contains($html,'Unchanged')&&str_contains($html,'No comparison'));
$first[6]=null;
checkOverview(!str_contains(ReportOverview::site($report,$t,1,'Cost',$first),'→'));
$html=ReportOverview::plan(['open'=>10,'late'=>7,'IN_PROGRESS'=>4,'retry'=>1],$t);
checkOverview(str_contains($html,'max="10" value="5"')&&str_contains($html,'7 / 10'));
echo "PASS report scope, null and zero, signed direction, task counts and escaping\n";
