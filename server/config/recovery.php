<?php

return [
    'dump_binary' => env('MYSQL_DUMP_BINARY', 'mysqldump'),
    'client_binary' => env('MYSQL_CLIENT_BINARY', 'mysql'),
    'timeout_seconds' => (int) env('MYSQL_OPERATION_TIMEOUT', 300),
];
