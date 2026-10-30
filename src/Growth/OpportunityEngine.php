<?php
declare(strict_types=1);
namespace AIVisiory\Growth;

/** Evidence-backed, deterministic opportunities from verified GSC page rows.
 * No AI calls, guessed traffic, revenue estimates or paid API costs.
 */
final class OpportunityEngine {
    public static function fromGscPages(array $rows, int $minimumImpressions = 100, int $limit = 20): array {
        if ($minimumImpressions < 1 || $limit < 1 || $limit > 100) throw new \InvalidArgumentException('INVALID_LIMITS');
        $items = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $url = $row['url'] ?? null;
            $impressions = $row['impressions'] ?? null;
            $clicks = $row['clicks'] ?? null;
            $position = $row['position'] ?? null;
            if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http','https'], true)) continue;
            if (!is_int($impressions) || !is_int($clicks) || $impressions < $minimumImpressions || $clicks < 0 || $clicks > $impressions) continue;
            if (!is_int($position) && !is_float($position)) continue;
            if (!is_finite((float)$position) || $position < 1 || $position > 1000) continue;
            if (isset($seen[$url])) continue;
            $seen[$url] = true;
            $ctr = $clicks / $impressions;
            $type = null;
            if ($position >= 4 && $position <= 20 && $ctr < 0.05) $type = 'CTR_REVIEW';
            elseif ($position > 10 && $position <= 30) $type = 'NEAR_PAGE_ONE';
            if ($type === null) continue;
            $items[] = [
                'type' => $type, 'url' => $url, 'priority' => $impressions * ($type === 'CTR_REVIEW' ? 2 : 1),
                'evidence' => ['source' => 'GSC', 'impressions' => $impressions, 'clicks' => $clicks, 'ctr' => round($ctr, 5), 'average_position' => round((float)$position, 2)],
                'recommended_action' => $type === 'CTR_REVIEW' ? 'Review title, description and search intent; verify impact using later GSC data.' : 'Review page relevance, content gaps and internal links; verify ranking changes.',
                'status' => 'SUGGESTED', 'estimated_traffic_gain' => null, 'estimated_revenue_gain' => null,
            ];
        }
        usort($items, static fn(array $a,array $b):int => ($b['priority'] <=> $a['priority']) ?: strcmp($a['url'],$b['url']));
        return array_slice($items, 0, $limit);
    }
}
