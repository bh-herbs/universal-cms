<?php

// Runs before every request (auto_prepend_file) and records its peak memory and time for the report.
if (PHP_SAPI === 'cli') {
    return;
}

register_shutdown_function(function () {
    $line = sprintf("%d\t%d\t%s %s\n", memory_get_peak_usage(true) / 1048576, (microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, $_SERVER['REQUEST_METHOD'], strtok($_SERVER['REQUEST_URI'], '?'));
    file_put_contents('/tmp/memory.log', $line, FILE_APPEND | LOCK_EX);
});
