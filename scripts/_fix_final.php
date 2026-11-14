<?php
// Rebuild FINAL v2: inline PK/KEY/FK/AUTO_INCREMENT so no ALTERs needed (fully re-runnable).
$f3 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (3).sql';
$f4 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (4).sql';
$out = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos_FINAL.sql';
$s3 = file_get_contents($f3);
$s4 = file_get_contents($f4);

function extractCreates($sql) {
  preg_match_all('/CREATE TABLE `([^`]+)`\s*\(\s*\n(.*?)\n\) ENGINE=(.*?);/s', $sql, $m, PREG_SET_ORDER);
  $out = [];
  foreach ($m as $mm) { $out[$mm[1]] = ['cols' => trim($mm[2]), 'engine' => trim($mm[3])]; }
  return $out;
}
function extractInserts($sql) {
  preg_match_all('/INSERT INTO `([^`]+)`.*?VALUES\s*.*?(?=\n\n|\n-- |\Z)/s', $sql, $m);
  $out = [];
  foreach ($m[0] as $i => $full) { $out[$m[1][$i]][] = trim($full); }
  return $out;
}

$c3 = extractCreates($s3);
$c4 = extractCreates($s4);
$i3 = extractInserts($s3);
$i4 = extractInserts($s4);

// Collect ALTER extras from (3) per table
$keys = []; $constraints = []; $autoIncTail = [];
preg_match_all('/ALTER TABLE `([^`]+)`\s+ADD (PRIMARY KEY|UNIQUE KEY|KEY).*?;/s', $s3, $km, PREG_SET_ORDER);
foreach ($km as $mm) {
  $t = $mm[1];
  // split "ADD a,\n  ADD b;" -> lines
  $body = preg_replace('/^ALTER TABLE `[^`]+`\s+/s', '', $mm[0]);
  $body = rtrim($body, ';');
  $keys[$t][] = $body;
}
preg_match_all('/ALTER TABLE `([^`]+)`\s+ADD CONSTRAINT.*?;/s', $s3, $cm, PREG_SET_ORDER);
foreach ($cm as $mm) {
  $t = $mm[1];
  $body = preg_replace('/^ALTER TABLE `[^`]+`\s+/s', '', $mm[0]);
  $body = rtrim($body, ';');
  $constraints[$t][] = $body;
}
preg_match_all('/ALTER TABLE `([^`]+)`\s+MODIFY `id`.*?;/s', $s3, $am, PREG_SET_ORDER);
foreach ($am as $mm) {
  if (strpos($mm[0], 'AUTO_INCREMENT=') !== false) {
    preg_match('/AUTO_INCREMENT=(\d+)/', $mm[0], $av);
    $autoIncTail[$mm[1]] = ' AUTO_INCREMENT=' . $av[1];
  }
}

// Build full definitions for (3) tables
$full = [];
foreach ($c3 as $t => $d) {
  $cols = $d['cols'];
  // ensure id AUTO_INCREMENT
  $cols = preg_replace('/`id` int\(11\) NOT NULL,/', '`id` int(11) NOT NULL AUTO_INCREMENT,', $cols, 1);
  $extras = [];
  if (!empty($keys[$t])) {
    foreach ($keys[$t] as $kblock) {
      // kblock like "ADD PRIMARY KEY (`id`),\n  ADD KEY `x`..."
      $parts = preg_split('/,\s*\n\s*ADD /', $kblock);
      foreach ($parts as $p) {
        $p = preg_replace('/^ADD /', '', trim($p));
        $extras[] = $p;
      }
    }
  }
  if (!empty($constraints[$t])) {
    foreach ($constraints[$t] as $cblock) {
      $parts = preg_split('/,\s*\n\s*ADD /', $cblock);
      foreach ($parts as $p) {
        $p = preg_replace('/^ADD /', '', trim($p));
        $extras[] = $p;
      }
    }
  }
  $tail = $autoIncTail[$t] ?? '';
  $create = "CREATE TABLE IF NOT EXISTS `$t` (\n  $cols";
  if ($extras) { $create .= ",\n  " . implode(",\n  ", $extras); }
  $create .= "\n) ENGINE=" . $d['engine'] . $tail . ";";
  // engine from (3) lacks AUTO_INCREMENT seed except via MODIFY tail; keep tail
  $full[$t] = $create;
}
// Tables only in (4) (debtors family) - already complete, just add IF NOT EXISTS
foreach ($c4 as $t => $d) {
  if (isset($full[$t])) {
    // TABLE EXISTS IN BOTH: prefer (4) column set (superset) but keep merged keys?
    // (4) defs for company_settings/payment_methods already complete inline. Use (4) as-is.
    $create = "CREATE TABLE IF NOT EXISTS `$t` (\n" . $d['cols'] . "\n) ENGINE=" . $d['engine'] . ";";
    $full[$t] = $create;
  } else {
    $create = "CREATE TABLE IF NOT EXISTS `$t` (\n" . $d['cols'] . "\n) ENGINE=" . $d['engine'] . ";";
    $full[$t] = $create;
  }
}

$order = ['users','company_settings','categories','payment_methods','customers','vendors','products','product_variants','invoices','invoice_items','customer_payments','credit_notes','credit_note_items','debit_notes','debit_note_items','purchase_orders','purchase_order_items','bills','bill_items','vendor_payments','expense_categories','expenses','stock_movements','activity_logs','debtors','debtor_transactions','debtor_transaction_items','debtor_payments'];
$ordered = [];
foreach ($order as $t) { if (isset($full[$t])) { $ordered[$t] = $full[$t]; unset($full[$t]); } }
foreach ($full as $t => $def) { $ordered[$t] = $def; }

$drops = [];
foreach (array_reverse(array_keys($ordered)) as $t) { $drops[] = "DROP TABLE IF EXISTS `$t`;"; }

// Inserts: live (4) FIRST so it wins on duplicate PK with INSERT IGNORE, then seeds (3)
$inserts = [];
foreach ([$i4, $i3] as $set) {
  foreach ($set as $t => $stmts) {
    foreach ($stmts as $st) {
      $st = preg_replace('/^INSERT INTO /m', 'INSERT IGNORE INTO ', $st, 1);
      $st = rtrim($st);
      if (substr($st, -1) !== ';') $st .= ';';
      $inserts[] = $st;
    }
  }
}

$sql = "-- IvoryPOS FINAL combined database (v2)\n-- Source: `ivorypos (3).sql` = full 24-table schema + seeds; `ivorypos (4).sql` = debtors + live data (BELIJIM)\n-- Import: mysql -h127.0.0.1 -uroot ivorypos < ivorypos_FINAL.sql\n-- Re-runnable: DROPs + IF NOT EXISTS + INSERT IGNORE, no separate ALTERs (all keys inline).\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\nCREATE DATABASE IF NOT EXISTS `ivorypos` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;\nUSE `ivorypos`;\n\n-- Drops (children first) --\n" . implode("\n", $drops) . "\n\n-- Creates (parents first, keys inline) --\n" . implode("\n\n", array_values($ordered)) . "\n\nSET FOREIGN_KEY_CHECKS=0;\n\n-- Data: live rows from (4) first, then seeds from (3) --\n" . implode("\n\n", $inserts) . "\n\nSET FOREIGN_KEY_CHECKS=1;\n";
file_put_contents($out, $sql);
echo "wrote $out bytes=" . strlen($sql) . " tables=" . count($ordered) . " inserts=" . count($inserts) . "\n";
echo "TABLES: " . implode(',', array_keys($ordered)) . "\n";
