<?php
/**
 * GET /stats/summary.php: the public totals of all GaiaCP installs that sent usage statistics in the last 30 days,
 * as JSON for the stats page (assets/stats.js). Only totals per value, never a row; a value shared by fewer than five
 * installs is counted under "Other". Worked out at most once an hour.
 */

declare(strict_types=1);

require __DIR__.'/lib.php';

try {
    $cache = stats_dir().'/summary.json';

    if (is_file($cache) && filemtime($cache) > time() - 3600 && ($json = file_get_contents($cache)) !== false) {
        $summary = json_decode($json, true);
    } else {
        $summary = stats_summary(stats_db());
        file_put_contents($cache, json_encode($summary), LOCK_EX);
    }
} catch (Throwable) {
    stats_json(503, ['error' => 'Not available right now']);
}

stats_json(200, $summary, 600);

/** @return array<string, mixed> */
function stats_summary(PDO $db): array
{
    $since = gmdate('Y-m-d', strtotime('-'.STATS_ACTIVE_DAYS.' days'));
    $query = $db->prepare('SELECT * FROM installs WHERE last_seen >= ?');
    $query->execute([$since]);
    $rows = $query->fetchAll();

    $count = fn (callable $value) => stats_groups(array_map($value, $rows));
    $plugins = [];
    foreach ($rows as $row) {
        foreach (json_decode($row['plugins'], true) ?: [] as $plugin) {
            $plugins[$plugin] = ($plugins[$plugin] ?? 0) + 1;
        }
    }
    arsort($plugins);

    return [
        'updated' => gmdate('Y-m-d\TH:i:s\Z'),
        'active_days' => STATS_ACTIVE_DAYS,
        'min_group' => STATS_MIN_GROUP,
        'active' => count($rows),
        'new' => count(array_filter($rows, fn ($row) => $row['first_seen'] >= $since)),
        'versions' => $count(fn ($row) => preg_replace('/-.*$/', '', $row['version'])),
        'countries' => $count(fn ($row) => $row['country'] ?? '-'),
        'languages' => $count(fn ($row) => $row['language']),
        'currencies' => $count(fn ($row) => $row['currency']),
        'php' => $count(fn ($row) => $row['php']),
        'databases' => $count(fn ($row) => $row['database']),
        'clients' => stats_ranges(array_column($rows, 'clients')),
        'services' => stats_ranges(array_column($rows, 'services')),
        'servers' => stats_ranges(array_column($rows, 'servers')),
        // How many installs have each plugin on; a plugin on fewer than five is left out
        'plugins' => array_map(
            fn ($name, $n) => ['name' => $name, 'count' => $n],
            array_keys($filtered = array_filter($plugins, fn ($n) => $n >= STATS_MIN_GROUP)),
            $filtered,
        ),
    ];
}

/**
 * @param  list<string>  $values
 * @return list<array{name: string, count: int}> largest first, "Other" last
 */
function stats_groups(array $values): array
{
    $counts = array_count_values($values);
    arsort($counts);
    $groups = [];
    $other = 0;

    foreach ($counts as $name => $n) {
        if ($n < STATS_MIN_GROUP) {
            $other += $n;
        } else {
            $groups[] = ['name' => (string) $name, 'count' => $n];
        }
    }

    if ($other > 0) {
        $groups[] = ['name' => 'Other', 'count' => $other];
    }

    return $groups;
}

/**
 * @param  list<string>  $values
 * @return list<array{name: string, count: int}> in the order of the ranges
 */
function stats_ranges(array $values): array
{
    $counts = array_count_values($values);

    return array_map(fn ($range) => ['name' => $range, 'count' => $counts[$range] ?? 0], STATS_RANGES);
}
