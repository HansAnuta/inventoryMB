<?php
// api/web_logout.php
session_start();
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// Securely wipe all session variables and destroy the session file
session_unset();
session_destroy();

echo json_encode(["success" => true, "message" => "Logged out securely."]);
?>