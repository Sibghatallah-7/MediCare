<?php
declare(strict_types=1);

require_once __DIR__ . '/database.example.php';

$envHost = getenv('DB_HOST');
$envName = getenv('DB_NAME');
$envUser = getenv('DB_USER');
$envPass = getenv('DB_PASS');

define('DB_HOST', $envHost !== false ? $envHost : '127.0.0.1');
define('DB_NAME', $envName !== false ? $envName : 'medicare_pharmacy_db');
define('DB_USER', $envUser !== false ? $envUser : 'root');
define('DB_PASS', $envPass !== false ? $envPass : '');
