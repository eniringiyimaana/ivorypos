<?php
$f = 'd:\LenovoSoftstore\Xampp Projects\ivorypos\database\ivorypos_FINAL.sql';
$s = file_get_contents($f);
$s = preg_replace("/\n\/\*!40101 SET CHARACTER_SET_CLIENT=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40101 SET CHARACTER_SET_RESULTS=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40103 SET TIME_ZONE=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40014 SET FOREIGN_KEY_CHECKS=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40101 SET SQL_MODE=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40014 SET UNIQUE_CHECKS=.*?;\n/", "\n", $s);
$s = preg_replace("/\n\/\*!40111 SET SQL_NOTES=.*?;\n/", "\n", $s);
$s = preg_replace("/\n{3,}/", "\n\n", $s);
file_put_contents($f, $s);
echo "cleaned bytes=" . strlen($s) . "\n";
echo (strpos($s, '@OLD_CHARACTER_SET_CLIENT') === false ? "FOOTER_GONE=1\n" : "FOOTER_STILL_THERE=1\n");

