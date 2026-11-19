<?php
declare(strict_types=1);
$root = '/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect';
require $root.'/app/Database/MigrationRunner.php';
use App\Database\MigrationRunner;
$sock = '/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock';
$user = get_current_user();
$pdo = new PDO("mysql:unix_socket=$sock;charset=utf8mb4", $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, Pdo\Mysql::ATTR_USE_BUFFERED_QUERY=>true]);
$db = 'migreplay_'.bin2hex(random_bytes(4));
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$db`");
$snap = function() use ($pdo, $db): array {
  $s = [];
  foreach ($pdo->query("SELECT TABLE_NAME t, TABLE_TYPE ty FROM information_schema.TABLES WHERE TABLE_SCHEMA='$db'") as $r) $s['T|'.$r['t']] = $r['ty'];
  foreach ($pdo->query("SELECT TABLE_NAME t, COLUMN_NAME c, COLUMN_TYPE ty, IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$db'") as $r) $s['C|'.$r['t'].'|'.$r['c']] = $r['ty'].'|'.$r['n'].'|'.($r['d']??'∅');
  foreach ($pdo->query("SELECT TABLE_NAME t, INDEX_NAME i, NON_UNIQUE u, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cs FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='$db' GROUP BY 1,2,3") as $r) $s['I|'.$r['t'].'|'.$r['i']] = $r['u'].'|'.$r['cs'];
  foreach ($pdo->query("SELECT TABLE_NAME t, CONSTRAINT_NAME k, CONSTRAINT_TYPE ty FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='$db' AND CONSTRAINT_TYPE IN ('FOREIGN KEY','CHECK')") as $r) $s['K|'.$r['t'].'|'.$r['k']] = $r['ty'];
  foreach ($pdo->query("SELECT TABLE_NAME t, CONSTRAINT_NAME k, DELETE_RULE d, UPDATE_RULE u, REFERENCED_TABLE_NAME r FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='$db'") as $r) $s['R|'.$r['t'].'|'.$r['k']] = $r['d'].'|'.$r['u'].'|'.$r['r'];
  foreach ($pdo->query("SELECT TABLE_NAME t, CONSTRAINT_NAME k, CHECK_CLAUSE c FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='$db'") as $r) $s['X|'.$r['t'].'|'.$r['k']] = $r['c'];
  return $s;
};
$files = glob($root.'/_database/migrations/*.sql'); sort($files);
$out = [];
$prev = $snap();
foreach ($files as $f) {
  $name = basename($f); $sql = file_get_contents($f);
  $errors = []; $kinds = [];
  foreach (MigrationRunner::splitStatements($sql) as $st) {
    $clean = trim(preg_replace('~(--[^\n]*\n|/\*.*?\*/)~s', '', $st."\n"));
    $kinds[] = strtoupper(preg_split('~\s+~', $clean)[0] ?? '');
    try { $q = $pdo->query($st); if ($q) { do { try { $q->fetchAll(); } catch (Throwable $x) {} } while ($q->nextRowset()); $q->closeCursor(); } } catch (Throwable $e) { $errors[] = substr($e->getMessage(),0,220).' :: '.substr(preg_replace('~\s+~',' ',$clean),0,160); }
  }
  $now = $snap();
  $added = array_diff_key($now, $prev); $removed = array_diff_key($prev, $now);
  $changed = [];
  foreach (array_intersect_key($now, $prev) as $k=>$v) if ($prev[$k] !== $v) $changed[$k] = [$prev[$k], $v];
  $out[$name] = ['kinds'=>array_count_values($kinds), 'errors'=>$errors, 'added'=>$added, 'removed'=>$removed, 'changed'=>$changed];
  $prev = $now;
}
file_put_contents(__DIR__.'/replay.json', json_encode(['db'=>$db,'final'=>$prev,'migrations'=>$out], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
$pdo->exec("DROP DATABASE `$db`");
echo "ok $db\n";
