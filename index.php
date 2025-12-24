<?php
// index.php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION["user_id"];
$username = $_SESSION["username"];

if (isset($_GET["logout"])) {
    session_destroy();
    header("Location: home.php");
    exit;
}

// Handle CSV Export
if (isset($_GET["export"]) && $_GET["export"] === "csv") {
    $stmt = mysqli_prepare($conn, "SELECT * FROM transactions WHERE user_id = ? ORDER BY date DESC");
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $exportData = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="finance_tracker_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Header row
    fputcsv($output, ['Date', 'Description', 'Category', 'Type', 'Amount (₹)']);
    
    // Data rows
    foreach ($exportData as $row) {
        fputcsv($output, [
            $row['date'],
            $row['description'],
            $row['category'],
            ucfirst($row['type']),
            number_format($row['amount'], 2)
        ]);
    }
    
    fclose($output);
    exit;
}

// Handle add transaction
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "add") {
    $date = $_POST["date"] ?? "";
    $description = $_POST["description"] ?? "";
    $amount = $_POST["amount"] ?? "";
    $type = $_POST["type"] ?? "";
    $category = $_POST["category"] ?? "";

    if ($date && $description && $amount && $type && $category) {
        $stmt = mysqli_prepare($conn, "INSERT INTO transactions (user_id, date, description, amount, type, category) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "issdss", $userId, $date, $description, $amount, $type, $category);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
    header("Location: index.php");
    exit;
}

// Handle delete transaction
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

// Fetch transactions
$transactions = [];
$totalIncome = 0;
$totalExpense = 0;
$categoryData = [];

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
            
            // Aggregate by category
            $cat = $row["category"];
            if (!isset($categoryData[$cat])) {
                $categoryData[$cat] = 0;
            }
            $categoryData[$cat] += (float)$row["amount"];
        }
    }
}
mysqli_stmt_close($stmt);

$balance = $totalIncome - $totalExpense;

