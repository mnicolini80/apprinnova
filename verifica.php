<?php
// Pagina di controllo: dice se i file dell'app in QUESTA cartella sono quelli nuovi e se l'icona si apre.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$d = __DIR__;
$f = ['index.html', 'apple-touch-icon.png', 'apple-touch-icon-180x180.png', 'apple-touch-icon-precomposed.png', 'icone/icon-192.png', 'api.php'];
$righe = '';
foreach ($f as $n) {
  $p = "$d/$n"; $ok = is_file($p);
  $info = $ok && substr($n, -4) === '.png' ? @getimagesize($p) : null;
  $righe .= '<tr><td>' . htmlspecialchars($n) . '</td><td>' . ($ok ? '✅ c\'è' : '❌ manca') . '</td><td>' . ($ok ? date('d/m/Y H:i', filemtime($p)) : '') . '</td><td>' . ($info ? $info[0] . '×' . $info[1] : '') . '</td></tr>';
}
$idx = is_file("$d/index.html") ? file_get_contents("$d/index.html") : '';
$nuovo = strpos($idx, 'data-r="statistiche"') !== false && strpos($idx, 'apple-touch-icon-180x180.png') !== false;
?><!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verifica Rinnova</title>
<style>body{font:16px/1.5 system-ui,sans-serif;margin:20px;color:#10223a;background:#fff}td{padding:4px 10px;border-bottom:1px solid #e1e9f0}b.ok{color:#1f9d6b}b.ko{color:#e0473a}img{border-radius:22px}</style></head><body>
<h2>Verifica Rinnova</h2>
<p>Cartella sul server: <code><?= htmlspecialchars($d) ?></code></p>
<p>Versione dell'app in questa cartella: <?= $nuovo ? '<b class="ok">NUOVA (con Statistiche)</b>' : '<b class="ko">VECCHIA</b>' ?></p>
<table><?= $righe ?></table>
<p>Icona come la vede l'iPhone:</p>
<p><img src="apple-touch-icon.png?x=<?= time() ?>" width="120" height="120" alt="icona non trovata"></p>
<p>Ora del server: <?= date('d/m/Y H:i') ?></p>
</body></html>
