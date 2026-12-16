<?php
/*
 * Rinnova · Gestione lavorazioni — API PHP + MySQL
 * Un solo file: tutte le chiamate passano da api.php?a=<azione>
 * Requisiti: PHP 7.4+ (consigliato 8.x) con PDO MySQL; GD facoltativo (ridimensiona le foto).
 */
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

if (!is_file(__DIR__ . '/config.php')) fail('Manca config.php: copia config.esempio.php in config.php e inserisci i dati del database.', 500);
$CFG = require __DIR__ . '/config.php';
const MAX_FOTO = 3;
const COLS = ['lavanderie', 'listini', 'pezzi', 'utenti'];

/* ---------------- utilità ---------------- */
function out($d, int $code = 200): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): void { out(['errore' => $msg], $code); }
function now(): string { $t = microtime(true); return gmdate('Y-m-d H:i:s', (int)$t) . sprintf('.%03d', (int)(($t - floor($t)) * 1000)); }
function nid(): string { return base_convert((string)(int)(microtime(true) * 1000), 10, 36) . bin2hex(random_bytes(4)); }
function str($v, int $max = 255): ?string { if ($v === null) return null; $s = trim((string)$v); return $s === '' ? null : mb_substr($s, 0, $max); }
function sdate($v): ?string { $s = trim((string)($v ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null; }
function money($v): float { return round((float)str_replace(',', '.', (string)($v ?? 0)), 2); }
function boolv($v, bool $def = true): int { if ($v === null) return $def ? 1 : 0; return ($v === false || $v === 0 || $v === '0' || $v === 'false') ? 0 : 1; }
function isoz(?string $dt): ?string { return $dt ? str_replace(' ', 'T', $dt) . 'Z' : null; }
function body(): array {
  static $b = null;
  if ($b === null) { $raw = file_get_contents('php://input'); $b = json_decode($raw ?: '[]', true); if (!is_array($b)) $b = []; }
  return $b;
}

function db(): PDO {
  static $pdo = null; global $CFG;
  if ($pdo) return $pdo;
  try {
    $pdo = new PDO('mysql:host=' . $CFG['db_host'] . ';dbname=' . $CFG['db_name'] . ';charset=utf8mb4', $CFG['db_user'], $CFG['db_pass'], [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
  } catch (Throwable $e) { fail('Connessione al database non riuscita: controlla config.php.', 500); }
  return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }

function imp_get(string $k) { $r = one('SELECT valore FROM impostazioni WHERE chiave=?', [$k]); return $r ? json_decode($r['valore'], true) : null; }
function imp_set(string $k, $v): void { q('INSERT INTO impostazioni (chiave,valore,aggiornato_il) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valore=VALUES(valore), aggiornato_il=VALUES(aggiornato_il)', [$k, json_encode($v, JSON_UNESCAPED_UNICODE), now()]); }
function segreto(): string { $s = imp_get('_segreto'); if (!$s) { $s = bin2hex(random_bytes(32)); imp_set('_segreto', $s); } return $s; }
function gone(string $t, string $id): void { q('INSERT INTO eliminati (tabella,rif_id,quando) VALUES (?,?,?)', [$t, $id, now()]); }

/* ---------------- accesso (cookie firmato, niente sessioni sul server) ---------------- */
function https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function cookie_set(string $val, int $exp): void {
  setcookie('rinnova_auth', $val, ['expires' => $exp, 'path' => '/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
}
function firma(array $u, int $exp): string { return hash_hmac('sha256', $u['id'] . '|' . $exp . '|' . $u['pw_hash'], segreto()); }
function login_user(array $u, bool $ricorda): void {
  global $CFG;
  $exp = time() + ($ricorda ? 86400 * (int)($CFG['ricordami_giorni'] ?? 30) : 43200);
  cookie_set($u['id'] . '.' . $exp . '.' . firma($u, $exp), $ricorda ? $exp : 0);
}
function utente(): ?array {
  static $me = false;
  if ($me !== false) return $me;
  $me = null;
  $c = $_COOKIE['rinnova_auth'] ?? '';
  $p = explode('.', $c);
  if (count($p) !== 3 || (int)$p[1] < time()) return null;
  $u = one('SELECT * FROM utenti WHERE id=? AND attivo=1', [$p[0]]);
  if ($u && hash_equals(firma($u, (int)$p[1]), $p[2])) $me = $u;
  return $me;
}
function serve_login(): array { $u = utente(); if (!$u) fail('Accesso richiesto', 401); return $u; }
function serve_admin(): array { $u = serve_login(); if ($u['ruolo'] !== 'admin') fail('Operazione riservata all\'amministratore', 403); return $u; }

/* ---------------- conversione righe <-> oggetti dell'app ---------------- */
function o_utente(array $r): array { return ['id' => $r['id'], 'nome' => $r['nome'], 'email' => $r['email'], 'ruolo' => $r['ruolo'], 'attivo' => (bool)$r['attivo'], 'creato_il' => isoz($r['creato_il']), 'aggiornato_il' => isoz($r['aggiornato_il'])]; }
function o_lav(array $r): array {
  return ['id' => $r['id'], 'nome' => $r['nome'], 'referente' => $r['referente'] ?? '', 'telefono' => $r['telefono'] ?? '', 'email' => $r['email'] ?? '', 'piva' => $r['piva'] ?? '',
    'indirizzo' => $r['indirizzo'] ?? '', 'note' => $r['note'] ?? '', 'listino_id' => $r['listino_id'], 'attiva' => (bool)$r['attiva'], 'creato_il' => isoz($r['creato_il']), 'aggiornato_il' => isoz($r['aggiornato_il'])];
}
function o_listini(array $rows): array {
  if (!$rows) return [];
  $ids = array_column($rows, 'id');
  $in = implode(',', array_fill(0, count($ids), '?'));
  $voci = [];
  foreach (q("SELECT * FROM listino_voci WHERE listino_id IN ($in) ORDER BY ordine", $ids) as $v)
    $voci[$v['listino_id']][] = ['id' => $v['id'], 'categoria' => $v['categoria'] ?? 'Generale', 'nome' => $v['nome'], 'prezzo' => (float)$v['prezzo']];
  return array_map(function ($r) use ($voci) {
    return ['id' => $r['id'], 'nome' => $r['nome'], 'predefinito' => (bool)$r['predefinito'], 'note' => $r['note'] ?? '', 'voci' => $voci[$r['id']] ?? [], 'creato_il' => isoz($r['creato_il']), 'aggiornato_il' => isoz($r['aggiornato_il'])];
  }, $rows);
}
function o_pezzi(array $rows): array {
  if (!$rows) return [];
  $ids = array_column($rows, 'id');
  $in = implode(',', array_fill(0, count($ids), '?'));
  $foto = [];
  foreach (q("SELECT id,pezzo_id,fase,creato_il FROM pezzo_foto WHERE pezzo_id IN ($in) ORDER BY creato_il", $ids) as $f)
    $foto[$f['pezzo_id']][$f['fase']][] = ['id' => $f['id'], 't' => isoz($f['creato_il'])];
  return array_map(function ($r) use ($foto) {
    $tot = (float)$r['totale'];
    return ['id' => $r['id'], 'codice' => $r['codice'], 'id_lav' => $r['id_lav'] ?? '', 'colore_biglietto' => $r['colore_biglietto'] ?? '', 'lavanderia_id' => $r['lavanderia_id'],
      'listino_id' => $r['listino_id'], 'voce_id' => $r['voce_id'], 'tipo' => $r['tipo'] ?? '', 'descrizione' => $r['descrizione'] ?? '', 'marca' => $r['marca'] ?? '', 'colore' => $r['colore'] ?? '',
      'lavorazioni' => [['voce_id' => $r['voce_id'], 'nome' => $r['tipo'] ?? '', 'prezzo' => $tot]], 'totale' => $tot, 'stato' => $r['stato'],
      'data_ingresso' => $r['data_ingresso'], 'data_prevista' => $r['data_prevista'], 'data_pronto' => $r['data_pronto'], 'data_consegna' => $r['data_consegna'],
      'note' => $r['note'] ?? '', 'archiviato' => (bool)$r['archiviato'], 'archiviato_il' => isoz($r['archiviato_il']), 'creato_da' => $r['creato_da'],
      'foto_prima' => $foto[$r['id']]['prima'] ?? [], 'foto_dopo' => $foto[$r['id']]['dopo'] ?? [], 'creato_il' => isoz($r['creato_il']), 'aggiornato_il' => isoz($r['aggiornato_il'])];
  }, $rows);
}
function leggi(string $c, string $where = '1', array $p = []): array {
  switch ($c) {
    case 'lavanderie': return array_map('o_lav', q("SELECT * FROM lavanderie WHERE $where", $p)->fetchAll());
    case 'listini': return o_listini(q("SELECT * FROM listini WHERE $where", $p)->fetchAll());
    case 'pezzi': return o_pezzi(q("SELECT * FROM pezzi WHERE $where", $p)->fetchAll());
    case 'utenti': return array_map('o_utente', q("SELECT * FROM utenti WHERE $where", $p)->fetchAll());
  }
  return [];
}
function leggi_uno(string $c, string $id): ?array { $r = leggi($c, 'id=?', [$id]); return $r[0] ?? null; }
function contatori(): array { $o = []; foreach (q('SELECT anno,ultimo FROM contatori') as $r) $o[$r['anno']] = (int)$r['ultimo']; $a = imp_get('anno_attivo'); if ($a) $o['anno_attivo'] = (int)$a; return $o; }
function impostazioni_pubbliche(): array { $o = []; foreach (q("SELECT chiave,valore FROM impostazioni WHERE chiave NOT LIKE '\\_%' AND chiave<>'anno_attivo'") as $r) $o[$r['chiave']] = json_decode($r['valore'], true); return $o; }

/* ---------------- foto ---------------- */
function foto_dir(): string { global $CFG; $d = rtrim($CFG['foto_dir'] ?? (__DIR__ . '/dati/foto'), '/'); if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }
function foto_elimina(array $ids): void {
  if (!$ids) return;
  $in = implode(',', array_fill(0, count($ids), '?'));
  foreach (q("SELECT file FROM pezzo_foto WHERE id IN ($in)", $ids) as $f) { $p = foto_dir() . '/' . basename($f['file']); if (is_file($p)) @unlink($p); }
  q("DELETE FROM pezzo_foto WHERE id IN ($in)", $ids);
}

/* ---------------- codici pezzi ---------------- */
// Una sola volta: il biglietto "Rosso" diventa "Rosa" (impostazioni e pezzi già registrati)
function migra_rosa(): void {
  if (imp_get('_migr_rosa')) return;
  $cs = imp_get('colori_biglietto');
  if (is_array($cs)) {
    $cambiato = false;
    foreach ($cs as &$c) if (strcasecmp((string)($c['nome'] ?? ''), 'Rosso') === 0) { $c = ['nome' => 'Rosa', 'hex' => '#f48fb1']; $cambiato = true; }
    unset($c);
    if ($cambiato) imp_set('colori_biglietto', $cs);
  }
  q("UPDATE pezzi SET colore_biglietto='Rosa', aggiornato_il=? WHERE colore_biglietto='Rosso'", [now()]);
  imp_set('_migr_rosa', 1);
}
function anno_attivo(): int { return max((int)gmdate('Y'), (int)(imp_get('anno_attivo') ?? 0)); }
function nuovo_codice(): string {
  // chiamare dentro una transazione
  $yy = substr((string)anno_attivo(), 2);
  q('INSERT IGNORE INTO contatori (anno,ultimo) VALUES (?,0)', [$yy]);
  $n = (int)one('SELECT ultimo FROM contatori WHERE anno=? FOR UPDATE', [$yy])['ultimo'];
  foreach (q('SELECT codice FROM pezzi WHERE codice LIKE ?', [$yy . '-%']) as $r) { $x = (int)substr($r['codice'], 3); if ($x > $n) $n = $x; }
  $n++;
  q('UPDATE contatori SET ultimo=? WHERE anno=?', [$n, $yy]);
  return $yy . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}
function allinea_contatore(string $codice): void {
  if (!preg_match('/^(\d{2})-(\d+)$/', $codice, $m)) return;
  q('INSERT INTO contatori (anno,ultimo) VALUES (?,?) ON DUPLICATE KEY UPDATE ultimo=GREATEST(ultimo,VALUES(ultimo))', [$m[1], (int)$m[2]]);
}

/* ---------------- salvataggi ---------------- */
function salva_lavanderia(array $o): array {
  $id = str($o['id'] ?? null, 32) ?? nid();
  $nome = str($o['nome'] ?? null, 160); if (!$nome) fail('Il nome della lavanderia è obbligatorio');
  $lis = str($o['listino_id'] ?? null, 32);
  if ($lis && !one('SELECT id FROM listini WHERE id=?', [$lis])) $lis = null;
  $t = now();
  q('INSERT INTO lavanderie (id,nome,referente,telefono,email,piva,indirizzo,note,listino_id,attiva,creato_il,aggiornato_il) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
     ON DUPLICATE KEY UPDATE nome=VALUES(nome),referente=VALUES(referente),telefono=VALUES(telefono),email=VALUES(email),piva=VALUES(piva),indirizzo=VALUES(indirizzo),note=VALUES(note),listino_id=VALUES(listino_id),attiva=VALUES(attiva),aggiornato_il=VALUES(aggiornato_il)',
    [$id, $nome, str($o['referente'] ?? null, 120), str($o['telefono'] ?? null, 40), str($o['email'] ?? null, 160), str($o['piva'] ?? null, 20), str($o['indirizzo'] ?? null), str($o['note'] ?? null, 5000), $lis, boolv($o['attiva'] ?? null), $t, $t]);
  return leggi_uno('lavanderie', $id);
}
function salva_listino(array $o): array {
  $id = str($o['id'] ?? null, 32) ?? nid();
  $nome = str($o['nome'] ?? null, 120); if (!$nome) fail('Il nome del listino è obbligatorio');
  $pre = boolv($o['predefinito'] ?? false, false);
  $t = now();
  db()->beginTransaction();
  if (!one('SELECT id FROM listini WHERE predefinito=1 AND id<>?', [$id])) $pre = 1; // ci deve essere sempre un predefinito
  if ($pre) q('UPDATE listini SET predefinito=0, aggiornato_il=? WHERE predefinito=1 AND id<>?', [$t, $id]);
  q('INSERT INTO listini (id,nome,predefinito,note,creato_il,aggiornato_il) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE nome=VALUES(nome),predefinito=VALUES(predefinito),note=VALUES(note),aggiornato_il=VALUES(aggiornato_il)',
    [$id, $nome, $pre, str($o['note'] ?? null, 2000), $t, $t]);
  q('DELETE FROM listino_voci WHERE listino_id=?', [$id]);
  $i = 0;
  foreach (($o['voci'] ?? []) as $v) {
    $vn = str($v['nome'] ?? null, 160); if (!$vn) continue;
    q('INSERT INTO listino_voci (id,listino_id,categoria,nome,prezzo,ordine) VALUES (?,?,?,?,?,?)', [str($v['id'] ?? null, 32) ?? nid(), $id, str($v['categoria'] ?? null, 60) ?? 'Generale', $vn, money($v['prezzo'] ?? 0), $i++]);
  }
  if ($pre) q('UPDATE lavanderie SET listino_id=NULL, aggiornato_il=? WHERE listino_id=?', [$t, $id]);
  db()->commit();
  return leggi_uno('listini', $id);
}
function salva_pezzo(array $o, array $me, bool $import = false): array {
  $id = str($o['id'] ?? null, 32) ?? nid();
  $lav = str($o['lavanderia_id'] ?? null, 32); if (!$lav) fail('Manca la lavanderia');
  $stati = ['lavorazione', 'pronto', 'consegnato'];
  $stato = in_array($o['stato'] ?? '', $stati, true) ? $o['stato'] : 'lavorazione';
  $tot = isset($o['totale']) ? money($o['totale']) : money($o['lavorazioni'][0]['prezzo'] ?? 0);
  $tipo = str($o['tipo'] ?? ($o['lavorazioni'][0]['nome'] ?? null), 160);
  $t = now();
  $f = [
    'id_lav' => str($o['id_lav'] ?? null, 40), 'colore_biglietto' => str($o['colore_biglietto'] ?? null, 40), 'lavanderia_id' => $lav,
    'listino_id' => str($o['listino_id'] ?? null, 32), 'voce_id' => str($o['voce_id'] ?? ($o['lavorazioni'][0]['voce_id'] ?? null), 32), 'tipo' => $tipo,
    'descrizione' => str($o['descrizione'] ?? null), 'marca' => str($o['marca'] ?? null, 80), 'colore' => str($o['colore'] ?? null, 60), 'totale' => $tot, 'stato' => $stato,
    'data_ingresso' => sdate($o['data_ingresso'] ?? null), 'data_prevista' => sdate($o['data_prevista'] ?? null), 'data_pronto' => sdate($o['data_pronto'] ?? null), 'data_consegna' => sdate($o['data_consegna'] ?? null),
    'note' => str($o['note'] ?? null, 5000), 'archiviato' => boolv($o['archiviato'] ?? false, false), 'archiviato_il' => !empty($o['archiviato']) ? $t : null,
  ];
  db()->beginTransaction();
  $esiste = one('SELECT id, archiviato_il FROM pezzi WHERE id=? FOR UPDATE', [$id]);
  if ($esiste) {
    if ($f['archiviato'] && $esiste['archiviato_il']) $f['archiviato_il'] = $esiste['archiviato_il'];
    $set = implode(',', array_map(function ($k) { return "$k=?"; }, array_keys($f)));
    q("UPDATE pezzi SET $set, aggiornato_il=? WHERE id=?", array_merge(array_values($f), [$t, $id]));
    // le foto si aggiungono solo con l'upload; qui si eliminano solo quelle indicate esplicitamente
    if (!empty($o['foto_rimosse']) && is_array($o['foto_rimosse'])) {
      $mie = array_column(q('SELECT id FROM pezzo_foto WHERE pezzo_id=?', [$id])->fetchAll(), 'id');
      foto_elimina(array_values(array_intersect($mie, array_map('strval', $o['foto_rimosse']))));
    }
  } else {
    $codice = null;
    if ($import && preg_match('/^\d{2}-\d+$/', (string)($o['codice'] ?? '')) && !one('SELECT id FROM pezzi WHERE codice=?', [$o['codice']])) { $codice = $o['codice']; allinea_contatore($codice); }
    if (!$codice) $codice = nuovo_codice();
    $f['data_ingresso'] = $f['data_ingresso'] ?? gmdate('Y-m-d');
    $cols = array_merge(['id', 'codice'], array_keys($f), ['creato_da', 'creato_il', 'aggiornato_il']);
    $vals = array_merge([$id, $codice], array_values($f), [str($o['creato_da'] ?? null, 32) ?? ($import ? null : $me['id']), $t, $t]);
    q('INSERT INTO pezzi (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', $vals);
  }
  db()->commit();
  return leggi_uno('pezzi', $id);
}
function salva_utente(array $o, array $me): array {
  $id = str($o['id'] ?? null, 32);
  $u = $id ? one('SELECT * FROM utenti WHERE id=?', [$id]) : null;
  $admin = $me['ruolo'] === 'admin';
  if (!$admin && (!$u || $u['id'] !== $me['id'])) fail('Operazione riservata all\'amministratore', 403);
  $nome = str($o['nome'] ?? ($u['nome'] ?? null), 120);
  $email = strtolower((string)str($o['email'] ?? ($u['email'] ?? null), 160));
  if (!$nome || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Inserisci nome e un indirizzo email valido');
  if (one('SELECT id FROM utenti WHERE email=? AND id<>?', [$email, $id ?? ''])) fail('Esiste già un utente con questa email');
  $ruolo = $u['ruolo'] ?? 'operatore'; $attivo = (int)($u['attivo'] ?? 1);
  if ($admin && (!$u || $u['id'] !== $me['id'])) { $ruolo = ($o['ruolo'] ?? '') === 'admin' ? 'admin' : 'operatore'; $attivo = boolv($o['attivo'] ?? true); }
  if ($u && $u['ruolo'] === 'admin' && ($ruolo !== 'admin' || !$attivo) && (int)one("SELECT COUNT(*) n FROM utenti WHERE ruolo='admin' AND attivo=1 AND id<>?", [$u['id']])['n'] === 0) fail('Deve restare almeno un amministratore attivo');
  $pw = (string)($o['password'] ?? '');
  if (!$u && strlen($pw) < 6) fail('La password deve avere almeno 6 caratteri');
  if ($pw !== '' && strlen($pw) < 6) fail('La password deve avere almeno 6 caratteri');
  $hash = $pw !== '' ? password_hash($pw, PASSWORD_DEFAULT) : $u['pw_hash'];
  $t = now();
  if ($u) q('UPDATE utenti SET nome=?,email=?,ruolo=?,attivo=?,pw_hash=?,aggiornato_il=? WHERE id=?', [$nome, $email, $ruolo, $attivo, $hash, $t, $u['id']]);
  else { $id = nid(); q('INSERT INTO utenti (id,nome,email,ruolo,attivo,pw_hash,creato_il,aggiornato_il) VALUES (?,?,?,?,?,?,?,?)', [$id, $nome, $email, $ruolo, $attivo, $hash, $t, $t]); }
  if ($u && $u['id'] === $me['id'] && $pw !== '') login_user(one('SELECT * FROM utenti WHERE id=?', [$id]), true); // la firma include la password: rinnova il cookie
  return leggi_uno('utenti', $id);
}

/* ---------------- router ---------------- */
$a = $_GET['a'] ?? '';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo === 'POST' && ($_SERVER['HTTP_X_RINNOVA'] ?? '') !== '1') fail('Richiesta non valida', 400); // protezione CSRF

try {
  switch ($a) {
    case 'stato': // serve alla schermata di accesso
      $n = (int)one('SELECT COUNT(*) n FROM utenti')['n'];
      $u = utente();
      out(['primo_avvio' => $n === 0, 'utente' => $u ? o_utente($u) : null]);

    case 'setup':
      if ((int)one('SELECT COUNT(*) n FROM utenti')['n'] > 0) fail('L\'amministratore esiste già', 403);
      $b = body();
      $email = strtolower(trim((string)($b['email'] ?? '')));
      if (!str($b['nome'] ?? null) || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Inserisci nome e un indirizzo email valido');
      if (strlen((string)($b['password'] ?? '')) < 6) fail('La password deve avere almeno 6 caratteri');
      $t = now(); $id = nid();
      q('INSERT INTO utenti (id,nome,email,ruolo,attivo,pw_hash,creato_il,aggiornato_il) VALUES (?,?,?,?,1,?,?,?)', [$id, str($b['nome'], 120), $email, 'admin', password_hash((string)$b['password'], PASSWORD_DEFAULT), $t, $t]);
      $u = one('SELECT * FROM utenti WHERE id=?', [$id]); login_user($u, true);
      out(['utente' => o_utente($u)]);

    case 'login':
      $b = body();
      $u = one('SELECT * FROM utenti WHERE email=?', [strtolower(trim((string)($b['email'] ?? '')))]);
      if (!$u || !password_verify((string)($b['password'] ?? ''), $u['pw_hash'])) { usleep(800000); fail('Email o password non corretti', 401); }
      if (!(int)$u['attivo']) fail('Utente disattivato', 403);
      if (password_needs_rehash($u['pw_hash'], PASSWORD_DEFAULT)) { q('UPDATE utenti SET pw_hash=? WHERE id=?', [password_hash((string)$b['password'], PASSWORD_DEFAULT), $u['id']]); $u = one('SELECT * FROM utenti WHERE id=?', [$u['id']]); }
      login_user($u, !empty($b['ricorda']));
      out(['utente' => o_utente($u)]);

    case 'logout':
      cookie_set('', time() - 3600);
      out(['ok' => true]);

    case 'sync':
      $me = serve_login();
      migra_rosa();
      $since = preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(\.\d+)?Z?$/', (string)($_GET['since'] ?? '')) ? str_replace(['T', 'Z'], [' ', ''], $_GET['since']) : null;
      $t = now();
      $res = ['now' => $t, 'utente' => o_utente($me), 'contatori' => contatori(), 'impostazioni' => impostazioni_pubbliche(), 'eliminati' => []];
      foreach (COLS as $c) $res[$c] = $since ? leggi($c, 'aggiornato_il >= ?', [$since]) : leggi($c);
      if ($since) foreach (q('SELECT tabella,rif_id FROM eliminati WHERE quando >= ?', [$since]) as $r) $res['eliminati'][] = ['c' => $r['tabella'], 'id' => $r['rif_id']];
      out($res);

    case 'salva':
      $me = serve_login();
      $b = body(); $c = $b['c'] ?? ''; $o = is_array($b['o'] ?? null) ? $b['o'] : fail('Dati mancanti');
      if ($c === 'lavanderie') out(['o' => salva_lavanderia($o)]);
      if ($c === 'listini') out(['o' => salva_listino($o)]);
      if ($c === 'pezzi') out(['o' => salva_pezzo($o, $me)]);
      if ($c === 'utenti') out(['o' => salva_utente($o, $me)]);
      fail('Archivio sconosciuto');

    case 'elimina':
      $me = serve_admin();
      $b = body(); $c = $b['c'] ?? ''; $id = (string)($b['id'] ?? '');
      if (!in_array($c, COLS, true) || $id === '') fail('Richiesta non valida');
      db()->beginTransaction();
      if ($c === 'pezzi') { foto_elimina(array_column(q('SELECT id FROM pezzo_foto WHERE pezzo_id=?', [$id])->fetchAll(), 'id')); q('DELETE FROM pezzi WHERE id=?', [$id]); }
      if ($c === 'lavanderie') { if (one('SELECT id FROM pezzi WHERE lavanderia_id=? LIMIT 1', [$id])) { db()->rollBack(); fail('Ci sono pezzi collegati a questa lavanderia'); } q('DELETE FROM lavanderie WHERE id=?', [$id]); }
      if ($c === 'listini') { $l = one('SELECT predefinito FROM listini WHERE id=?', [$id]); if ($l && (int)$l['predefinito'] && (int)one('SELECT COUNT(*) n FROM listini')['n'] > 1) { db()->rollBack(); fail('Prima rendi predefinito un altro listino'); }
        q('UPDATE lavanderie SET listino_id=NULL, aggiornato_il=? WHERE listino_id=?', [now(), $id]); q('DELETE FROM listini WHERE id=?', [$id]); }
      if ($c === 'utenti') { if ($id === $me['id']) { db()->rollBack(); fail('Non puoi eliminare te stesso'); }
        $u = one('SELECT ruolo FROM utenti WHERE id=?', [$id]); if ($u && $u['ruolo'] === 'admin' && (int)one("SELECT COUNT(*) n FROM utenti WHERE ruolo='admin' AND attivo=1 AND id<>?", [$id])['n'] === 0) { db()->rollBack(); fail('Deve restare almeno un amministratore'); }
        q('DELETE FROM utenti WHERE id=?', [$id]); }
      gone($c, $id);
      db()->commit();
      out(['ok' => true]);

    case 'impostazione':
      serve_admin();
      $b = body(); $k = $b['k'] ?? '';
      if ($k === 'colori_biglietto') {
        $cs = [];
        foreach ((array)($b['v'] ?? []) as $x) { $n = str($x['nome'] ?? null, 40); if ($n) $cs[] = ['nome' => $n, 'hex' => preg_match('/^#[0-9a-f]{6}$/i', (string)($x['hex'] ?? '')) ? $x['hex'] : '#888888']; }
        imp_set('colori_biglietto', $cs);
      } elseif ($k === 'anno_attivo') imp_set('anno_attivo', max(2000, min(2100, (int)$b['v'])));
      else fail('Impostazione sconosciuta');
      out(['contatori' => contatori(), 'impostazioni' => impostazioni_pubbliche()]);

    case 'upload':
      $me = serve_login();
      $pid = (string)($_POST['pezzo_id'] ?? ''); $fase = ($_POST['fase'] ?? '') === 'dopo' ? 'dopo' : 'prima';
      if (!one('SELECT id FROM pezzi WHERE id=?', [$pid])) fail('Pezzo non trovato', 404);
      if ((int)one('SELECT COUNT(*) n FROM pezzo_foto WHERE pezzo_id=? AND fase=?', [$pid, $fase])['n'] >= MAX_FOTO) fail('Massimo ' . MAX_FOTO . ' foto ' . $fase);
      $file = $_FILES['file'] ?? null;
      if (!$file || ($file['error'] ?? 1) !== UPLOAD_ERR_OK) fail('Caricamento non riuscito (file troppo grande?)');
      $info = @getimagesize($file['tmp_name']);
      if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) fail('Formato non supportato: usa JPG, PNG o WebP');
      $nome = bin2hex(random_bytes(16)) . '.jpg';
      $dest = foto_dir() . '/' . $nome;
      $ok = false;
      if (function_exists('imagecreatefromstring')) { // ricodifica in JPEG ridimensionato (toglie anche i dati EXIF)
        $img = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($img) {
          $w = imagesx($img); $h = imagesy($img); $k = min(1, 1800 / max($w, $h));
          if ($k < 1) { $nw = (int)round($w * $k); $nh = (int)round($h * $k); $r = imagecreatetruecolor($nw, $nh); imagecopyresampled($r, $img, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($img); $img = $r; }
          $ok = imagejpeg($img, $dest, 84); imagedestroy($img);
        }
      }
      if (!$ok) { if ($info[2] !== IMAGETYPE_JPEG) fail('Impossibile convertire la foto su questo server'); $ok = move_uploaded_file($file['tmp_name'], $dest); }
      if (!$ok) fail('Impossibile salvare la foto: controlla i permessi della cartella dati/foto', 500);
      $t = now();
      q('INSERT INTO pezzo_foto (id,pezzo_id,fase,file,creato_il) VALUES (?,?,?,?,?)', ['f' . nid(), $pid, $fase, $nome, $t]);
      q('UPDATE pezzi SET aggiornato_il=? WHERE id=?', [$t, $pid]);
      out(['o' => leggi_uno('pezzi', $pid)]);

    case 'foto':
      serve_login();
      $f = one('SELECT file FROM pezzo_foto WHERE id=?', [(string)($_GET['id'] ?? '')]);
      $p = $f ? foto_dir() . '/' . basename($f['file']) : '';
      if (!$p || !is_file($p)) { http_response_code(404); exit; }
      header('Content-Type: image/jpeg');
      header('Cache-Control: private, max-age=31536000, immutable');
      header('Content-Length: ' . filesize($p));
      readfile($p); exit;

    case 'importa':
      $me = serve_admin();
      $b = body(); $n = 0;
      foreach ((array)($b['listini'] ?? []) as $o) if (is_array($o)) { salva_listino($o); $n++; }
      foreach ((array)($b['lavanderie'] ?? []) as $o) if (is_array($o)) { salva_lavanderia($o); $n++; }
      foreach ((array)($b['pezzi'] ?? []) as $o) if (is_array($o)) { unset($o['foto_prima'], $o['foto_dopo']); salva_pezzo($o, $me, true); $n++; }
      if (!empty($b['impostazioni']['colori_biglietto'])) imp_set('colori_biglietto', $b['impostazioni']['colori_biglietto']);
      foreach ((array)($b['contatori'] ?? []) as $k => $v) {
        if ($k === 'anno_attivo') { if ((int)$v > (int)(imp_get('anno_attivo') ?? 0)) imp_set('anno_attivo', (int)$v); }
        elseif (preg_match('/^\d{2}$/', (string)$k)) q('INSERT INTO contatori (anno,ultimo) VALUES (?,?) ON DUPLICATE KEY UPDATE ultimo=GREATEST(ultimo,VALUES(ultimo))', [(string)$k, (int)$v]);
      }
      out(['importati' => $n]);
  }
  fail('Azione sconosciuta', 404);
} catch (Throwable $e) {
  if (db()->inTransaction()) db()->rollBack();
  error_log('[rinnova] ' . $e->getMessage());
  fail('Errore del server: riprova. Se continua, controlla il log degli errori in cPanel.', 500);
}
