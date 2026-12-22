<?php
// Local development only: php -S 127.0.0.1:8090 -t public bin/dev-server.php
$p = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#^/_build/[\w.-]+$#', $p) && is_file(dirname(__DIR__) . '/public' . $p)) {
    return false;
}
require dirname(__DIR__) . '/public/index.php';
