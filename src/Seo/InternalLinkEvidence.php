<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/DocumentLinks.php';
require_once __DIR__.'/ContextualLinks.php';

/** Count raw hrefs and resolved targets separately during one traversal. */
final class InternalLinkEvidence
{
    private const GENERIC=['click here','read more','learn more','here','more','подробнее','детальніше','читати далі'];

    public static function inspect(string $pageUrl,array $links):array
    {
        if (count($links)>20000) throw new \InvalidArgumentException('LINK_LIMIT');
        return self::analyze(new DocumentLinks($pageUrl),$links)[2];
    }

    public static function fromDom(\DOMXPath $xp,string $pageUrl):array
    {
        $nodes=$xp->query('//a[@href and not(ancestor::template or ancestor::noscript)]');
        if ($nodes->length>20000) throw new \InvalidArgumentException('LINK_LIMIT');
        return self::analyze(new DocumentLinks($pageUrl,$xp),$nodes);
    }

    private static function generic(string $label):bool
    {
        $normalized=function_exists('mb_strtolower') ? mb_strtolower($label,'UTF-8') : strtolower($label);
        return in_array($normalized,self::GENERIC,true);
    }

    private static function analyze(DocumentLinks $resolver,iterable $entries):array
    {
        $counts=['internal'=>0,'external'=>0,'fragment_only'=>0,'non_http'=>0,'invalid'=>0,'internal_nofollow'=>0,
            'empty_internal_anchor'=>0,'generic_internal_anchor'=>0];
        $raw=$targets=$issues=[];
        $empty=$image=$generic=0;
        foreach ($entries as $entry) {
            $node=$entry instanceof \DOMElement;
            if (!$node && (!is_array($entry)||!is_string($entry['href']??null)||!is_string($entry['text']??null)
                ||!is_string($entry['rel']??''))) {
                ++$counts['invalid'];
                continue;
            }
            $href=trim($node ? $entry->getAttribute('href') : $entry['href']);
            [$kind,$target]=$resolver->classify($href);
            ++$counts[$kind];
            if ($kind!=='internal') continue;
            $raw[$href]=true;
            $targets[$target]=($targets[$target]??0)+1;
            $rel=$node ? $entry->getAttribute('rel') : ($entry['rel']??'');
            if (preg_match('/(?:^|\s)nofollow(?:$|\s)/i',$rel)) ++$counts['internal_nofollow'];
            // The raw report distinguishes image links. The normalized check also uses image alternatives.
            if ($node) {
                $label=trim(preg_replace('/\s+/u',' ',$entry->textContent)??'');
                if ($label==='') {
                    ++$empty;
                    foreach ($entry->getElementsByTagName('img') as $img) {
                        if ($img->hasAttribute('alt')) { ++$image; --$empty; break; }
                    }
                } elseif (self::generic($label)) ++$generic;
            }
            $anchor=trim(preg_replace('/\s+/u',' ',$node ? ContextualLinks::linkText($entry) : $entry['text'])??'');
            if ($anchor==='') ++$counts['empty_internal_anchor'];
            elseif (self::generic($anchor)) ++$counts['generic_internal_anchor'];
        }
        $duplicates=array_filter($targets,static fn(int $n):bool=>$n>1);
        arsort($duplicates);
        if ($counts['empty_internal_anchor']) $issues[]='EMPTY_INTERNAL_ANCHORS';
        if ($counts['generic_internal_anchor']) $issues[]='GENERIC_INTERNAL_ANCHORS';
        if ($counts['internal_nofollow']) $issues[]='INTERNAL_NOFOLLOW_PRESENT';
        $summary=['internal'=>$counts['internal'],'external'=>$counts['external'],'fragment'=>$counts['fragment_only'],
            'non_http'=>$counts['non_http'],'invalid'=>$counts['invalid']];
        $rawReport=['internal_links'=>$counts['internal'],'unique_raw_internal_hrefs'=>count($raw),
            'repeated_raw_internal_hrefs'=>$counts['internal']-count($raw),'internal_nofollow_links'=>$counts['internal_nofollow'],
            'internal_empty_text_links'=>$empty,'internal_image_only_links'=>$image,'internal_generic_anchor_links'=>$generic,
            'external_links'=>$counts['external'],'status'=>'HTML_ONLY_TARGETS_NOT_CRAWLED'];
        $normalized=['counts'=>$counts,'unique_internal_targets'=>count($targets),'repeated_internal_links'=>$counts['internal']-count($targets),
            'most_repeated_targets'=>array_slice($duplicates,0,20,true),'issues'=>$issues,'status'=>'HTML_ONLY_TARGETS_NOT_CRAWLED'];
        return [$summary,$rawReport,$normalized];
    }
}
