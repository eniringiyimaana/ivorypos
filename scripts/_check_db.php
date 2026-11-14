<?php
// Check current DB state -> writes _db_tables.txt
require_once __DIR__ . '/../includes/functions.php';
$out = '';
try {
  $db = getDB();
  $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  $out .= "TABLE_COUNT=" . count($tables) . "\n";
  $out .= implode("\n", $tables) . "\n";
  foreach (['invoices','users','debtors','debtor_transactions'] as $t) {
    try {
      $c = $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
      $out .= "COUNT $t=$c\n";
    } catch (Exception $e) { $out .= "COUNT $t=ERROR " . $e->getMessage() . "\n"; }
  }
} catch (Exception $e) { $out .= "CONNECT_ERROR " . $e->getMessage() . "\n"; }
file_put_contents(__DIR__ . '/_db_tables.txt', $out);
echo $out;
