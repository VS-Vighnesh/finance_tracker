<?php
// index.php
session_start();
require_once "db.php";

// ---------- CHECK LOGIN ----------
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION["user_id"];
$username = $_SESSION["username"];

// ---------- HANDLE LOGOUT ----------
if (isset($_GET["logout"])) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// ---------- HANDLE ADD TRANSACTION ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "add") {
    $date        = $_POST["date"] ?? "";
    $description = $_POST["description"] ?? "";
    $amount      = $_POST["amount"] ?? "";
    $type        = $_POST["type"] ?? "";
    $category    = $_POST["category"] ?? "";

    if ($date && $description && $amount && $type && $category) {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO transactions (user_id, date, description, amount, type, category) VALUES (?, ?, ?, ?, ?, ?)"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "issdss", $userId, $date, $description, $amount, $type, $category);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    header("Location: index.php");
    exit;
}

// ---------- HANDLE DELETE TRANSACTION ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "delete") {
    $id = $_POST["id"] ?? "";

    if (!empty($id)) {
        $stmt = mysqli_prepare($conn, "DELETE FROM transactions WHERE id = ? AND user_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ii", $id, $userId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    header("Location: index.php");
    exit;
}

// ---------- HANDLE EXPORT ----------
if (isset($_GET["export"])) {
    $format = $_GET["export"];
    
    // Get filtered transactions
    $whereClause = "user_id = ?";
    $params = [$userId];
    $types = "i";
    
    if (!empty($_GET["filter_type"]) && $_GET["filter_type"] !== "all") {
        $whereClause .= " AND type = ?";
        $params[] = $_GET["filter_type"];
        $types .= "s";
    }
    
    if (!empty($_GET["filter_category"])) {
        $whereClause .= " AND category LIKE ?";
        $params[] = "%" . $_GET["filter_category"] . "%";
        $types .= "s";
    }
    
    if (!empty($_GET["filter_date_from"])) {
        $whereClause .= " AND date >= ?";
        $params[] = $_GET["filter_date_from"];
        $types .= "s";
    }
    
    if (!empty($_GET["filter_date_to"])) {
        $whereClause .= " AND date <= ?";
        $params[] = $_GET["filter_date_to"];
        $types .= "s";
    }
    
    $stmt = mysqli_prepare($conn, "SELECT * FROM transactions WHERE $whereClause ORDER BY date DESC");
    
    $refs = [];
    foreach ($params as $key => $value) {
        $refs[$key] = &$params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], array_merge([$types], $refs));
    
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $exportData = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    if ($format === "csv") {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="transactions_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Date', 'Description', 'Category', 'Type', 'Amount']);
        
        foreach ($exportData as $row) {
            fputcsv($output, [
                $row['date'],
                $row['description'],
                $row['category'],
                $row['type'],
                $row['amount']
            ]);
        }
        
        fclose($output);
        exit;
    }
}

// ---------- FETCH TRANSACTIONS WITH FILTERS ----------
$transactions = [];
$totalIncome  = 0;
$totalExpense = 0;

$whereClause = "user_id = ?";
$params = [$userId];
$types = "i";

if (!empty($_GET["filter_type"]) && $_GET["filter_type"] !== "all") {
    $whereClause .= " AND type = ?";
    $params[] = $_GET["filter_type"];
    $types .= "s";
}

if (!empty($_GET["filter_category"])) {
    $whereClause .= " AND category LIKE ?";
    $params[] = "%" . $_GET["filter_category"] . "%";
    $types .= "s";
}

if (!empty($_GET["filter_date_from"])) {
    $whereClause .= " AND date >= ?";
    $params[] = $_GET["filter_date_from"];
    $types .= "s";
}

if (!empty($_GET["filter_date_to"])) {
    $whereClause .= " AND date <= ?";
    $params[] = $_GET["filter_date_to"];
    $types .= "s";
}

$stmt = mysqli_prepare($conn, "SELECT * FROM transactions WHERE $whereClause ORDER BY date DESC, id DESC");

$refs = [];
foreach ($params as $key => $value) {
    $refs[$key] = &$params[$key];
}
call_user_func_array([$stmt, 'bind_param'], array_merge([$types], $refs));

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $transactions[] = $row;

        if ($row["type"] === "income") {
            $totalIncome += (float)$row["amount"];
        } elseif ($row["type"] === "expense") {
            $totalExpense += (float)$row["amount"];
        }
    }
}
mysqli_stmt_close($stmt);

