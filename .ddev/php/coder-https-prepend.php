<?php

/**
 * Coder workspace: TLS terminates at the edge; PHP must see HTTPS before Drupal
 * builds the request (settings.php loads too late to fix absolute URLs).
 */

if (PHP_SAPI === 'cli') {
  return;
}

$host = $_SERVER['HTTP_HOST'] ?? '';
$hostName = $host;
if (str_contains($host, ':')) {
  [$hostName] = explode(':', $host, 2);
}
if ($hostName === '' || !str_ends_with($hostName, '.code.dinu.dev')) {
  return;
}

// Edge TLS with an internal HTTP upstream may send Host: …:80. Absolute URLs then
// become https://…:80 and the browser raises ERR_SSL_PROTOCOL_ERROR on API calls.
if (str_contains($host, ':')) {
  [, $port] = explode(':', $host, 2);
  if ($port === '80' || $port === '443') {
    $_SERVER['HTTP_HOST'] = $hostName;
  }
}

$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$_SERVER['HTTP_X_FORWARDED_PORT'] = '443';