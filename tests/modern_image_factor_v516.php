<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';require_once __DIR__.'/../src/Seo/FactorEvidence.php';
$h='<html><head><title>Images</title></head><body><img src="/a.webp?v=1"><img src="/b.avif"><picture><source type="image/avif" srcset="/c.avif"><img src="/c.jpg"></picture></body></html>';
$f=\AIVisiory\Seo\FactorEvidence::fromSignals(\AIVisiory\Seo\HtmlSignals::inspect($h,'https://example.org/'))['factors']['C11'];
if($f['evidence']['webp_src_references']!==1||$f['evidence']['avif_src_references']!==1||$f['evidence']['modern_picture_type_declarations']!==1)throw new RuntimeException('explicit format declaration counts');echo "PASS WebP/AVIF src and picture declarations, not actual image bytes\n";
