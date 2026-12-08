<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_alter('display_startup_errors', 1);
require_once __DIR__ . '/../app/bootstrap.php';

Flight::set('flight.log_errors', true);
Flight::set('flight.handle_errors', true);
Flight::start();
