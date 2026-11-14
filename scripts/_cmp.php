<?php
$s4 = file_get_contents(__DIR__ . '/../database/ivorypos (4).sql');
$s3 = file_get_contents(__DIR__ . '/../database/ivorypos (3).sql');
function showCreate($s, $t) {
  if (preg_match('/CREATE TABLE `' . preg_quote($t, '/') . '`.*?ENGINE=.*?;/s', $s, $m)) {
    echo "=== $t ===\n" . $m[0] . "\n\n";
  } else echo "=== $t NOT FOUND ===\n";
}
foreach (['company_settings','payment_methods','expense_categories','customer_payments','vendor_payments','expenses','debtors','debtor_transactions','debtor_transaction_items','debtor_payments'] as $t) {
  echo "########## FILE4: $t ##########\n";
  showCreate($s4, $t);
}
foreach (['company_settings','payment_methods','expense_categories','customer_payments','vendor_payments','expenses'] as $t) {
  echo "########## FILE3: $t ##########\n";
  showCreate($s3, $t);
}
