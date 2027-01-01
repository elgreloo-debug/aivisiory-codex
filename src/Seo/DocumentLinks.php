<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/../Crawl/UrlReference.php';

/** Resolve static HTML references only. An internal target does not authorize an HTTP request. */
final class DocumentLinks
{
    private string $document;
    private ?string $base;
    private string $origin;

    private static function encodeReference(string $value):string
    {
        // Encode literal spaces and UTF-8 in markup, preserving existing percent escapes and separators.
        if (strlen($value)>2048 || !preg_match('//u',$value)) throw new \InvalidArgumentException('INVALID_REFERENCE');
        return preg_replace_callback('/[ \\x80-\\xff]+/',static fn($m)=>rawurlencode($m[0]),$value);
    }

    public function __construct(string $url, ?\DOMXPath $xp=null)
    {
        $this->document=UrlReference::absolute($url);
        $this->origin=UrlReference::origin($this->document);
        $this->base=$this->document;
        $ref=trim($xp?->evaluate('string((//base[@href and not(ancestor::template or ancestor::noscript)])[1]/@href)')??'');
        if ($ref!=='') {
            try { $this->base=UrlReference::resolve($this->document,self::encodeReference($ref)); }
            catch (\InvalidArgumentException) { $this->base=null; }
        }
    }

    /** @return array{0:string,1:?string} */
    public function classify(string $href):array
    {
        $ref=trim($href);
        if ($ref==='') return ['invalid',null];
        if (preg_match('~^(?!https?:)[a-z][a-z0-9+.-]*:~i',$ref)) return ['non_http',null];
        try {
            // An invalid base still permits an explicit absolute target.
            $ref=self::encodeReference($ref);
            $target=$this->base===null ? UrlReference::absolute($ref) : UrlReference::resolve($this->base,$ref);
            if ($target===$this->document && str_contains($ref,'#')) return ['fragment_only',null];
            if (UrlReference::origin($target)!==$this->origin) return ['external',null];
            return ['internal',$target];
        } catch (\InvalidArgumentException) {
            return ['invalid',null];
        }
    }
}
