<?php
declare(strict_types=1);
function focus33():array {
 $url='https://example.org/page';
 $cases=[];
 foreach(['focus_before','focus_after'] as $name){
  $fixed=$name==='focus_after';
  $title=$fixed?'Кава для дому':'Кава для домум';
  $assets=$fixed?'<link rel="stylesheet" media="print" href="/print.css"><script defer src="/a.js"></script>':
   '<link rel="stylesheet" href="/a.css"><link rel="stylesheet" href="a.css#x"><script src="/a.js"></script><script src="https://example.org/a.js" async></script>';
  $date=$fixed?'2024-02-29':'2023-02-29';
  $org=$fixed?'{"@type":"https://schema.org/Organization","name":"Example"}':'{"@graph":[{"@type":"Organization"},{"@type":"Person","name":"Example"}]}';
  $body=$fixed?'<h1>КАВА для <b>дому</b></h1><p>Кава для дому</p><a href="/contact" aria-label="Contacts"></a>':
    '<h1>Catalog</h1><div hidden><p>Кава для дому</p><a href="/contact">Contact</a></div>';
  $html="<html><head><title>$title</title><meta property=\"article:modified_time\" content=\"$date\"><script type=\"application/ld+json\">$org</script>$assets</head><body>$body</body></html>";
  $cases[$name]=['url'=>$url,'html'=>$html,'page_capture'=>['url'=>$url,'primary_keyword'=>'кава для дому']];
 }
 return $cases;
}
