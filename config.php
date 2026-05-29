<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Dar_es_Salaam');

define('APP_NAME', 'ZKTeco Attendance Server');
define('APP_RUNTIME', 'php');
define('APP_BASE_IP', '192.168.1.17');

define('MYSQL_SOCKET', '/Applications/MAMP/tmp/mysql/mysql.sock');
define('MYSQL_HOST', '127.0.0.1');
define('MYSQL_PORT', 8889);
define('MYSQL_USER', 'root');
define('MYSQL_PASSWORD', 'root');
define('MYSQL_DATABASE', 'zk_attendance');

define('DEFAULT_DEVICE_SERIAL', 'GED7261001013');
define('DEFAULT_TIMEZONE', '0000000100000000');
