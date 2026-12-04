<?php
// Prints the layout of a PHP config file with every value hidden, so a syntax
// error can be found from the deploy log without exposing passwords or keys.
// Usage: php config-shape.php path/to/config.php
$f = $argv[1] ?? '';
if (!is_file($f)) { exit("no file $f\n"); }
 $src = file_get_contents($f);
$t = token_get_all($src); $out = []; $n = count($t);
for ($i = 0; $i < $n; $i++) {
  $tok = $t[$i];
  if (is_array($tok)) { [$id, $txt, $line] = $tok; } else { $id = null; $txt = $tok; }
  if (!isset($line)) continue;
  if ($id === T_WHITESPACE) { $line += substr_count($txt, "\n"); continue; }
  if ($id === T_CONSTANT_ENCAPSED_STRING) {
    $j = $i + 1; while ($j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
    $isKey = $j < $n && is_array($t[$j]) && $t[$j][0] === T_DOUBLE_ARROW && preg_match('/^\'[a-z_]{1,20}\'$/', $txt);
    $show = $isKey ? $txt : "'…'";
  } elseif ($id === T_COMMENT) { $show = '//…'; }
  elseif ($id === T_LNUMBER || $id === T_STRING) { $show = in_array(strtolower($txt), ['true','false','null']) ? $txt : '#'; }
  elseif ($id !== null) { $show = in_array($id, [T_DOUBLE_ARROW, T_ARRAY, T_RETURN]) ? $txt : token_name($id); }
  else { $show = $txt; }
  $out[$line][] = $show;
  if (is_array($tok)) $line += substr_count($txt, "\n");
}
foreach ($out as $l => $parts) printf("%3d  %s\n", $l, implode(' ', $parts));
