<?php
declare(strict_types=1);
require_once getcwd().'/src/Dashboard/ProjectArchiveView.php';
use AIVisiory\Dashboard\ProjectArchiveView;

foreach (['en'=>['en','Language'],'ru'=>['ru','Язык'],'ua'=>['uk','Мова']] as $locale=>[$canonical,$label]) {
    foreach ([[],[['id'=>1,'hostname'=>'example.org','archived_at'=>'2026-12-15 00:00:00']]] as $rows) {
        $html=ProjectArchiveView::render($rows,'fixture',$locale);
        if (!str_contains($html,'<nav aria-label="'.$label.'">')
            || !str_contains($html,'lang="'.$canonical.'" aria-current="page"')
            || substr_count($html,'aria-current="page"')!==1
            || !str_contains($html,'Українська')
            || ($rows && !str_contains($html,'<th scope="row">example.org</th>'))) {
            throw new RuntimeException('Archive navigation contract failed for '.$locale);
        }
    }
}
echo "PASS 6 localized archive navigation profiles\n";