$balance = $totalIncome - $totalExpense;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Tracker - Dashboard</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">

    <header>
        <div class="header-content">
            <h1>💰 Finance Tracker</h1>
            <p>Welcome back, <?php echo htmlspecialchars($username); ?>!</p>
        </div>
        <div class="header-actions">
            <button class="theme-toggle" onclick="toggleTheme()">
                <span id="theme-icon">🌙</span>
                <span id="theme-text">Dark</span>
            </button>
            <form method="GET" style="margin: 0;">
                <button type="submit" name="logout" class="logout-btn">Logout</button>
            </form>
        </div>
    </header>

    <!-- SUMMARY CARDS -->
    <section class="summary">
        <div class="card income">
            <h2>Total Income</h2>
            <p>₹ <?php echo number_format($totalIncome, 2); ?></p>
        </div>
        <div class="card expense">
            <h2>Total Expense</h2>
            <p>₹ <?php echo number_format($totalExpense, 2); ?></p>
        </div>
        <div class="card balance">
            <h2>Balance</h2>
            <p>₹ <?php echo number_format($balance, 2); ?></p>
        </div>
    </section>

    <!-- FILTER SECTION -->
    <section class="filter-section">
        <h2>🔍 Filter Transactions</h2>
        <form method="GET" class="filter-form">
            <div class="field">
                <label for="filter_date_from">From Date</label>
                <input type="date" id="filter_date_from" name="filter_date_from" 
                       value="<?php echo htmlspecialchars($_GET['filter_date_from'] ?? ''); ?>">
            </div>

            <div class="field">
                <label for="filter_date_to">To Date</label>
                <input type="date" id="filter_date_to" name="filter_date_to"
                       value="<?php echo htmlspecialchars($_GET['filter_date_to'] ?? ''); ?>">
            </div>

            <div class="field">
                <label for="filter_type">Type</label>
                <select id="filter_type" name="filter_type">
                    <option value="all" <?php echo (!isset($_GET['filter_type']) || $_GET['filter_type'] === 'all') ? 'selected' : ''; ?>>All</option>
                    <option value="income" <?php echo (isset($_GET['filter_type']) && $_GET['filter_type'] === 'income') ? 'selected' : ''; ?>>Income</option>
                    <option value="expense" <?php echo (isset($_GET['filter_type']) && $_GET['filter_type'] === 'expense') ? 'selected' : ''; ?>>Expense</option>
                </select>
            </div>

            <div class="field">
                <label for="filter_category">Category</label>
                <input type="text" id="filter_category" name="filter_category" 
                       placeholder="Search category..."
                       value="<?php echo htmlspecialchars($_GET['filter_category'] ?? ''); ?>">
            </div>

            <button type="submit" class="btn primary">Apply Filters</button>
            <a href="index.php" class="btn secondary">Clear Filters</a>
        </form>
    </section>

    <!-- ADD TRANSACTION FORM -->
    <section class="form-section">
        <h2>➕ Add Transaction</h2>
        <form method="POST" class="transaction-form">
            <input type="hidden" name="action" value="add">

            <div class="field">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" required value="<?php echo date('Y-m-d'); ?>">
            </div>

            <div class="field">
                <label for="description">Description</label>
                <input type="text" id="description" name="description"
                       placeholder="e.g. Salary, Groceries" required>
            </div>

            <div class="field">
                <label for="amount">Amount</label>
                <input type="number" step="0.01" id="amount" name="amount" 
                       placeholder="0.00" required>
            </div>

            <div class="field">
                <label for="type">Type</label>
                <select id="type" name="type" required>
                    <option value="income">Income</option>
                    <option value="expense">Expense</option>
                </select>
            </div>

            <div class="field">
                <label for="category">Category</label>
                <input type="text" id="category" name="category"
                       placeholder="e.g. Food, Rent, Salary" required>
            </div>

            <button type="submit" class="btn primary">Add Transaction</button>
        </form>
    </section>

    <!-- TRANSACTIONS TABLE -->
    <section class="table-section">
        <div class="table-header">
            <h2>📊 Transactions</h2>
            <div class="export-buttons">
                <a href="?export=csv<?php 
                    echo !empty($_GET['filter_type']) ? '&filter_type=' . urlencode($_GET['filter_type']) : '';
                    echo !empty($_GET['filter_category']) ? '&filter_category=' . urlencode($_GET['filter_category']) : '';
                    echo !empty($_GET['filter_date_from']) ? '&filter_date_from=' . urlencode($_GET['filter_date_from']) : '';
                    echo !empty($_GET['filter_date_to']) ? '&filter_date_to=' . urlencode($_GET['filter_date_to']) : '';
                ?>" class="btn success">📥 Export CSV</a>
            </div>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Category</th>
                    <th>Type</th>
                    <th>Amount (₹)</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php if (count($transactions) === 0): ?>
                    <tr>
                        <td colspan="6" class="empty">
                            No transactions found. Add one above or adjust your filters!
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($tx["date"]); ?></td>
                            <td><?php echo htmlspecialchars($tx["description"]); ?></td>
                            <td><?php echo htmlspecialchars($tx["category"]); ?></td>
                            <td class="<?php echo htmlspecialchars($tx["type"]); ?>">
                                <?php echo htmlspecialchars($tx["type"]); ?>
                            </td>
                            <td><?php echo number_format((float)$tx["amount"], 2); ?></td>
                            <td>
                                <form method="POST"
                                      onsubmit="return confirm('Delete this transaction?');" 
                                      style="margin: 0;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$tx["id"]; ?>">
                                    <button type="submit" class="btn danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</div>

<script>
// Theme Toggle
function toggleTheme() {
    const html = document.documentElement;
    const currentTheme = html.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    html.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    
    const icon = document.getElementById('theme-icon');
    const text = document.getElementById('theme-text');
    
    if (newTheme === 'dark') {
        icon.textContent = '🌙';
        text.textContent = 'Dark';
    } else {
        icon.textContent = '☀️';
        text.textContent = 'Light';
    }
}

// Load saved theme on page load
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    
    const icon = document.getElementById('theme-icon');
    const text = document.getElementById('theme-text');
    
    if (savedTheme === 'dark') {
        icon.textContent = '🌙';
        text.textContent = 'Dark';
    } else {
        icon.textContent = '☀️';
        text.textContent = 'Light';
    }
});
</script>
</body>
</html>