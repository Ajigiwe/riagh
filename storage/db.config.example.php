<?php
declare(strict_types=1);

/**
 * Copy this file to storage/db.config.php and fill in your MySQL credentials.
 * storage/db.config.php is gitignored — NEVER commit passwords to Git.
 *
 * Local XAMPP defaults:
 *   host: 127.0.0.1 | port: 3306 | database: riahgh | username: root | password: ''
 *
 * ProFreeHost / cPanel:
 *   Copy exact Host, Database Name, Username & Password from MySQL Databases panel.
 */
return [
    'driver'   => 'mysql', // 'mysql' or 'sqlite'
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'riahgh',
    'username' => 'root',
    'password' => '',
    'charset'  => 'utf8mb4',
];
