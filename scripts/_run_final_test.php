<?php
// Import FINAL into scratch DB via PDO (avoids cmd quoting issues), verify dashboard query.
$m = 'D:/LenovoSoftstore/MariaDB/bin/mysql.exe';
$f = 'D:/LenovoSoftstore/Xampp Projects/ivorypos/database/ivorypos_FINAL.sql';
$log = 'D:/LenovoSoftstore/Xampp Projects/ivorypos/scripts/_final_test.log';
$out = "-- final import test " . date('Y-m-d H:i:s') . "\n";
try {
  $pdo = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $out .= "connect OK " . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
  $pdo->exec('DROP DATABASE IF EXISTS `ivorypos_final_test`');
  $pdo->exec('CREATE DATABASE `ivorypos_final_test` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
  $pdo->exec('USE `ivorypos_final_test`');
  $sql = file_get_contents($f);
  $sql = preg_replace('/^\s*CREATE DATABASE IF NOT EXISTS.*?$/m', '', $sql);
  $stmts = preg_split('/;\s*\n/', $sql);
  $ok = 0; $fails = [];
  foreach ($stmts as $i => $st) {
    $st = trim($st);
    if ($st === '') continue;
    if (preg_match('/^(--[^\n]*\n)+$/', $st . "\n")) continue;
    $st = preg_replace('/^(--[^\n]*\n)+/', '', $st);
    $st = trim($st);
    if ($st === '') continue;
    try { $pdo->exec($st); $ok++; }
    catch (Exception $e) { $fails[] = "STMT#$i FAIL: " . substr(preg_replace('/\s+/', ' ', $st), 0, 130) . ' || ' . $e->getMessage(); }
  }
  $out .= "executed_ok=$ok failed=" . count($fails) . "\n";
  foreach (array_slice($fails, 0, 10) as $x) { $out .= $x . "\n"; }
  $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  $out .= 'tables(' . count($tables) . ')=' . implode(',', $tables) . "\n";
  foreach (['invoices','invoice_items','users','debtors','debtor_transactions','debtor_transaction_items','debtor_payments'] as $t) {
    $out .= (in_array($t, $tables) ? "rows $t=" . $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . "\n" : "MISSING TABLE $t\n");
  }
  $s = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) AS total, COUNT(*) AS cnt FROM invoices WHERE DATE(invoice_date)=CURDATE() AND status != 'cancelled'");
  $s->execute();
  $out .= 'dashboard_qry OK ' . json_encode($s->fetch(PDO::FETCH_ASSOC)) . "\n";
  // re-run for idempotency
  $ok2 = 0; $fail2 = 0;
  foreach ($stmts as $st) {
    $st = trim(preg_replace('/^(--[^\n]*\n)+/', '', trim($st)));
    if ($st === '' || preg_match('/^(--[^\n]*\n)+$/', $st . "\n")) continue;
    try { $pdo->exec($st); $ok2++; } catch (Exception $e) { $fail2++; }
  }
  $out .= "rerun_ok=$ok2 rerun_failed=$fail2\n";
  $pdo->exec('DROP DATABASE `ivorypos_final_test`');
  $out .= (count($fails) === 0 ? "TEST PASSED\n" : "TEST HAS FAILURES\n");
} catch (Exception $e) { $out .= 'FATAL: ' . $e->getMessage() . "\n"; }
file_put_contents($log, $out);
echo $out;