// Recent transactions (last 5)
$recentTransactions = array_slice($transactions, 0, 5);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Tracker - Dashboard</title>
    <link rel="stylesheet" href="dashboard-style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<div class="dashboard-container">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <div class="logo-icon">F</div>
                <span>Finance Tracker</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="#" class="nav-item active">
                <span class="nav-icon">📊</span>
                <span>Dashboard</span>
            </a>
            <a href="#transactions" class="nav-item">
                <span class="nav-icon">💳</span>
                <span>Transactions</span>
            </a>
            <a href="#analytics" class="nav-item">
                <span class="nav-icon">📈</span>
                <span>Analytics</span>
            </a>
            <a href="#all-transactions" class="nav-item">
                <span class="nav-icon">📋</span>
                <span>All Records</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-profile">
                <div class="user-avatar"><?php echo strtoupper(substr($username, 0, 1)); ?></div>
                <div class="user-info">
                    <p class="user-name"><?php echo htmlspecialchars($username); ?></p>
                    <p class="user-email">Premium</p>
                </div>
            </div>
            <form method="GET" style="margin: 0;">
                <button type="submit" name="logout" class="logout-btn">
                    <span>🚪</span> Logout
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Header -->
        <header class="dashboard-header">
            <div>
                <h1>Welcome back, <?php echo htmlspecialchars($username); ?>! 👋</h1>
                <p>Here's what's happening with your finances today</p>
            </div>
            <div class="header-actions">
                <a href="?export=csv" class="btn btn-export" title="Export all transactions to CSV">
                    📥 Export CSV
                </a>
                <button class="theme-toggle" onclick="toggleTheme()" id="theme-toggle">
                    <span id="theme-icon">🌙</span>
                </button>
            </div>
        </header>

        <!-- Stats Cards -->
        <section class="stats-grid">
            <div class="stat-card income-card">
                <div class="stat-header">
                    <span class="stat-icon">💰</span>
                    <h3>Total Income</h3>
                </div>
                <p class="stat-value">₹<?php echo number_format($totalIncome, 2); ?></p>
                <span class="stat-trend positive">+12.5% from last month</span>
            </div>

            <div class="stat-card expense-card">
                <div class="stat-header">
                    <span class="stat-icon">💸</span>
                    <h3>Total Expense</h3>
                </div>
                <p class="stat-value">₹<?php echo number_format($totalExpense, 2); ?></p>
                <span class="stat-trend negative">+8.2% from last month</span>
            </div>

            <div class="stat-card balance-card">
                <div class="stat-header">
                    <span class="stat-icon">📊</span>
                    <h3>Balance</h3>
                </div>
                <p class="stat-value">₹<?php echo number_format($balance, 2); ?></p>
                <span class="stat-trend <?php echo $balance >= 0 ? 'positive' : 'negative'; ?>">
                    <?php echo $balance >= 0 ? 'Healthy' : 'Needs attention'; ?>
                </span>
            </div>

            <div class="stat-card transactions-card">
                <div class="stat-header">
                    <span class="stat-icon">🔄</span>
                    <h3>Transactions</h3>
                </div>
                <p class="stat-value"><?php echo count($transactions); ?></p>
                <span class="stat-trend">Total records</span>
            </div>
        </section>

        <!-- Charts Section -->
        <section class="charts-section" id="analytics">
            <div class="chart-card">
                <h3>📊 Expense by Category</h3>
                <canvas id="categoryChart"></canvas>
            </div>

            <div class="chart-card">
                <h3>📈 Income vs Expense</h3>
                <canvas id="incomeExpenseChart"></canvas>
            </div>
        </section>

        <!-- Add Transaction Form -->
        <section class="form-card" id="add-transaction">
            <h2>➕ Add New Transaction</h2>
            <form method="POST" class="transaction-form">
                <input type="hidden" name="action" value="add">
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>

                    <div class="form-group">
                        <label>Type</label>
                        <select name="type" required>
                            <option value="income">💰 Income</option>
                            <option value="expense">💸 Expense</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Amount (₹)</label>
                        <input type="number" step="0.01" name="amount" placeholder="0.00" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Description</label>
                        <input type="text" name="description" placeholder="e.g., Salary, Groceries" required>
                    </div>

                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" placeholder="e.g., Food, Rent, Salary" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Add Transaction</button>
            </form>
        </section>

        <!-- Recent Transactions -->
        <section class="transactions-section" id="transactions">
            <div class="section-header">
                <h2>💳 Recent Transactions</h2>
                <a href="#all-transactions" class="btn btn-secondary">View All</a>
            </div>

            <div class="transactions-list">
                <?php if (count($recentTransactions) === 0): ?>
                    <div class="empty-state">
                        <span class="empty-icon">📭</span>
                        <p>No transactions yet</p>
                        <a href="#add-transaction" class="btn btn-primary">Add Your First Transaction</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($recentTransactions as $tx): ?>
                        <div class="transaction-item <?php echo $tx['type']; ?>">
                            <div class="transaction-icon">
                                <?php echo $tx['type'] === 'income' ? '💰' : '💸'; ?>
                            </div>
                            <div class="transaction-details">
                                <h4><?php echo htmlspecialchars($tx['description']); ?></h4>
                                <p><?php echo htmlspecialchars($tx['category']); ?> • <?php echo date('M d, Y', strtotime($tx['date'])); ?></p>
                            </div>
                            <div class="transaction-amount <?php echo $tx['type']; ?>">
                                <?php echo $tx['type'] === 'income' ? '+' : '-'; ?>₹<?php echo number_format($tx['amount'], 2); ?>
                            </div>
                            <form method="POST" onsubmit="return confirm('Delete this transaction?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $tx['id']; ?>">
                                <button type="submit" class="delete-btn" title="Delete transaction">🗑️</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- All Transactions Table -->
        <section class="all-transactions-section" id="all-transactions">
            <div class="section-header">
                <h2>📋 All Transactions</h2>
                <div class="header-actions">
                    <a href="?export=csv" class="btn btn-export">
                        📥 Export All to CSV
                    </a>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="transactions-table">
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
                                <td colspan="6" class="empty-cell">
                                    No transactions found. Add your first transaction above!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $tx): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($tx['date'])); ?></td>
                                    <td><?php echo htmlspecialchars($tx['description']); ?></td>
                                    <td><?php echo htmlspecialchars($tx['category']); ?></td>
                                    <td>
                                        <span class="type-badge <?php echo $tx['type']; ?>">
                                            <?php echo $tx['type'] === 'income' ? '💰' : '💸'; ?>
                                            <?php echo ucfirst($tx['type']); ?>
                                        </span>
                                    </td>
                                    <td class="amount-cell <?php echo $tx['type']; ?>">
                                        <?php echo $tx['type'] === 'income' ? '+' : '-'; ?>₹<?php echo number_format($tx['amount'], 2); ?>
                                    </td>
                                    <td>
                                        <form method="POST" onsubmit="return confirm('Delete this transaction?');" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $tx['id']; ?>">
                                            <button type="submit" class="delete-btn-small" title="Delete">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<script>
