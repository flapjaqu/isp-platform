<?php
/**
 * Test bootstrap file
 */

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Define application paths
define('APP_ROOT', dirname(__DIR__));

// Include the Composer autoloader if it exists
$autoloader = APP_ROOT . '/vendor/autoload.php';
if (file_exists($autoloader)) {
    require_once $autoloader;
}

// Set up any test environment variables
putenv('APP_ENV=testing');

// Include any test helpers
require_once __DIR__ . '/TestCase.php';
