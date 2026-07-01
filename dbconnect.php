<?php
// XAMPP default settings
$host = "localhost";
$username = "root";
$password = "";          // default XAMPP = empty
$dbname = "elearningdb";   // change to your database name

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset
$conn->set_charset("utf8mb4");
?>