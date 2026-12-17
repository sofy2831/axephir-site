<?php
declare(strict_types=1);
// AXEPHIR: tableau de bord privé et collecte agrégée, sans identifiant de visiteur.
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
const SITE_ORIGIN = 'https://axephir.axe-dossier.fr';
const PAGES = ['index.html','audit-performance-entreprise.html','audit-entreprise-distance.html','optimisation-charges-entreprise.html','suivi-gestion-entreprise.html','optimisation-masse-salariale.html','restructuration-entreprise.html','restructuration-entreprise-toulouse.html','restructuration-entreprise-ariege.html','restructuration-entreprise-occitanie.html','notre-demarche-restructuration.html','nos-saas.html','creation-logiciel-metier.html','logiciel-metier-tpe.html','automatisation-taches-administratives.html','creation-outil-gestion-sur-mesure.html','logiciel-sur-mesure-pme.html','solutions-numeriques-independants.html','confidentialite.html'];
const SOURCES = ['direct','google','chatgpt','instagram','linkedin','facebook','bing','email','autre','interne'];
const EVENTS = ['page','email','telephone','whatsapp','saas','demande'];
function fail(int $code, string $msg): void { http_response_code($code); header('Content-Type: text/plain; charset=UTF-8'); echo $msg; exit; }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function db(): PDO {
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if (!$root || $root === DIRECTORY_SEPARATOR) throw new RuntimeException('Invalid document root');
    $dir = getenv('AXEPHIR_STATS_PRIVATE_DIR') ?: dirname($root).'/axephir-stats-private';
    $private = realpath($dir);
    if (!$private || $private === $root || strpos($private, $root.DIRECTORY_SEPARATOR) === 0 || !is_readable($private.'/config.php')) throw new RuntimeException('Private config missing');
    $config = require $private.'/config.php';
    if (!is_array($config) || empty($config['password_hash']) || !is_string($config['password_hash']) || !password_get_info($config['password_hash'])['algo']) throw new RuntimeException('Invalid credentials config');
    $GLOBALS['stats_hash'] = $config['password_hash'];
    $file = $private.'/stats.sqlite';
    if (is_link($file)) throw new RuntimeException('Invalid database');
    $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA busy_timeout=3000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS metrics (day TEXT NOT NULL, page TEXT NOT NULL, source TEXT NOT NULL, event TEXT NOT NULL, test INTEGER NOT NULL, total INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(day,page,source,event,test))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_attempts (slot INTEGER PRIMARY KEY, attempts INTEGER NOT NULL)');
    return $pdo;
}
function today(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d'); }
$track = isset($_GET['track']) && $_GET['track']==='1';
if ($track) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405,'POST required');
    if (($_SERVER['HTTP_ORIGIN'] ?? '') !== SITE_ORIGIN ||
        (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')) fail(403,'Forbidden');
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024) fail(413,'Too large');
    $raw = file_get_contents('php://input', false, null, 0, 1025);
    if ($raw === false || strlen($raw)>1024) fail(413,'Too large');
    $v=json_decode($raw,true);
    if (!is_array($v) || !in_array($v['page']??null,PAGES,true) || !in_array($v['source']??null,SOURCES,true) || !in_array($v['event']??null,EVENTS,true) || !is_bool($v['test']??null)) fail(400,'Invalid event');
    try {
        $p=db();
        // Une seule ligne agrégée par jour/page/source/événement; limite anti-abus par groupe.
        $s=$p->prepare('INSERT INTO metrics(day,page,source,event,test,total) VALUES(?,?,?,?,?,1) ON CONFLICT(day,page,source,event,test) DO UPDATE SET total=MIN(total+1,100000)');
        $s->execute([today(),$v['page'],$v['source'],$v['event'],$v['test']?1:0]);
        // Conservation glissante de 13 mois, pas de données événementielles individuelles.
        $p->prepare('DELETE FROM metrics WHERE day < ?')->execute([(new DateTimeImmutable(today()))->modify('-13 months')->format('Y-m-d')]);
        http_response_code(204); exit;
    } catch (Throwable $e) { error_log('AXEPHIR stats storage unavailable'); fail(503,'Statistiques indisponibles'); }
}
if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') fail(403,'HTTPS requis');
try { $p=db(); } catch (Throwable $e) { fail(503,'Statistiques non configurées : suivre le guide d’installation.'); }
session_name('axephir_stats_admin');
session_set_cookie_params(['lifetime'=>0,'path'=>'/stats-axephir.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
ini_set('session.use_strict_mode','1');
session_start();
if (!isset($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
if (isset($_SESSION['expires']) && $_SESSION['expires']<time()) unset($_SESSION['admin'],$_SESSION['expires']);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))) fail(403,'Requête non valide');
    if (isset($_POST['logout'])) { $_SESSION=[]; session_destroy(); header('Location: stats-axephir.php',true,303); exit; }
    if (isset($_POST['password']) && !isset($_SESSION['admin'])) {
        try {
            $slot=intdiv(time(),600);
            $p->prepare('DELETE FROM login_attempts WHERE slot < ?')->execute([$slot-2]);
            $s=$p->prepare('INSERT INTO login_attempts(slot,attempts) VALUES(?,1) ON CONFLICT(slot) DO UPDATE SET attempts=attempts+1');$s->execute([$slot]);
            $q=$p->prepare('SELECT attempts FROM login_attempts WHERE slot=?');$q->execute([$slot]);
            if ((int)$q->fetchColumn()>12) $error='Trop de tentatives. Réessayez dans dix minutes.';
            elseif (strlen((string)$_POST['password'])<=512 && password_verify((string)$_POST['password'],$GLOBALS['stats_hash'])) { session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['expires']=time()+3600;header('Location: stats-axephir.php',true,303);exit; }
            else $error='Mot de passe incorrect.';
        } catch(Throwable $e){$error='Connexion momentanément indisponible.';}
    }
}
$admin=isset($_SESSION['admin']);
$days=(int)($_GET['days']??28); if(!in_array($days,[7,28,90,365],true))$days=28;
$start=(new DateTimeImmutable(today()))->modify('-'.($days-1).' days')->format('Y-m-d');
$totals=array_fill_keys(EVENTS,0);$test=0;$pages=[];$sources=[];$daily=[];
if($admin){
 $q=$p->prepare('SELECT day,page,source,event,test,total FROM metrics WHERE day>=? AND day<=? ORDER BY day');$q->execute([$start,today()]);
 foreach($q as $r){$n=(int)$r['total'];if((int)$r['test']===1){$test+=$n;continue;}
 $totals[$r['event']]+=$n;
 $pages[$r['page']][$r['event']]=($pages[$r['page']][$r['event']]??0)+$n;
 $sources[$r['source']][$r['event']]=($sources[$r['source']][$r['event']]??0)+$n;
 if($r['event']==='page')$daily[$r['day']]=($daily[$r['day']]??0)+$n;
 }
}
$labels=['page'=>'Pages vues','email'=>'Clics email','telephone'=>'Clics téléphone','whatsapp'=>'Clics WhatsApp','saas'=>'Clics vers les SaaS','demande'=>'Demandes envoyées'];
function rows(array $a): void { foreach($a as $key=>$v){echo '<tr><th>'.esc($key).'</th>';foreach(EVENTS as $event)echo '<td>'.number_format($v[$event]??0,0,',',' ').'</td>';echo '</tr>';} }
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>AXEPHIR | Statistiques d’acquisition</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#102b50;font:15px/1.5 system-ui,Arial,sans-serif}header{background:#082b57;color:white;padding:18px 5%;display:flex;align-items:center;justify-content:space-between}header b{font-size:24px}header b span{color:#ff985e}main{max-width:1200px;margin:auto;padding:28px 20px}h1{font-size:clamp(24px,4vw,36px);margin:0 0 8px}h2{font-size:19px;margin:0 0 12px}.muted{color:#526b83}.card,.kpi{background:white;border:1px solid #dfe7ef;border-radius:14px;padding:20px;margin:15px 0}.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.kpi{margin:0}.kpi strong{display:block;font-size:30px;color:#082b57}.kpi span{color:#526b83}button,input,select{font:inherit;padding:10px 14px;border:1px solid #c9d4df;border-radius:8px}button{background:#aa3c13;color:white;border:0;cursor:pointer;font-weight:700}header button{background:white;color:#082b57}.flex{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.scroll{overflow:auto}table{border-collapse:collapse;width:100%;min-width:660px}th,td{text-align:right;border-bottom:1px solid #e5ebf1;padding:10px}th:first-child{text-align:left}thead th{font-size:12px;color:#526b83}a{color:#0a4478}label{font-weight:600}.error{color:#a32222}.chart{display:flex;align-items:end;gap:4px;height:110px;border-bottom:1px solid #dfe7ef}.bar{flex:1;background:#0a4478;min-height:1px;border-radius:3px 3px 0 0}.login{max-width:450px}input[type=password]{width:100%;margin-bottom:10px}
</style></head><body><header><b>AXE<span>φ</span>HIR</b><?php if($admin): ?><form method="post"><input type="hidden" name="csrf" value="<?=esc($_SESSION['csrf'])?>"><button name="logout" value="1">Déconnexion</button></form><?php endif; ?></header>
<main><h1>Statistiques d’acquisition</h1><p class="muted">Données de la vitrine AXEPHIR · accès privé</p>
<?php if(!$admin): ?><section class="card login"><h2>Connexion administrateur</h2><form method="post"><input type="hidden" name="csrf" value="<?=esc($_SESSION['csrf'])?>"><label for="password">Mot de passe</label><input id="password" type="password" name="password" autocomplete="current-password" required maxlength="512"><button type="submit">Se connecter</button></form><p role="alert" class="error"><?=esc($error)?></p></section>
<?php else: ?><section class="card flex"><form method="get" class="flex"><label for="days">Période</label><select name="days" id="days"><?php foreach([7,28,90,365] as $d): ?><option value="<?=$d?>" <?=$d===$days?'selected':''?>><?=$d?> jours</option><?php endforeach;?></select><button>Actualiser</button></form><span class="muted"><?=esc($start)?> au <?=esc(today())?></span></section>
<div class="kpis"><?php foreach($labels as $key=>$label): ?><div class="kpi"><strong><?=number_format($totals[$key],0,',',' ')?></strong><span><?=esc($label)?></span></div><?php endforeach;?></div>
<section class="card"><h2>Évolution des pages vues</h2><div class="chart" role="img" aria-label="Pages vues par jour" ><?php $max=max(array_merge([1],array_values($daily)));for($i=0;$i<$days;$i++){ $date=(new DateTimeImmutable($start))->modify('+'.$i.' days')->format('Y-m-d');$n=$daily[$date]??0;?><div class="bar" title="<?=esc($date.': '.$n)?>" style="height:<?=round(100*$n/$max,2)?>%"></div><?php } ?></div><small><?=esc($start)?> — <?=esc(today())?></small></section>
<section class="card"><h2>Provenance du trafic</h2><div class="scroll"><table><thead><tr><th>Source</th><?php foreach($labels as $l)echo '<th>'.esc($l).'</th>';?></tr></thead><tbody><?php rows($sources);if(!$sources)echo '<tr><td colspan="7">Aucune donnée collectée.</td></tr>';?></tbody></table></div></section>
<section class="card"><h2>Performance par page</h2><div class="scroll"><table><thead><tr><th>Page</th><?php foreach($labels as $l)echo '<th>'.esc($l).'</th>';?></tr></thead><tbody><?php rows($pages);if(!$pages)echo '<tr><td colspan="7">Aucune donnée collectée.</td></tr>';?></tbody></table></div></section>
<section class="card"><h2>Mes visites de test</h2><p>Événements de test exclus des résultats : <strong><?=$test?></strong></p><button id="test">Activer le mode test sur ce navigateur</button><button id="stop" type="button">Désactiver</button><p id="test-status" role="status" class="muted"></p><p><a href="/">Ouvrir la vitrine</a></p></section>
<p class="muted">Seuls les événements des visiteurs ayant accepté la mesure d’audience sont recensés. Les pages vues et clics ne sont pas des personnes uniques. Les clics de contact ne sont pas des demandes confirmées. La source est estimée via le référent ou un lien balisé; le trafic sans référent est classé direct. Les statistiques ChatGPT Business Hub et Google Search Console restent indépendantes.</p>
<script>const message=()=>{document.getElementById('test-status').textContent=localStorage.getItem('axephir_stats_test')==='1'?'Mode test actif':'Mode test inactif'};document.getElementById('test').onclick=()=>{localStorage.setItem('axephir_stats_test','1');message()};document.getElementById('stop').onclick=()=>{localStorage.removeItem('axephir_stats_test');message()};message();</script>
<?php endif; ?></main></body></html>
