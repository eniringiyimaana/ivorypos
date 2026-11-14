<?php
$f4 = 'd:\\LenovoSoftstore\\Xampp Projects\\ivorypos\\database\\ivorypos (4).sql';
$s = file_get_contents($f4);
preg_match_all('/INSERT INTO\s+`?([a-z_]+)`?/i', $s, $n);
echo "F4-INSERT-FLEX: " . implode(',', array_unique($n[1])) . "\n";
preg_match_all('/CREATE TABLE\s+`?([a-z_]+)`?/i', $s, $m);
echo "F4-CREATE-FLEX: " . implode(',', array_unique($m[1])) . "\n";
$lines = explode("\n", $s);
foreach ($lines as $i => $ln) {
  if (stripos($ln, 'products') !== false || stripos($ln, 'vendors') !== false || stripos($ln, 'users') !== false) {
    echo ($i+1) . ": " . substr($ln, 0, 200) . "\n";
  }
}
