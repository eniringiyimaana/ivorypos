<?php
// List tables in FINAL file and live DB
$f = __DIR__ . '/../database/ivorypos_FINAL.sql';
$c = file_get_contents($f);
preg_match_all('/CREATE TABLE.*?`([^`]+)`/', $c, $m);
$fileTables = array_values(array_unique($m[1]));
echo "FILE_TABLES (" . count($fileTables) . "): " . implode(',', $fileTables) . PHP_EOL;
try {
  $p = new PDO('mysql:host=127.0.0.1;port=3306;dbname=ivorypos', 'root', '');
  $t = $p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  echo "LIVE_TABLES (" . count($t) . "): " . implode(',', $t) . PHP_EOL;
  $missing = array_diff($fileTables, $t);
  echo "MISSING_FROM_LIVE (" . count($missing) . "): " . implode(',', $missing) . PHP_EOL;
  foreach (['invoices','users','debtors'] as $x) {
    try { $n = $p->query("SELECT COUNT(*) FROM `$x`")->fetchColumn(); echo "$x rows=$n" . PHP_EOL; }
    catch (Exception $e) { echo "$x ERR " . $e->getMessage() . PHP_EOL; }
  }
} catch (Exception $e) { echo "DBERR: " . $e->getMessage() . PHP_EOL; }

