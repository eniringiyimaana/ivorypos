<?php
// Build single clean IvoryPOS SQL from (3) + (4). Run: php _build_final.php
$f3 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (3).sql';
$f4 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (4).sql';
$out = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos_FINAL.sql';
$s3 = file_get_contents($f3);
$s4 = file_get_contents($f4);

function extractCreates($sql) {
  preg_match_all('/CREATE TABLE `([^`]+)`\s*\(.*?\n\) ENGINE=.*?;/s', $sql, $m);
  $out = [];
  foreach ($m[0] as $i => $full) { $out[$m[1][$i]] = $full; }
  return $out;
}
function extractInserts($sql) {
  preg_match_all('/INSERT INTO `([^`]+)`.*?VALUES\s*.*?(?=\n\n|\n-- |\Z)/s', $sql, $m);
  $out = [];
  foreach ($m[0] as $i => $full) {
    $t = $m[1][$i];
    $out[$t][] = trim($full);
  }
  return $out;
}
function extractAlters($sql) {
  preg_match_all('/ALTER TABLE `[^`]+`\s+ADD (?:PRIMARY KEY|UNIQUE KEY|KEY|CONSTRAINT).*?;/s', $sql, $m);
  $pks = []; $fks = [];
  foreach ($m[0] as $a) {
    if (stripos($a, 'ADD CONSTRAINT') !== false) { $fks[] = $a; }
    else { $pks[] = $a; } // PRIMARY KEY / UNIQUE KEY / KEY first
  }
  return [$pks, $fks];
}
function extractAutoIncs($sql) {
  preg_match_all('/ALTER TABLE `[^`]+`\s+MODIFY `id`.*?;/s', $sql, $m);
  return $m[0];
}

function stripInlineFKs($create) {
  // KEPT AS NO-OP: file (4) CREATEs carry inline PKs + inline FK constraints
  // and are self-contained; with FOREIGN_KEY_CHECKS=0 at file top the
  // parent/child creation order does not matter. Only file (3) CREATEs
  // need PK/AUTO_INCREMENT/FK added via ALTER (handled below).
  return $create;
}
function createHasKey($create, $alterStmt) {
  if (stripos($alterStmt, 'ADD PRIMARY KEY') !== false) {
    return stripos($create, 'PRIMARY KEY') !== false;
  }
  if (preg_match_all('/ADD\s+(?:UNIQUE KEY|KEY)\s+`([^`]+)`/', $alterStmt, $mm)) {
    foreach ($mm[1] as $name) {
      if (stripos($create, '`' . $name . '`') === false) { return false; }
    }
    return true;
  }
  return false;
}

$c3 = extractCreates($s3);
$c4 = extractCreates($s4);
$i3 = extractInserts($s3);
$i4 = extractInserts($s4);
$alters3 = extractAlters($s3);
[$pkAlters, $fkAlters] = $alters3;
$autos3 = extractAutoIncs($s3);

// Prefer newer (4) definition where table exists in both (superset columns)
$creates = $c3;
foreach ($c4 as $t => $def) { $creates[$t] = $def; }

// Desired order: parents first
$order = ['users','company_settings','categories','payment_methods','customers','vendors','products','product_variants','invoices','invoice_items','customer_payments','credit_notes','credit_note_items','debit_notes','debit_note_items','purchase_orders','purchase_order_items','bills','bill_items','vendor_payments','expenses','expense_categories','stock_movements','activity_logs','debtors','debtor_transactions','debtor_transaction_items','debtor_payments'];
$ordered = [];
foreach ($order as $t) { if (isset($creates[$t])) { $ordered[$t] = $creates[$t]; unset($creates[$t]); } }
foreach ($creates as $t => $def) { $ordered[$t] = $def; }

// Normalize: IF NOT EXISTS + strip inline FK constraints (added via ALTER later)
foreach ($ordered as $t => &$def) {
  $def = preg_replace('/^CREATE TABLE `/m', 'CREATE TABLE IF NOT EXISTS `', $def, 1);
  $def = stripInlineFKs($def);
}
unset($def);

// Keep only PK/index ALTERs not already inline in the CREATE
$pkOnly = [];
foreach ($pkAlters as $a) {
  if (preg_match('/ALTER TABLE `([^`]+)`/', $a, $m)) {
    $t = $m[1];
    if (isset($ordered[$t]) && createHasKey($ordered[$t], $a)) { continue; }
  }
  $pkOnly[] = $a;
}
$pkAlters = $pkOnly;
// extra FKs for debtor tables (from debtors.sql / live dump design)
$fkAlters[] = "ALTER TABLE `debtors` ADD CONSTRAINT `debtors_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;";
$fkAlters[] = "ALTER TABLE `debtor_transactions` ADD CONSTRAINT `debtor_transactions_ibfk_1` FOREIGN KEY (`debtor_id`) REFERENCES `debtors` (`id`) ON DELETE CASCADE;";

// Merge inserts: (3) seeds + (4) live data. For dup tables keep both, de-dupe by id later via IGNORE.
$inserts = [];
foreach ([$i3, $i4] as $set) {
  foreach ($set as $t => $stmts) {
    foreach ($stmts as $st) {
      // make re-runnable: INSERT -> INSERT IGNORE
      $st = preg_replace('/^INSERT INTO /m', 'INSERT IGNORE INTO ', $st, 1);
      // ensure trailing semicolon
      $st = rtrim($st);
      if (substr($st, -1) !== ';') $st .= ';';
      $inserts[] = $st;
    }
  }
}

$allTables = array_keys($ordered);
$drops = [];
foreach (array_reverse($allTables) as $t) { $drops[] = "DROP TABLE IF EXISTS `$t`;"; }

$sql = "-- IvoryPOS FINAL combined database\n-- Built from `ivorypos (3).sql` (full 24-table schema) + `ivorypos (4).sql` (debtors + live data)\n-- Import: mysql -h127.0.0.1 -uroot ivorypos < ivorypos_FINAL.sql\n-- Safe to re-run (IF NOT EXISTS + INSERT IGNORE).\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\nCREATE DATABASE IF NOT EXISTS `ivorypos` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;\nUSE `ivorypos`;\n\n-- Drops (children first) --\n" . implode("\n", $drops) . "\n\n-- Creates --\n" . implode("\n\n", array_values($ordered)) . "\n\n-- Keys added by original dump (kept, guarded) --\n";
foreach ($pkAlters as $a) { $sql .= $a . "\n"; }
foreach ($autos3 as $a) { $sql .= $a . "\n"; }
foreach ($fkAlters as $a) { $sql .= $a . "\n"; }
$sql .= "\nSET FOREIGN_KEY_CHECKS=0;\n\n-- Data (seeds from (3) + live rows from (4)) --\n" . implode("\n\n", $inserts) . "\n\nSET FOREIGN_KEY_CHECKS=1;\n";
file_put_contents($out, $sql);
echo "wrote $out bytes=" . strlen($sql) . " tables=" . count($ordered) . " insert_stmts=" . count($inserts) . "\n";
echo "TABLES: " . implode(',', array_keys($ordered)) . "\n";
