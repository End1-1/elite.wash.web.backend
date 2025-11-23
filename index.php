<?php
# © 2025 , Kudryashov Vasili
# Created: 2025-05-25 13:31:11
# Last Modified: 2025-05-25 13:31:11

const DEBUG = true;
define("LANG", "hy");

error_reporting(E_ALL);
ini_set("display_errors", "On");
ini_set("memory_limit", "4512M");
date_default_timezone_set("Asia/Yerevan");

require_once __DIR__ . "/functions/die-with-code.php";
require_once __DIR__ . "/functions/validate.php";
require_once __DIR__ . "/functions/translator.php";

# Get bearer token from Authorization header
$bearerToken = "";
if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
} elseif (function_exists('getallheaders')) {
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;
}
if (isset($authHeader) && preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
    $bearerToken = $matches[1];
}

# Set all warnings to be treated as errors
function stacktrace_error_handler($errno, $message, $file, $line)
{
    if ($errno === E_WARNING) {
        debug_print_backtrace();
    }
    return false;
}
set_error_handler("stacktrace_error_handler");
# Correct error generation
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain'); // или application/json
        }
        echo "Fatal error: {$error['message']} in {$error['file']} on line {$error['line']}";
    }
});

function toPascalCase($str) {
    return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $str)));
}

$requestUri = $_SERVER['REQUEST_URI'];
$scriptName = $_SERVER['SCRIPT_NAME'];
$basePath = dirname($scriptName);
$path = substr($requestUri, strlen($basePath));
$pathArray = explode("/", $path);
array_shift($pathArray);

if (count($pathArray) < 2) {
    dieWithCode("Invalid request path. Expected format: /controller/action");
}

if (!file_exists(__DIR__ . "/" . $pathArray[0] . ".php")) {
    dieWithCode("File not found: {$pathArray[0]}", 404);
}

require_once __DIR__ . "/" . $pathArray[0] . ".php";
$controllerName = toPascalCase($pathArray[0]);
if (!class_exists($controllerName)) {
    dieWithCode("Class not found: {$pathArray[0]}");
}

$controller = new $controllerName();
if (!method_exists($controller, $pathArray[1])) {
    dieWithCode("Method not found: {$pathArray[1]}");
}

if (!$controller->auth($bearerToken) ) {
    dieWithCode("Unauthorized", 401);
}


$requestString = file_get_contents("php://input");
$jsonParams = json_decode($requestString) ;
if (json_last_error() !== JSON_ERROR_NONE) {
    dieWithCode("Invalid JSON in request body $requestString", 400);
}
$controller->{$pathArray[1]}($jsonParams);



