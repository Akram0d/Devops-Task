<?php
require __DIR__ . '/db.php';

$hostname = gethostname();
$message  = getenv('APP_MESSAGE') ?: 'Hello from the default message!';

try {
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS visits (id INT PRIMARY KEY, total INT NOT NULL)');
    $pdo->exec('INSERT INTO visits (id, total) VALUES (1, 1)
                ON DUPLICATE KEY UPDATE total = total + 1');
    $total = $pdo->query('SELECT total FROM visits WHERE id = 1')->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    $total = 'unavailable';
}
?>
<!DOCTYPE html>
<html>
<head><title>Visit counter</title></head>
<body>
  <h1><?= htmlspecialchars($message) ?></h1>
  <p>Container hostname: <strong><?= htmlspecialchars($hostname) ?></strong></p>
  <p>Visits: <strong><?= htmlspecialchars((string)$total) ?></strong></p>
</body>
</html>
