<?php
/**
 * Vercel entry point (community runtime vercel-php). Every request that is not a static asset lands here.
 *  - Sessions are kept in PostgreSQL: serverless instances do not share /tmp, so file sessions would log people out.
 *  - DEMO_MODE=1 turns off backup download / upload / restore (restore runs SQL from the uploaded file).
 *  - INSTALL_KEY: while the database is still empty, the web installer only accepts a POST carrying ?key=<INSTALL_KEY>.
 *  - Item pictures (/item-image/{id}?v=...) are answered here straight from the database, without a session, and marked
 *    cacheable for a year: the URL changes whenever the picture changes, so Vercel's CDN and the browser keep them.
 * Then the normal front controller (public/index.php) runs unchanged.
 */
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/public/index.php';
$env = fn (string $k) => ($v = getenv($k)) === false || $v === '' ? null : $v;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($env('DEMO_MODE') === '1' && preg_match('#^/admin/backup/.#', $path . ($method === 'POST' ? '/x' : ''))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Backup and restore are turned off in this demo.";
    return;
}
if ($method === 'POST' && $path === '/install' && ($key = $env('INSTALL_KEY')) !== null && !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Installation needs the install key.";
    return;
}

/** One persistent connection for the session handler and the picture fast path. */
function demo_pdo(string $url): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $p = parse_url($url);
    parse_str($p['query'] ?? '', $q);
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $p['host'], $p['port'] ?? 5432, ltrim($p['path'] ?? '/postgres', '/'), $q['sslmode'] ?? 'require');
    return $pdo = new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_PERSISTENT => true,
    ]);
}

$dbUrl = $env('DATABASE_URL') ?? $env('POSTGRES_URL');

// Item pictures: no session, no app bootstrap, cacheable on the CDN
if ($dbUrl && $method === 'GET' && preg_match('#^/item-image/(\d+)$#', $path, $m)) {
    $st = demo_pdo($dbUrl)->prepare('SELECT mime, data FROM item_images WHERE item_id = ?');
    $st->execute([(int) $m[1]]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { http_response_code(404); header('Cache-Control: no-store'); return; }
    $bytes = base64_decode($row['data']);
    header('Content-Type: ' . $row['mime']);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header(isset($_GET['v']) ? 'Cache-Control: public, max-age=31536000, s-maxage=31536000, immutable' : 'Cache-Control: public, max-age=300, s-maxage=300');
    echo $bytes;
    return;
}

/** Database-backed PHP sessions (table demo_sessions, created on first use). */
final class PgSessionHandler implements SessionHandlerInterface
{
    private ?PDO $pdo = null;

    public function __construct(private string $url) {}

    private function pdo(): PDO
    {
        if ($this->pdo) return $this->pdo;
        $this->pdo = demo_pdo($this->url);
        static $ready = false;
        if (!$ready) {
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS public.demo_sessions (id VARCHAR(128) PRIMARY KEY, data TEXT NOT NULL, updated_at TIMESTAMPTZ NOT NULL DEFAULT now())');
            $ready = true;
        }
        return $this->pdo;
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $st = $this->pdo()->prepare('SELECT data FROM public.demo_sessions WHERE id = ?');
        $st->execute([$id]);
        $v = $st->fetchColumn();
        return $v === false ? '' : (string) $v;
    }

    public function write(string $id, string $data): bool
    {
        $st = $this->pdo()->prepare('INSERT INTO public.demo_sessions (id, data, updated_at) VALUES (?, ?, now())
            ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, updated_at = now()');
        return $st->execute([$id, $data]);
    }

    public function destroy(string $id): bool
    {
        return $this->pdo()->prepare('DELETE FROM public.demo_sessions WHERE id = ?')->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = $this->pdo()->prepare("DELETE FROM public.demo_sessions WHERE updated_at < now() - (? || ' seconds')::interval");
        $st->execute([(string) $max_lifetime]);
        return $st->rowCount();
    }
}

if ($url = $dbUrl) {
    ini_set('session.gc_maxlifetime', '43200');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '200');
    ini_set('session.use_strict_mode', '0');
    session_set_save_handler(new PgSessionHandler($url), true);
}

require dirname(__DIR__) . '/public/index.php';
