<?php
$root=dirname(__DIR__);$html=file_get_contents($root.'/src/Seo/HtmlSignals.php');$f=file_get_contents($root.'/src/Seo/FactorEvidence.php');
foreach(["AnswerStructureEvidence::inspect", "'answer_structure_evidence'"] as $term)if(!str_contains($html,$term))throw new RuntimeException('MISSING_HTML_BINDING');
foreach(["'G15'", "missing_nearby_answer_candidates", "'NOT_MEASURED'"] as $term)if(!str_contains($f,$term))throw new RuntimeException('MISSING_FACTOR_BINDING');
echo "PASS answer mapping static\n";
