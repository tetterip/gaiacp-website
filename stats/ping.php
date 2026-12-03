<?php
/**
 * POST /stats/ping.php: one GaiaCP install's weekly usage statistics (JSON), from `gaiacp:usage-statistics`.
 * Stores the latest numbers per install ID with the day it was first and last seen; never the sender's address.
 */

declare(strict_types=1);

require __DIR__.'/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    stats_json(405, ['error' => 'POST only']);
}

$raw = file_get_contents('php://input', false, null, 0, 16385);
if ($raw === false || strlen($raw) > 16384) {
    stats_json(413, ['error' => 'Too large']);
}

$data = stats_clean(json_decode($raw, true));
if ($data === null) {
    stats_json(422, ['error' => 'Not GaiaCP usage statistics']);
}

$today = gmdate('Y-m-d');

try {
    $db = stats_db();
    $db->exec('BEGIN IMMEDIATE');

    $known = $db->prepare('SELECT 1 FROM installs WHERE id = ?');
    $known->execute([$data['id']]);

    if (! $known->fetchColumn()) {
        $new = $db->prepare('SELECT COUNT(*) FROM installs WHERE first_seen = ?');
        $new->execute([$today]);
        if ((int) $new->fetchColumn() >= STATS_NEW_PER_DAY) {
            $db->exec('ROLLBACK');
            stats_json(429, ['error' => 'Try again tomorrow']);
        }
    }

    $save = $db->prepare('INSERT INTO installs (id, first_seen, last_seen, version, php, database, language, country, currency, plugins, clients, services, servers)
        VALUES (:id, :today, :today, :version, :php, :database, :language, :country, :currency, :plugins, :clients, :services, :servers)
        ON CONFLICT(id) DO UPDATE SET last_seen = :today, version = :version, php = :php, database = :database, language = :language,
            country = :country, currency = :currency, plugins = :plugins, clients = :clients, services = :services, servers = :servers');
    $save->execute(['today' => $today] + $data);

    $prune = $db->prepare('DELETE FROM installs WHERE last_seen < ?');
    $prune->execute([gmdate('Y-m-d', strtotime('-'.STATS_KEEP_DAYS.' days'))]);

    $db->exec('COMMIT');
} catch (Throwable) {
    stats_json(503, ['error' => 'Not stored, try again later']);
}

@unlink(stats_dir().'/summary.json'); // the public totals are worked out again on the next visit

stats_json(200, ['ok' => true]);
