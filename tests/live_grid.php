<?php
declare(strict_types=1);
use AIVisiory\Ui\Grid;
use AIVisiory\Dashboard\{ProjectArchiveView,ProjectHistoryView};
use AIVisiory\Finance\WalletPage;
require_once __DIR__.'/../src/Ui/Grid.php';
require_once __DIR__.'/../src/Dashboard/ProjectHistoryView.php';
require_once __DIR__.'/../src/Finance/WalletPage.php';

function gridCheck(bool $condition,string $label):void {
    if (!$condition) throw new RuntimeException($label);
}
function gridLinks(string $html):array {
    preg_match_all('~href="\?([^"#]+)~',$html,$matches);
    return array_map(static function(string $query):array {
        parse_str(html_entity_decode($query),$values);
        return $values;
    },$matches[1]);
}
$columns=['date'=>'Date','host'=>'Site'];
foreach ([['grid_q'=>["x"]],['grid_q'=>"x\n"],['grid_q'=>"\xFF"],['grid_q'=>str_repeat('я',101)],
    ['grid_fragment'=>'1','grid_blocks'=>'2'],['grid_fragment'=>'on'],['grid_fragment'=>['1']],
    ['grid_sort'=>'invalid'],['grid_dir'=>'asc, id'],['grid_page'=>'0'],['grid_blocks'=>6]] as $query) {
    try { Grid::live($query,'en',10,$columns); throw new RuntimeException('Invalid request accepted'); }
    catch(InvalidArgumentException) {}
}
$danger='a%_!\\"<img src=x>';
$legacy=new Grid(['grid_q'=>[],'grid_fragment'=>['1']],'en',25,$columns);
gridCheck(!$legacy->fragment&&$legacy->search===''&&$legacy->limit===25,'legacy grid');
$grid=Grid::live(['project_q'=>' '.$danger.' ','project_sort'=>'host','project_dir'=>'asc','project_page'=>2,
    'grid_fragment'=>'1','project_blocks'=>2],'en',10,$columns,'project');
$values=[13,18];
$sql=$grid->filter(['p.hostname','p.created_at'],$values);
gridCheck(!$grid->fragment&&$grid->offset===10&&$grid->limit===20,'separate namespace');
gridCheck(str_starts_with($sql,' AND (')&&substr_count($sql,'?')===2&&!str_contains($sql,$danger)
    &&$values===[13,18,$danger,$danger],'literal parameter binding');
$full=$grid->liveTable(['lang'=>'en','scope'=>17,'project_fragment'=>'1','project_blocks'=>5,'project_q'=>'invalid'],
    40,'Projects',$columns+['tasks'=>'Actions'],'<tr><td>1</td><td>2</td><td>3</td></tr>','Empty');
gridCheck(!str_contains($full,'<img')&&str_contains($full,'name="project_q"')&&str_contains($full,'aria-sort="ascending"'),'escaped live controls');
$cleared=gridLinks($grid->liveTable(['lang'=>'en','scope'=>17,'project_q'=>'stale'],0,'Projects',$columns,'','Empty'));
gridCheck($cleared[0]===['project_sort'=>'host','project_dir'=>'asc','lang'=>'en','scope'=>'17'],
    'reset keeps project and sort but drops search and pagination without JavaScript');
$links=gridLinks($full);
gridCheck(count($links)===4&&$links[1]['project_dir']==='desc'&&$links[3]['project_page']==='4','sort and next block');
foreach ($links as $link) gridCheck($link['scope']==='17'&&$link['lang']==='en'&&$link['project_q']===$danger
    &&!isset($link['project_fragment'])&&!isset($link['project_blocks']),'scope retained');
foreach (['ru'=>'Показать ещё','uk'=>'Показати ще','en'=>'Show more'] as $lang=>$more) {
    $d=ProjectArchiveView::words($lang);
    $cols=['date'=>$d['at'],'host'=>$d['site']];
    $query=['grid_fragment'=>'1','grid_q'=>'Test','grid_page'=>'2'];
    $archive=Grid::live($query,$lang,50,$cols);
    $archived=ProjectArchiveView::render([['id'=>24,'total'=>110,'hostname'=>'<b>Test</b>','archived_at'=>'2026-12-20']],
        'test&csrf',$lang,'',$archive);
    gridCheck(str_contains($archived,'name="csrf" value="test&amp;csrf"')&&str_contains($archived,'data-project-confirm=')
        &&str_contains($archived,'action="/aivisiory/project-restore"')&&str_contains($archived,'name="project_id" value="24"')
        &&!str_contains($archived,'<b>Test'),'restore token & safe hostname');
    $labels=ProjectHistoryView::words($lang);
    $history=Grid::live($query,$lang,20,array_intersect_key($labels,array_flip(['at','before','after','actor','action'])));
    $events=ProjectHistoryView::render([['total'=>43,'actor_user_id'=>492,'event_type'=>'RESTORED','recorded_at'=>'2026-12-21']],
        24,$lang,false,'',$history,550);
    gridCheck(str_contains($events,$labels['RESTORED'])&&substr_count($events,'data-grid-sort=')===5,'localized event & sort');
    foreach (gridLinks($events) as $link) gridCheck($link['project_id']==='24'&&$link['before_id']==='550','history cursor');
    $wallet=Grid::live($query,$lang,20,['date'=>'Date','type'=>'Type','change'=>'Change','reserve'=>'Reserve']);
    $ledger=WalletPage::transactions(['rows'=>[['created_at'=>'2026-12-04','event_type'=>'TOPUP_RETURN',
        'available_delta_cents'=>-129,'reserved_delta_cents'=>0]],'total'=>52,'through'=>104],$lang,$wallet,144);
    gridCheck(str_contains($ledger,'-$1.29')&&str_contains($ledger,WalletPage::operations($lang)['TOPUP_RETURN'])
        &&!str_contains($ledger,'id="available-balance"')&&!str_contains($ledger,'csrf'),'wallet data only');
    foreach (gridLinks($ledger) as $link) if (isset($link['grid_sort']))
        gridCheck($link['before']==='144'&&$link['through']==='104','wallet cursor');
    foreach ([$archived,$events,$ledger] as $html)
        gridCheck(str_starts_with($html,'<div data-grid-result="grid_"')&&!str_contains($html,'<script')&&
            !str_contains($html,'<html')&&!str_contains($html,'<link')&&str_contains($html,$more),'standalone localized fragment');
    $empty=ProjectArchiveView::render([],'x',$lang,'',Grid::live(['grid_q'=>'missing'],$lang,50,$cols));
    gridCheck(str_contains($empty,'type="search"')&&str_contains($empty,'live-grid.js')&&
        !str_contains($empty,'data-grid-more')&&!str_contains($empty,$d['empty']),'empty result allows retry');
}
echo "PASS localized live grids, filters, GET fallbacks, archive action, wallet snapshot, safe fragments\n";
