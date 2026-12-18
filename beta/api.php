<?php
// Nemokamas maistas Lietuvoje — BETA ratings API
// Data lives OUTSIDE public_html (domains/<domain>/nml-data), never in the repository.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$DATA = getenv('NML_DATA') ?: dirname(__DIR__, 3) . '/nml-data';
if (!is_dir($DATA) && !@mkdir($DATA, 0700, true)) fail('Serverio klaida (duomenų aplankas)', 500);

const WINDOW = 48 * 3600;          // one vote per phone per place every 48 h
const ALERT_DOWNS = 5;             // 5 👎 within 48 h -> alert
const STRIKE_WINDOW = 30 * 86400;  // second alert within 30 days -> suggest hiding
const SPONSOR_UP = 100, SPONSOR_PCT = 80;
const BAD = ['kurv','bybi','pyz','pyd','šūd','šik','blet','bled','blia','nachui','nahui','nachuj','ebat','suka ','debil','idiot','fuck','shit','bitch','kalė','gaidys','pidar'];

function fail(string $m, int $code = 400): void { http_response_code($code); echo json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE); exit; }
function out(array $d): void { echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE); exit; }

$db = new PDO('sqlite:' . $DATA . '/ratings.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=3000;');
$db->exec('CREATE TABLE IF NOT EXISTS votes(id INTEGER PRIMARY KEY, place TEXT, up INTEGER, device TEXT, ts INTEGER);
CREATE INDEX IF NOT EXISTS v_place ON votes(place, ts);
CREATE TABLE IF NOT EXISTS comments(id INTEGER PRIMARY KEY, place TEXT, up INTEGER, text TEXT, status TEXT, why TEXT, likes INTEGER DEFAULT 0, ts INTEGER);
CREATE INDEX IF NOT EXISTS c_place ON comments(place, status);
CREATE TABLE IF NOT EXISTS likes(comment INTEGER, device TEXT, PRIMARY KEY(comment, device));
CREATE TABLE IF NOT EXISTS state(place TEXT PRIMARY KEY, hidden INTEGER DEFAULT 0, alert INTEGER DEFAULT 0, checked INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS strikes(place TEXT, ts INTEGER);
CREATE TABLE IF NOT EXISTS hits(k TEXT, ts INTEGER);
CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY, place TEXT, name TEXT, town TEXT, kind TEXT, text TEXT, lang TEXT, status TEXT, ts INTEGER);
CREATE TABLE IF NOT EXISTS visits(day TEXT PRIMARY KEY, n INTEGER);');

$places = json_decode((string)file_get_contents(__DIR__ . '/places.json'), true) ?: [];
$byId = [];
foreach ($places as $p) $byId[$p['id']] = $p;

$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$q = fn(string $k, $d = null) => $in[$k] ?? $_GET[$k] ?? $d;
$action = (string)$q('action', '');
$now = time();

function iphash(): string { return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|nml'), 0, 16); }
function throttle(PDO $db, string $k, int $max, int $sec): void {
  $t = time();
  $db->prepare('DELETE FROM hits WHERE ts < ?')->execute([$t - 86400]);
  $s = $db->prepare('SELECT COUNT(*) FROM hits WHERE k = ? AND ts > ?'); $s->execute([$k, $t - $sec]);
  if ((int)$s->fetchColumn() >= $max) fail('Per daug bandymų. Pabandykite vėliau.', 429);
  $db->prepare('INSERT INTO hits VALUES(?, ?)')->execute([$k, $t]);
}
function device($v): string { $v = (string)$v; if (!preg_match('/^[a-zA-Z0-9-]{16,64}$/', $v)) fail('Neteisingas įrenginys'); return $v; }
function place(array $byId, $id): string { $id = (string)$id; if (!isset($byId[$id])) fail('Vieta nerasta', 404); return $id; }
function flag(string $x): string {
  $s = ' ' . mb_strtolower($x) . ' ';
  foreach (BAD as $w) if (str_contains($s, $w)) return 'Keiksmažodis';
  if (preg_match('~https?:|www\.|\.(lt|com|net|org|ru)\b~u', $s)) return 'Nuoroda';
  if (preg_match('~(\+?\d[\s-]?){7,}~', $s)) return 'Telefono numeris';
  if (preg_match('~\S+@\S+\.\S+~', $s)) return 'El. paštas';
  return '';
}
function st(PDO $db, string $p): array {
  $s = $db->prepare('SELECT * FROM state WHERE place = ?'); $s->execute([$p]);
  return $s->fetch() ?: ['place' => $p, 'hidden' => 0, 'alert' => 0, 'checked' => 0];
}
function saveSt(PDO $db, array $s): void {
  $db->prepare('INSERT INTO state(place, hidden, alert, checked) VALUES(?,?,?,?) ON CONFLICT(place) DO UPDATE SET hidden=excluded.hidden, alert=excluded.alert, checked=excluded.checked')
     ->execute([$s['place'], (int)$s['hidden'], (int)$s['alert'], (int)$s['checked']]);
}
function stats(PDO $db, string $p): array {
  global $now;
  $s = $db->prepare('SELECT SUM(up=1) u, SUM(up=0) d FROM votes WHERE place = ?'); $s->execute([$p]); $r = $s->fetch();
  $u = (int)$r['u']; $d = (int)$r['d']; $tot = $u + $d;
  $state = st($db, $p);
  $s = $db->prepare('SELECT COUNT(*) FROM votes WHERE place = ? AND up = 0 AND ts > ?'); $s->execute([$p, max($now - WINDOW, (int)$state['checked'])]);
  $d48 = (int)$s->fetchColumn();
  $s = $db->prepare('SELECT COUNT(*) FROM strikes WHERE place = ? AND ts > ?'); $s->execute([$p, $now - STRIKE_WINDOW]);
  $strikes = (int)$s->fetchColumn();
  $pct = $tot ? (int)round(100 * $u / $tot) : 0;
  $status = $state['hidden'] ? 'hidden' : ($state['alert'] && $strikes >= 2 ? 'red' : ($state['alert'] ? 'alert' : ($u >= SPONSOR_UP && $pct >= SPONSOR_PCT ? 'sponsor' : 'ok')));
  return ['up' => $u, 'down' => $d, 'pct' => $pct, 'd48' => $d48, 'strikes' => $strikes, 'alert' => (bool)$state['alert'], 'hidden' => (bool)$state['hidden'], 'status' => $status];
}
function checkAlert(PDO $db, string $p): void {
  $state = st($db, $p);
  if ($state['alert']) return;
  if (stats($db, $p)['d48'] >= ALERT_DOWNS) {
    $state['alert'] = 1; saveSt($db, $state);
    $db->prepare('INSERT INTO strikes VALUES(?, ?)')->execute([$p, time()]);
  }
}
function pubComments(PDO $db, string $p, string $dev = ''): array {
  $s = $db->prepare("SELECT c.id, c.up, c.text, c.likes, c.ts, (SELECT COUNT(*) FROM likes l WHERE l.comment = c.id AND l.device = ?) me FROM comments c WHERE c.place = ? AND c.status = 'pub' ORDER BY c.likes DESC, c.ts DESC LIMIT 50");
  $s->execute([$dev, $p]);
  return array_map(fn($c) => ['id' => (int)$c['id'], 'up' => (bool)$c['up'], 'text' => $c['text'], 'likes' => (int)$c['likes'], 'ts' => (int)$c['ts'], 'me' => (bool)$c['me']], $s->fetchAll());
}

// ---------- admin session ----------
function admin(): void {
  global $DATA;
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('nml_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
  }
}
function needAdmin(): void {
  admin();
  if (empty($_SESSION['nml_admin'])) fail('Reikia prisijungti', 401);
  $tok = $_SERVER['HTTP_X_NML_TOKEN'] ?? '';
  if (!hash_equals($_SESSION['nml_tok'] ?? '', $tok)) fail('Neteisingas raktas', 403);
}
$AUTH = $DATA . '/admin.json';

// The main app runs on other hosts too (github.io, offline copy), so these two public actions allow any origin. No cookies are used.
const KINDS = ['r1' => 'Uždaryta / nebeveikia', 'r2' => 'Neteisingas darbo laikas', 'r3' => 'Neteisingas adresas', 'r4' => 'Neteisingas telefonas', 'r5' => 'Kita'];
if (in_array($action, ['report', 'visit'], true) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
  header('Access-Control-Allow-Origin: *');
  header('Access-Control-Allow-Methods: POST, OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type');
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
}
function clean($v, int $max): string { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max); }

switch ($action) {
  // ---------- public ----------
  case 'summary':
    $res = [];
    foreach ($places as $p) { $s = stats($db, $p['id']); $res[$p['id']] = ['up' => $s['up'], 'down' => $s['down'], 'pct' => $s['pct'], 'alert' => $s['alert'], 'hidden' => $s['hidden']]; }
    out(['places' => $res]);

  case 'place':
    $p = place($byId, $q('id')); $dev = device($q('device'));
    $s = stats($db, $p);
    $m = $db->prepare('SELECT ts, up FROM votes WHERE place = ? AND device = ? ORDER BY ts DESC LIMIT 1'); $m->execute([$p, $dev]); $mine = $m->fetch();
    $wait = $mine ? max(0, (int)$mine['ts'] + WINDOW - $now) : 0;
    out(['place' => $byId[$p], 'up' => $s['up'], 'down' => $s['down'], 'pct' => $s['pct'], 'alert' => $s['alert'], 'hidden' => $s['hidden'],
         'my' => $wait ? ['up' => (bool)$mine['up'], 'wait' => $wait] : null, 'comments' => pubComments($db, $p, $dev)]);

  case 'vote':
    $p = place($byId, $q('place')); $dev = device($q('device'));
    throttle($db, 'v' . iphash(), 30, 3600);
    $m = $db->prepare('SELECT MAX(ts) FROM votes WHERE place = ? AND device = ?'); $m->execute([$p, $dev]);
    $last = (int)$m->fetchColumn();
    if ($last && $now - $last < WINDOW) fail('Jau įvertinote. Vėl galėsite po ' . (int)ceil(($last + WINDOW - $now) / 3600) . ' val.', 409);
    $up = (bool)$q('up', false);
    $db->prepare('INSERT INTO votes(place, up, device, ts) VALUES(?,?,?,?)')->execute([$p, $up ? 1 : 0, $dev, $now]);
    checkAlert($db, $p);
    out(['wait' => WINDOW]);

  case 'comment':
    $p = place($byId, $q('place')); $dev = device($q('device'));
    throttle($db, 'c' . iphash(), 10, 3600);
    $m = $db->prepare('SELECT up, ts FROM votes WHERE place = ? AND device = ? ORDER BY ts DESC LIMIT 1'); $m->execute([$p, $dev]); $v = $m->fetch();
    if (!$v || $now - (int)$v['ts'] > 3600) fail('Pirmiausia įvertinkite vietą.', 409);
    $text = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$q('text', '')));
    if ($text === '') fail('Parašykite komentarą.');
    if (mb_strlen($text) > 200) fail('Komentaras per ilgas (iki 200 simbolių).');
    $why = flag($text);
    $db->prepare('INSERT INTO comments(place, up, text, status, why, ts) VALUES(?,?,?,?,?,?)')->execute([$p, (int)$v['up'], $text, $why ? 'held' : 'pub', $why, $now]);
    out(['held' => (bool)$why]);

  case 'like':
    $dev = device($q('device')); $c = (int)$q('comment', 0);
    throttle($db, 'l' . iphash(), 60, 3600);
    $s = $db->prepare("SELECT id FROM comments WHERE id = ? AND status = 'pub'"); $s->execute([$c]);
    if (!$s->fetch()) fail('Komentaras nerastas', 404);
    $s = $db->prepare('DELETE FROM likes WHERE comment = ? AND device = ?'); $s->execute([$c, $dev]);
    $liked = false;
    if (!$s->rowCount()) { $db->prepare('INSERT INTO likes VALUES(?, ?)')->execute([$c, $dev]); $liked = true; }
    $db->prepare('UPDATE comments SET likes = (SELECT COUNT(*) FROM likes WHERE comment = ?) WHERE id = ?')->execute([$c, $c]);
    out(['liked' => $liked]);

  case 'report':
    throttle($db, 'r' . iphash(), 10, 3600);
    $name = clean($q('name', ''), 160); $addr = clean($q('address', ''), 160); $town = clean($q('town', ''), 60);
    if ($name === '') fail('Nėra vietos');
    $kind = (string)$q('kind', 'r5'); if (!isset(KINDS[$kind])) $kind = 'r5';
    $lang = preg_match('/^(lt|en|ru|uk)$/', (string)$q('lang', '')) ? (string)$q('lang') : 'lt';
    $id = substr(sha1($name . '|' . $addr . '|' . $town), 0, 10);
    $db->prepare("INSERT INTO reports(place, name, town, kind, text, lang, status, ts) VALUES(?,?,?,?,?,?,'open',?)")
       ->execute([isset($byId[$id]) ? $id : '', $name . ($addr !== '' ? ', ' . $addr : ''), $town, $kind, clean($q('text', ''), 400), $lang, $now]);
    out([]);

  case 'visit':
    // One count per phone per day (the app remembers the day itself). Nothing about the visitor is stored.
    throttle($db, 'n' . iphash(), 20, 3600);
    $db->prepare('INSERT INTO visits(day, n) VALUES(?, 1) ON CONFLICT(day) DO UPDATE SET n = n + 1')->execute([gmdate('Y-m-d')]);
    out([]);

  // ---------- admin ----------
  case 'auth':
    admin();
    out(['setup' => !is_file($AUTH), 'logged' => !empty($_SESSION['nml_admin']), 'token' => !empty($_SESSION['nml_admin']) ? ($_SESSION['nml_tok'] ?? '') : '']);

  case 'setup':
    admin();
    if (is_file($AUTH)) fail('Slaptažodis jau nustatytas', 409);
    $pw = (string)$q('password', '');
    if (mb_strlen($pw) < 10) fail('Slaptažodis turi būti bent 10 simbolių.');
    file_put_contents($AUTH, json_encode(['hash' => password_hash($pw, PASSWORD_DEFAULT)]), LOCK_EX);
    @chmod($AUTH, 0600);
    session_regenerate_id(true);
    $_SESSION['nml_admin'] = 1; $_SESSION['nml_tok'] = bin2hex(random_bytes(16));
    out(['token' => $_SESSION['nml_tok']]);

  case 'login':
    admin();
    throttle($db, 'a' . iphash(), 5, 900);
    $a = is_file($AUTH) ? json_decode((string)file_get_contents($AUTH), true) : null;
    if (!$a || !password_verify((string)$q('password', ''), $a['hash'])) fail('Neteisingas slaptažodis', 401);
    session_regenerate_id(true);
    $_SESSION['nml_admin'] = 1; $_SESSION['nml_tok'] = bin2hex(random_bytes(16));
    out(['token' => $_SESSION['nml_tok']]);

  case 'logout':
    admin(); $_SESSION = []; session_destroy(); out([]);

  case 'adm_overview':
    needAdmin();
    $held = [];
    foreach ($db->query("SELECT place, COUNT(*) n FROM comments WHERE status = 'held' GROUP BY place") as $r) $held[$r['place']] = (int)$r['n'];
    $res = [];
    foreach ($places as $p) $res[] = $p + stats($db, $p['id']) + ['held' => $held[$p['id']] ?? 0];
    $vis = []; foreach ($db->query("SELECT day, n FROM visits WHERE day >= '" . gmdate('Y-m-d', $now - 29 * 86400) . "' ORDER BY day") as $r) $vis[$r['day']] = (int)$r['n'];
    $sum = fn(int $d) => array_sum(array_filter($vis, fn($k) => $k >= gmdate('Y-m-d', $now - ($d - 1) * 86400), ARRAY_FILTER_USE_KEY));
    $total = (int)$db->query('SELECT COALESCE(SUM(n), 0) FROM visits')->fetchColumn();
    $reps = array_map(fn($r) => $r + ['kindText' => KINDS[$r['kind']] ?? $r['kind']], $db->query("SELECT id, place, name, town, kind, text, lang, ts FROM reports WHERE status = 'open' ORDER BY ts DESC LIMIT 100")->fetchAll());
    out(['visits' => ['today' => $vis[gmdate('Y-m-d')] ?? 0, 'd7' => $sum(7), 'd30' => $sum(30), 'total' => $total, 'days' => $vis], 'reports' => $reps,
         'places' => $res, 'rules' => ['alert' => ALERT_DOWNS, 'sponsorUp' => SPONSOR_UP, 'sponsorPct' => SPONSOR_PCT]]);

  case 'adm_place':
    needAdmin(); $p = place($byId, $q('id'));
    $s = $db->prepare("SELECT id, up, text, why, ts FROM comments WHERE place = ? AND status = 'held' ORDER BY ts DESC"); $s->execute([$p]);
    out(['place' => $byId[$p] + stats($db, $p), 'held' => $s->fetchAll(), 'pub' => pubComments($db, $p)]);

  case 'adm_do':
    needAdmin(); $p = place($byId, $q('place')); $state = st($db, $p);
    switch ((string)$q('do')) {
      case 'checked': $state['alert'] = 0; $state['hidden'] = 0; $state['checked'] = $now; break;
      case 'hide': $state['hidden'] = 1; break;
      case 'show': $state['hidden'] = 0; $state['alert'] = 0; $state['checked'] = $now; break;
      default: fail('Nežinomas veiksmas');
    }
    saveSt($db, $state); out([]);

  case 'adm_comment':
    needAdmin(); $id = (int)$q('id', 0);
    $do = (string)$q('do');
    if ($do === 'approve') $db->prepare("UPDATE comments SET status = 'pub' WHERE id = ?")->execute([$id]);
    elseif ($do === 'delete') $db->prepare("UPDATE comments SET status = 'del' WHERE id = ?")->execute([$id]);
    else fail('Nežinomas veiksmas');
    out([]);

  case 'adm_report':
    needAdmin(); $id = (int)$q('id', 0);
    $do = (string)$q('do');
    if ($do === 'done') $db->prepare("UPDATE reports SET status = 'done' WHERE id = ?")->execute([$id]);
    elseif ($do === 'delete') $db->prepare("DELETE FROM reports WHERE id = ?")->execute([$id]);
    else fail('Nežinomas veiksmas');
    out([]);

  default:
    fail('Nežinomas veiksmas', 404);
}
