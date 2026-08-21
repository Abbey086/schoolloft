<?php
$db_host = 'localhost';
$db_name = 'schoolloft';
$db_user = 'root';
$db_pass = '';

//timezone
date_default_timezone_set('Africa/Kampala');

$dsn = "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4";
            $pdo = new PDO($dsn, $db_user, $db_pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);


?>