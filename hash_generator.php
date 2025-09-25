<?php
// Create this file as hash_generator.php and run it to get the correct hash

$password = "admin123";
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "Password: " . $password . "<br>";
echo "Hash: " . $hash . "<br>";

// Test if the hash works
if (password_verify($password, $hash)) {
    echo "Hash verification: SUCCESS<br>";
} else {
    echo "Hash verification: FAILED<br>";
}
?>