<?php
declare(strict_types=1);
// Disposable, unpublished PDF/UA validator inputs only.
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
define('AIVISIORY_PDF_UA_TEST_SPECIMEN',true);
ob_start();
require __DIR__.'/support/catalog_pdf_matrix.php';
$reports=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
if(count($reports)!==117)throw new RuntimeException('Missing fixtures');
echo "Generated 117 validation specimens, not for distribution\n";
