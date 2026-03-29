<?php
require_once __DIR__ . "/../security_validator.php"; // alias to existing validator

// If you prefer, you can keep this file as a proxy to the root validator class.
// We simply declare the same class by including the original file for backward compatibility.

if (!class_exists('SecurityValidator')) {
    require_once __DIR__ . "/../security_validator.php";
}
