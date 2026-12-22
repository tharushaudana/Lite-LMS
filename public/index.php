<?php
// The only PHP file inside the web root.
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';

if (!Lite\App::installed()) {
    http_response_code(503);
    exit('Lite-LMS is not installed yet. See docs/install.md');
}
Lite\App::run();
