<?php
// Runs every tests/*_test.php at the same time and prints the results.
$run = [];
foreach (glob(__DIR__ . '/*_test.php') as $f) {
    $ext = extension_loaded('zip') ? [] : ['-d', 'extension=zip'];
    $p = proc_open([PHP_BINARY, ...$ext, $f], [1 => ['file', $log = tempnam(sys_get_temp_dir(), 'lt'), 'w'], 2 => ['file', $log, 'a']], $pipes);
    $run[] = [$p, $log];
}
$bad = 0;
foreach ($run as [$p, $log]) {
    while (($s = proc_get_status($p))['running']) {
        usleep(20000);
    }
    echo file_get_contents($log);
    unlink($log);
    $bad += $s['exitcode'] === 0 ? 0 : 1;
}
exit($bad ? 1 : 0);
