<?php
$base = 'd:/LenovoSoftstore/Xampp Projects/ivorypos/database/';
foreach (['ivorypos (3).sql','ivorypos (4).sql'] as $f) {
  $a = file_get_contents($base.$f);
  preg_match_all('/CREATE TABLE `[^`]+` \(.*?\) ENGINE.*?;/s', $a, $m);
  echo "=== $f : ".count($m[0])." creates ===\n";
  foreach ($m[0] as $blk) {
    if (preg_match('/CREATE TABLE `([^`]+)`/', $blk, $t)) {
      $cols = [];
      if (preg_match_all('/^\s*`([^`]+)`/m', $blk, $cm)) { $cols = $cm[1]; }
      echo $t[1].': '.implode(',', $cols)."\n";
    }
  }
  echo "---\n";
}



