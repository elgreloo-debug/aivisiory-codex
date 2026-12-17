<?php
declare(strict_types=1);
/** Literal invalid examples; expected errors are independent of runtime output. */
function declineExtendedSurfaceCases(array $data,bool $content):array {
 $cases=[];
 $bad=$data;$bad['history'][1]['value']=-1;$cases[]=['negative-value',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
 $bad=$data;$bad['history'][1]['value']=true;$cases[]=['boolean-value',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
 $bad=$data;$bad['history'][0]['value']=9007199254740992;$cases[]=['unsafe-integer',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
 $bad=$data;$bad['_source_context']['sampled']='true';$cases[]=['sampled-type',$bad,'INVALID_SOURCE_CONTEXT','INVALID_SOURCE_CONTEXT'];
 $bad=$data;$bad['history'][0]['ignored']='extra';$cases[]=['unknown-point-key',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 if(!$content)return $cases;
 foreach(['https://example.com/page#fragment','https://user:password@example.com/page','https://example.com/%zz','https://example.com/'.str_repeat('a',2029)] as $i=>$url){$bad=$data;$bad['content_context']['page_url']=$url;$cases[]=['url-'.$i,$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];}
 $bad=$data;$bad['history'][1]['date']='2026-01-03';$cases[]=['daily-gap',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 $bad=$data;$bad['history']=[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>80]];$bad['content_context']['timezone']='Pacific/Apia';$cases[]=['skipped-local-day',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 $bad=$data;$bad['content_context']['timezone']='Invalid/Timezone';$cases[]=['invalid-timezone',$bad,'INVALID_SOURCE_TIMEZONE','INVALID_SOURCE_TIMEZONE'];
 $bad=$data;$bad['history'][1]['value']=80.5;$cases[]=['fractional-count',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 $bad=$data;$bad['history'][0]['value']=9007199254740992.0;$cases[]=['unsafe-float-count',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
 $bad=$data;$bad['_source_context']['complete']=false;$cases[]=['incomplete-conflict',$bad,'INVALID_SOURCE_CONTEXT','INVALID_SOURCE_CONTEXT'];
 foreach(['metric'=>'revenue','unit'=>'USD','period'=>'week','source'=>'PROVIDER_VERIFIED','complete'=>false] as $key=>$value){$bad=$data;$bad['content_context'][$key]=$value;$cases[]=['context-'.$key,$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];}
 $bad=$data;unset($bad['content_context']['metric']);$cases[]=['missing-context-key',$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];
 return $cases;
}
/** Accepted boundary examples; no expected values are calculated by production. */
function declinePositiveSurfaceData(array $data,bool $content,int $variant):array {
 if(!$content){
  $data['history']=[['date'=>'2026-01-01','value'=>0.1],['date'=>'2026-01-03','value'=>0.08]];
  $data['_source_context']=['complete'=>$variant===0,'sampled'=>false];return $data;
 }
 if($variant===0){
  $prefix='https://example.com/';$data['content_context']['page_url']=$prefix.str_repeat('a',2048-strlen($prefix));
  $data['content_context']['timezone']='Europe/Kyiv';$data['history']=[['date'=>'2024-02-28','value'=>9007199254740991],['date'=>'2024-02-29','value'=>0]];
  $data['_source_context']=['complete'=>true,'sampled'=>false,'timezone'=>'Europe/Kyiv'];
 }else{
  $data['content_context']['page_url']='https://example.com/%2Farticle?x=%20';$data['content_context']['timezone']='America/New_York';
  $data['history']=[['date'=>'2026-03-08','value'=>100],['date'=>'2026-03-09','value'=>80]];$data['_source_context']=['complete'=>true,'sampled'=>true,'timezone'=>'America/New_York'];
 }
 return $data;
}

/** Missing/empty/null are invalid observations, never measured zero or an empty result. */
function declineShapeSurfaceCases(array $data,bool $content):array {
 $cases=[];
 foreach(['null-history'=>null,'empty-history'=>[],'singleton-history'=>[$data['history'][0]],'object-history'=>['first'=>$data['history'][0],'last'=>$data['history'][1]]] as $label=>$history){$bad=$data;$bad['history']=$history;$cases[]=[$label,$bad,'INVALID_HISTORY','INVALID_HISTORY'];}
 $bad=$data;unset($bad['history']);$cases[]=['missing-history',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 foreach(['missing-date','missing-value'] as $label){$bad=$data;unset($bad['history'][1][$label==='missing-date'?'date':'value']);$error=$label==='missing-date'?'INVALID_HISTORY':'INVALID_NUMERIC_METRIC';$cases[]=[$label,$bad,$error,$label==='missing-date'?'INVALID_HISTORY':'INVALID_REQUEST'];}
 $bad=$data;$bad['history'][1]['value']=null;$cases[]=['null-value',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
 foreach(['invalid-gregorian'=>'2026-02-30','reverse-date'=>'2025-12-31','whitespace-date'=>' 2026-01-02'] as $label=>$date){$bad=$data;$bad['history'][1]['date']=$date;$cases[]=[$label,$bad,'INVALID_HISTORY','INVALID_HISTORY'];}
 $bad=$data;$bad['history'][1]=['2026-01-02',80];$cases[]=['list-point',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 $bad=$data;$bad['unexpected']=0;$cases[]=['unknown-input-key',$bad,'INVALID_HISTORY','INVALID_HISTORY'];
 $bad=$data;$bad['_source_context']=['complete'=>null];$cases[]=['null-quality-complete',$bad,'INVALID_SOURCE_CONTEXT','INVALID_SOURCE_CONTEXT'];
 if($content){
  $bad=$data;$bad['content_context']['unexpected']=0;$cases[]=['unknown-content-key',$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];
  $bad=$data;$bad['content_context']['complete']=null;$cases[]=['null-content-complete',$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];
 }
 return $cases;
}


/** JSON-representable invalid values for every field of an otherwise valid daily context. */
function declineInvalidDailyFields(array $data): iterable {
 foreach ($data['content_context'] as $field => $_) {
  foreach ([null, false, 0, []] as $index => $value) {
   $invalid = $data;
   $invalid['content_context'][$field] = $value;
   yield $field.'-'.$index => [$invalid, $field === 'timezone' ? 'INVALID_SOURCE_TIMEZONE' : 'INVALID_CONTENT_CONTEXT'];
  }
 }
}

/** One alert at the inclusive 20% threshold, with consecutive UTC days. */
function declineHistoryBoundary(array $data, int $size): array {
    $start = new DateTimeImmutable('2024-01-01', new DateTimeZone('UTC'));
    $data['history'] = [];
    for ($i = 0; $i < $size; $i++) {
        $data['history'][] = [
            'date' => $start->modify("+$i days")->format('Y-m-d'),
            'value' => $i === $size - 1 ? 80 : 100,
        ];
    }
    return $data;
}
