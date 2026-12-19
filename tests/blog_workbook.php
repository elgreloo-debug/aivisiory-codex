<?php
declare(strict_types=1);
function checkCase(bool $ok, string $where):void {
    if(!$ok)throw new RuntimeException("Workbook mismatch $where");
}
$cases=[];$languages=[];$total=0;
foreach(json_decode(file_get_contents(__DIR__.'/../content/blog/topic_drafts.json'),true,64,JSON_THROW_ON_ERROR) as $row){
    $group=$row['translation_group'];$lang=$row['locale'];
    $doc=new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">'.$row['body_html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    $panels=$xp->query('//details[not(ancestor::details)]');
    checkCase($panels->length===6 && $row['editorial_status']==='draft' && $row['status']==='draft',$group);
    foreach($panels as $i=>$panel){
        $lines=$xp->query('./ul/li',$panel);
        checkCase($lines->length===12 && $xp->query('./details/summary',$panel)->length===1,$group);
        foreach($lines as $month=>$line){
            $cells=explode(' · ',$line->textContent);
            $where="$group $lang $i $month";
            checkCase((int)array_shift($cells)===$month+1,$where);
            $v=[];
            foreach($cells as $cell){
                checkCase((bool)preg_match('/(-?\d+(?:[,.]\d+)?)(?:%| €)?$/uD',$cell,$m),$where);
                $v[]=(float)str_replace(',','.',$m[1]);
            }
            $key="$group/$i/$month";
            $cases[$key]??=$v;
            checkCase($cases[$key]===$v && !isset($languages[$key][$lang]),$where);
            $languages[$key][$lang]=true;
            $pct=fn($a,$b)=>round(100*$a/$b,2);
            switch($group){
            case 'seo-audit-tool-cost':
                [$pages,$runs,$retry,$extra,$n,$ha,$hb,$a,$b,$d]=$v;
                checkCase($n===$pages*$runs+$retry+$extra && $a===60+4*max(0,ceil($n/1000)-25)+25*$ha &&
                    $b===90+2*max(0,ceil($n/1000)-60)+25*$hb && $d===$a-$b,$where);
                break;
            case 'content-gap-analysis':
                [$orders,$tickets,$dup,$q,$answered,$missing,$rate,$zero,$coverage]=$v;
                checkCase($q===$tickets-$dup && $missing===$q-$answered && $rate===$pct($missing,$orders) &&
                    $coverage===$pct($answered,$q) && $zero>=0,$where);
                break;
            case 'keyword-cannibalization':
                [$ia,$ib,$a,$b,$ra,$rb,$share,$totalClicks,$sa,$sb,$orders]=$v;
                checkCase($ra===$pct($a,$ia) && $rb===$pct($b,$ib) && $share===$pct($a,$a+$b) &&
                    $totalClicks===$a+$b && $orders===$sa+$sb,$where);
                break;
            case 'ai-seo-tool-limits':
                [$n,$true,$false,$tp,$fp,$fn,$tn,$p,$r,$minutes]=$v;
                checkCase($n===$true+$false && $true===$tp+$fn && $false===$tn+$fp && $p===$pct($tp,$tp+$fp)
                    && $r===$pct($tp,$true) && $minutes===4*$fn+4*$tn,$where);
                break;
            case 'seo-audit-checklist':
                [$n,$seen,$unknown,$good,$bad,$low,$high,$fixed,$left,$rate]=$v;
                checkCase($seen+$unknown===$n && $seen===$good+$bad && $low===$pct($bad,$n) &&
                    $high===$pct($bad+$unknown,$n) && $left===$bad-$fixed && $rate===$pct($fixed,$bad),$where);
                break;
            case 'internal-linking-strategy':
                [$n,$seen,$reach,$click,$ctr,$chosen,$returns,$net,$cr,$yield]=$v;
                checkCase($reach===$pct($seen,$n)&&$ctr===$pct($click,$seen)&&$net===$chosen-$returns
                    && $cr===$pct($chosen,$click)&&$yield===$pct($net,$seen),$where);
                break;
            default:throw new RuntimeException($group);
            }
            $total++;
        }
    }
}
checkCase(count($cases)===432 && $total===1296,'inventory');
echo "PASS 432 monthly examples, 1296 localized rows, arithmetic and draft status\n";
