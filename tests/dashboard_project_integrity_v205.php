<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$bad=[['id'=>'12abc','hostname'=>'malformed.example'],['id'=>'1.0','hostname'=>'float.example'],['id'=>'999999999999999999999999999','hostname'=>'overflow.example'],['id'=>0,'hostname'=>'zero.example'],['id'=>4,'hostname'=>'good.example'],['id'=>'4','hostname'=>'duplicate.example'],['id'=>5,'hostname'=>'<script>']];
foreach(['ru'=>'Выйти','uk'=>'Вийти','en'=>'Sign out'] as $locale=>$logout){
 $html=DashboardView::render($bad,'','member','csrf',$locale);
 foreach(['malformed.example','float.example','overflow.example','zero.example','duplicate.example'] as $forbidden){if(str_contains($html,$forbidden))throw new RuntimeException('Invalid project exposed: '.$forbidden);}
 if(!str_contains($html,'<strong>2</strong>')||!str_contains($html,'project_id=4')||!str_contains($html,'project_id=5'))throw new RuntimeException('Project deduplication failed');
 if(!str_contains($html,'&lt;script&gt;')||str_contains($html,'<script>'))throw new RuntimeException('Hostname not escaped');
 if(!str_contains($html,'>'.$logout.'</button>'))throw new RuntimeException('Logout locale missing');
}
echo "Dashboard strict project identifiers, deduplication, escaping and logout locales passed\n";
