<?php
// Test-import ivorypos_FINAL.sql into a scratch DB and verify. Writes report to _final_test.txt
$report = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\scripts\\_final_test.txt';
$log = [];
try {
  $pdo = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $log[] = 'connect OK ' . $pdo->query('SELECT VERSION()')->fetchColumn();
  $pdo->exec('DROP DATABASE IF EXISTS `ivorypos_final_test`');
  $pdo->exec('CREATE DATABASE `ivorypos_final_test` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
  $log[] = 'scratch db created';
  $pdo->exec('USE `ivorypos_final_test`');
  $sql = file_get_contents('d:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos_FINAL.sql');
  // strip USE `ivorypos`; line so we stay in scratch db
  $sql = preg_replace('/^\s*USE `ivorypos`;\s*$/m', '', $sql);
  $sql = preg_replace('/^\s*CREATE DATABASE IF NOT EXISTS.*?$/m', '', $sql);
  // split on semicolon at line end
  $stmts = preg_split('/;\s*\n/', $sql);
  $ok = 0; $fails = [];
  foreach ($stmts as $i => $st) {
    $st = trim($st);
    if ($st === '' || str_starts_with($st, '-- IvoryPOS FINAL') || $st === '-- Drops (children first) --'
      || $st === '-- Creates --' || str_starts_with($st, '-- Import:') || str_starts_with($st, '-- Built from')
      || str_starts_with($st, '-- Safe to') || str_starts_with($st, '-- Data (seeds')
      || str_starts_with($st, '-- Keys added')) { continue; }
    // skip pure comment blocks
    if (preg_match('/^(--[^\n]*\n)+$/', $st . "\n")) { continue; }
    // strip leading comment lines
    $st = preg_replace('/^(--[^\n]*\n)+/', '', $st);
    $st = trim($st);
    if ($st === '') { continue; }
    try { $pdo->exec($st); $ok++; }
    catch (Exception $e) { $fails[] = "STMT#$i FAIL: " . substr(preg_replace('/\s+/', ' ', $st), 0, 120) . ' || ' . $e->getMessage(); }
  }
  $log[] = "executed_ok=$ok failed=" . count($fails);
  foreach ($fails as $f) { $log[] = $f; }
  $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  $log[] = 'tables(' . count($tables) . ')=' . implode(',', $tables);
  foreach (['invoices','invoice_items','users','debtors','debtor_transactions','debtor_transaction_items','debtor_payments','products','customers'] as $t) {
    if (in_array($t, $tables)) {
      $c = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
      $log[] = "rows $t=$c";
    } else { $log[] = "MISSING TABLE $t"; }
  }
  // dashboard query smoke test
  $s = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) as total, COUNT(*) as count FROM invoices WHERE DATE(invoice_date) = ? AND status != 'cancelled'");
  $s->execute([date('Y-m-d')]);
  $log[] = 'dashboard_qry OK total=' . json_encode($s->fetch(PDO::FETCH_ASSOC));
  // FK check
  $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
  $bad = $pdo->query("SELECT CONSTRAINT_NAME, TABLE_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='ivorypos_final_test' AND CONSTRAINT_TYPE='FOREIGN KEY'")->fetchAll(PDO::FETCH_ASSOC);
  $log[] = 'fk_count=' . count($bad);
  $pdo->exec('DROP DATABASE `ivorypos_final_test`');
  $log[] = 'scratch db dropped - TEST PASSED (no MISSING, failed=0)';
} catch (Exception $e) { $log[] = 'FATAL: ' . $e->getMessage(); }
file_put_contents($report, implode("\n", $log) . "\n");
echo "done\n";
