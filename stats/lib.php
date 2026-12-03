<?php
/**
 * GaiaCP usage statistics: shared by ping.php (receives one install's weekly numbers) and summary.php (the public
 * totals). What an install sends is App\Support\UsageStatistics::payload() in the GaiaCP repository: a random ID,
 * versions, language, country, currency, the bundled plugins that are on and counts as ranges. No IP address is
 * stored, and nothing here writes one to a log.
 *
 * The data lives in an SQLite file outside the website's folder: GAIACP_STATS_DIR, or the folder "gaiacp-stats" next
 * to the site's folder (on Plesk: /var/www/vhosts/gaiacp.digital/gaiacp-stats beside httpdocs).
 */

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const STATS_ACTIVE_DAYS = 30;    // an install counts as active when it sent in the last 30 days
const STATS_KEEP_DAYS = 90;      // rows silent for longer are deleted
const STATS_MIN_GROUP = 5;       // a value shared by fewer installs is shown as "Other"
const STATS_NEW_PER_DAY = 500;   // new IDs accepted per day, so a flood of made-up installs can't take over the page
const STATS_RANGES = ['0', '1-10', '11-50', '51-200', '201-1000', '1000+'];

function stats_dir(): string
{
    $dir = getenv('GAIACP_STATS_DIR') ?: dirname(__DIR__, 2).'/gaiacp-stats';

    if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
        throw new RuntimeException('The statistics folder cannot be created.');
    }

    return $dir;
}

function stats_db(): PDO
{
    $db = new PDO('sqlite:'.stats_dir().'/stats.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('CREATE TABLE IF NOT EXISTS installs (
        id TEXT PRIMARY KEY,
        first_seen TEXT NOT NULL,
        last_seen TEXT NOT NULL,
        version TEXT NOT NULL,
        php TEXT NOT NULL,
        database TEXT NOT NULL,
        language TEXT NOT NULL,
        country TEXT,
        currency TEXT NOT NULL,
        plugins TEXT NOT NULL,
        clients TEXT NOT NULL,
        services TEXT NOT NULL,
        servers TEXT NOT NULL
    )');

    return $db;
}

/**
 * The sent numbers, checked field by field; null when anything is not what GaiaCP sends.
 *
 * @return array<string, string|null>|null
 */
function stats_clean(mixed $data): ?array
{
    if (! is_array($data)) {
        return null;
    }

    $patterns = [
        'id' => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
        'version' => '/^\d{1,3}\.\d{1,3}\.\d{1,3}(-[0-9A-Za-z.]{1,20})?$/',
        'php' => '/^\d{1,2}\.\d{1,2}$/',
        'database' => '/^(sqlite|mysql|mariadb|pgsql|sqlsrv)( \d{1,3}\.\d{1,3})?$/',
        'language' => '/^[a-z]{2,3}(_[A-Z]{2})?$/',
        'currency' => '/^[A-Z]{3}$/',
    ];

    $clean = [];
    foreach ($patterns as $field => $pattern) {
        if (! is_string($data[$field] ?? null) || ! preg_match($pattern, $data[$field])) {
            return null;
        }
        $clean[$field] = $data[$field];
    }

    $country = $data['country'] ?? null;
    if ($country !== null && (! is_string($country) || ! preg_match('/^[A-Z]{2}$/', $country))) {
        return null;
    }
    $clean['country'] = $country;

    foreach (['clients', 'services', 'servers'] as $field) {
        if (! in_array($data[$field] ?? null, STATS_RANGES, true)) {
            return null;
        }
        $clean[$field] = $data[$field];
    }

    $plugins = $data['plugins'] ?? null;
    if (! is_array($plugins) || count($plugins) > 100) {
        return null;
    }
    foreach ($plugins as $plugin) {
        if (! is_string($plugin) || ! preg_match('/^[a-z0-9_-]{1,40}$/', $plugin)) {
            return null;
        }
    }
    $plugins = array_values(array_unique($plugins));
    sort($plugins);
    $clean['plugins'] = json_encode($plugins);

    return $clean;
}

function stats_json(int $status, array $body, int $cacheSeconds = 0): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: '.($cacheSeconds > 0 ? 'public, max-age='.$cacheSeconds : 'no-store'));
    header('X-Robots-Tag: noindex');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
