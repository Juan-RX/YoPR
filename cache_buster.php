<?php
$__cache = require __DIR__.'/cache_version.php';
define('ASSET_VERSION', (string)($__cache['v'] ?? 1));

function bust(string $path): string {
  if ($path === '' || $path[0] !== '/') $path = '/'.$path;
  $sep = str_contains($path, '?') ? '&' : '?';
  return $path.$sep.'v='.rawurlencode(ASSET_VERSION);
}
