<?php
declare(strict_types=1);
/** Bounded benchmark checks for three concrete quality defects; not general semantic certification. */
final class GroqRecommendationDetail {
 public const SERVICES=['content_gaps','search_intent','ctr_opportunities'];
 public static function validate(string $service,string $lang,array $finding):void {
  if(!in_array($service,self::SERVICES,true))return;
  $recommendation=$finding['recommendation']??'';$method=$finding['verification_method']??'';
  if(!is_string($recommendation)||!is_string($method))throw new InvalidArgumentException('QUALITY_DETAIL_REQUIRED');
  if($service==='content_gaps'){
   $own=$lang==='en'?'/\byour\s+(?:own\s+)?(?:content|site|pages?)\b/i':'/(?:ваш|сво|сві|власн|собствен)[\p{L}]*\s+(?:(?:собствен|власн)[\p{L}]*\s+)?(?:контент|сайт|сторін|страниц)[\p{L}]*/iu';
   if(!preg_match($own,$recommendation)||!str_contains($method,'own_topics')||!str_contains($method,'supplied_competitor_topics'))throw new InvalidArgumentException('QUALITY_CONTENT_TARGET_REQUIRED');
  }
  if($service==='search_intent'&&(!preg_match('/\bquery\b/i',$method)||!preg_match('/\bbuy\b/i',$method)))throw new InvalidArgumentException('QUALITY_INTENT_VERIFICATION_REQUIRED');
  if($service==='ctr_opportunities'){
   if(preg_match('/campaign|advertis|\bads?\b|creatives?|targeting|кампан|реклам|креатив|таргет/iu',$recommendation))throw new InvalidArgumentException('QUALITY_UNSUPPORTED_CAMPAIGN_CONTEXT');
   $source=$lang==='en'?'/\bsource\b/i':($lang==='ru'?'/источник/iu':'/джерел/iu');
   if(!preg_match($source,$recommendation))throw new InvalidArgumentException('QUALITY_CTR_SOURCE_CONFIRMATION_REQUIRED');
  if($lang!=='en'){$v=$lang==='ru'?'Повторно проверьте':'Повторно перевірте';if(!str_starts_with($method,$v)||preg_match('/\b(?:recompute|using|verify|check|within|range|fields)\b/i',$method))throw new InvalidArgumentException('QUALITY_VERIFICATION_LOCALE_REQUIRED');}
   $method=str_replace(['`','*',"\u{2010}","\u{2011}","\u{2012}","\u{2013}","\u{2014}","\u{2212}"],['','','-','-','-','-','-','-'],$method);
   if(!preg_match('/clicks\s*\/\s*impressions/i',$method)||!preg_match('/\bposition\b/i',$method)||!preg_match('/\b1\s*(?:-|to|through|and|и|та|до)\s*10\b/iu',$method))throw new InvalidArgumentException('QUALITY_CTR_VERIFICATION_REQUIRED');
  }
 }
}
