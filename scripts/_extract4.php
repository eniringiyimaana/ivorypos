<?php
// Extract full CREATE blocks for the 6 overlapping tables from (4)
$f4 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (4).sql';
$s = file_get_contents($f4);
$want = ['company_settings','payment_methods','expense_categories','customer_payments','vendor_payments','expenses','debtor_transactions'];
foreach ($want as $t) {
  $pos = stripos($s, 'CREATE TABLE `'.$t.'`');
  if ($pos === false) { echo "== $t NOT FOUND ==\n"; continue; }
  // find matching ENGINE...; end
  $sub = substr($s, $pos, 6000);
  $end = stripos($sub, 'ENGINE=InnoDB');
  $end2 = stripos($sub, ';', $end);
  $block = substr($sub, 0, $end2+1);
  echo "===== $t =====\n" . $block . "\n\n";
}