// Theme Toggle
function toggleTheme() {
    const html = document.documentElement;
    const currentTheme = html.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    html.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    
    document.getElementById('theme-icon').textContent = newTheme === 'dark' ? '🌙' : '☀️';
    
    // Update charts
    updateCharts();
}

// Load theme
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    document.getElementById('theme-icon').textContent = savedTheme === 'dark' ? '🌙' : '☀️';
});

// Chart colors based on theme
function getChartColors() {
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
        text: isDark ? '#f5f5f5' : '#1a1a1a',
        grid: isDark ? '#262626' : '#e5e5e5',
        income: '#10b981',
        expense: '#ef4444'
    };
}

// Category Chart
const categoryData = <?php echo json_encode($categoryData); ?>;
const categories = Object.keys(categoryData);
const amounts = Object.values(categoryData);

const colors = getChartColors();

const categoryChart = new Chart(document.getElementById('categoryChart'), {
    type: 'doughnut',
    data: {
        labels: categories,
        datasets: [{
            data: amounts,
            backgroundColor: [
                '#3b82f6', '#8b5cf6', '#ef4444', '#10b981', '#f59e0b', '#ec4899', '#14b8a6', '#f97316'
            ]
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: { 
                    color: colors.text,
                    padding: 15,
                    font: { size: 12 }
                }
            }
        }
    }
});

// Income vs Expense Chart
const incomeExpenseChart = new Chart(document.getElementById('incomeExpenseChart'), {
    type: 'bar',
    data: {
        labels: ['Income', 'Expense'],
        datasets: [{
            data: [<?php echo $totalIncome; ?>, <?php echo $totalExpense; ?>],
            backgroundColor: ['#10b981', '#ef4444'],
            borderRadius: 8
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { 
                    color: colors.text,
                    callback: function(value) {
                        return '₹' + value.toLocaleString();
                    }
                },
                grid: { color: colors.grid }
            },
            x: {
                ticks: { color: colors.text },
                grid: { display: false }
            }
        }
    }
});

function updateCharts() {
    const colors = getChartColors();
    
    categoryChart.options.plugins.legend.labels.color = colors.text;
    categoryChart.update();
    
    incomeExpenseChart.options.scales.y.ticks.color = colors.text;
    incomeExpenseChart.options.scales.y.grid.color = colors.grid;
    incomeExpenseChart.options.scales.x.ticks.color = colors.text;
    incomeExpenseChart.update();
}

// Smooth scroll
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function(e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({ behavior: 'smooth' });
        }
    });
});
</script>
</body>
</html>