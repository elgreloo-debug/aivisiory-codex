<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
interface HttpTransport {
 /** Return URL, status, filtered headers, body, fetched_at, and timings; no redirect following. */
 public function get(string $url,int $maxBytes,int $timeoutMs):array;
}
