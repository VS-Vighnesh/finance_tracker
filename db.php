<?php
// db.php
$host = "localhost";
$dbname = "finance_tracker";
$username = "root";
$password = "";

$conn = mysqli_connect($host, $username, $password, $dbname);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Create users table if it doesn't exist
$createUsersTable = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

mysqli_query($conn, $createUsersTable);

// Create transactions table with user_id if it doesn't exist
$createTransactionsTable = "CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    date DATE NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    category VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

mysqli_query($conn, $createTransactionsTable);

// Check if user_id column exists in transactions table (for existing databases)
$checkColumn = mysqli_query($conn, "SHOW COLUMNS FROM transactions LIKE 'user_id'");
if (mysqli_num_rows($checkColumn) == 0) {
    // Add user_id column if it doesn't exist
    mysqli_query($conn, "ALTER TABLE transactions ADD COLUMN user_id INT NOT NULL DEFAULT 1");
    mysqli_query($conn, "ALTER TABLE transactions ADD FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE");
}
?>