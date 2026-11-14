-- scan helper
<?php
function tables($f){ $s=file_get_contents($f); preg_match_all('/CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`/i',$s,$m); return $m[1]; }
function inserts($f){ $s=file_get_contents($f); preg_match_all('/INSERT INTO\s+`([^`]+)`/i',$s,$m); return array_count_values($m[1]); }
$b='D:/LenovoSoftstore/Xampp Projects/ivorypos/database/';
foreach (['ivorypos (3).sql','ivorypos (4).sql','ivorypos_FINAL.sql'] as $fn){
  $p=$b.$fn; echo "== $fn (".filesize($p)." bytes) ==\n";
  echo "TABLES: ".implode(',',tables($p))."\n";
  $ins=inserts($p); echo "INSERTS:\n"; foreach($ins as $t=>$c){ echo "  $t x$c\n"; }
  echo "\n";
}
