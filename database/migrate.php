<?php

/**
 * Minimal migration runner — no Composer/framework dependency.
 *
 * Usage (from the project root, on any server/host):
 *   php database/migrate.php
 *
 * Reads DB credentials the same way the app does (BASE_PATH/.env), runs every
 * .sql file in database/migrations/ that hasn't been applied yet (in filename
 * order), and records each one in a `migrations` table so re-running is safe.
 *
 * To move this project to a new host: copy the files, create a fresh database,
 * put its credentials in .env, then run this script once.
 */

define('BASE_PATH', __DIR__ . '/..');

function migrate_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($name !== '' && getenv($name) === false) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }
    }
}

migrate_load_env(BASE_PATH . '/.env');

$config = require BASE_PATH . '/config/database.php';

$dsn = sprintf(
    '%s:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $config['driver'] ?? 'mysql',
    $config['host'],
    $config['port'],
    $config['database']
);

try {
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to the database: {$e->getMessage()}\n");
    exit(1);
}

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(191) NOT NULL UNIQUE,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$applied = $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);

$dir = __DIR__ . '/migrations';
$files = glob($dir . '/*.sql');
sort($files);

$ran = 0;

foreach ($files as $file) {
    $name = basename($file);

    if (in_array($name, $applied, true)) {
        continue;
    }

    echo "Applying {$name} ... ";

    $sql = file_get_contents($file);

    try {
        $pdo->exec($sql);
        $pdo->prepare('INSERT INTO migrations (migration) VALUES (:name)')->execute(['name' => $name]);
        echo "OK\n";
        $ran++;
    } catch (PDOException $e) {
        echo "FAILED\n";
        fwrite(STDERR, "  {$e->getMessage()}\n");
        exit(1);
    }
}

echo $ran === 0 ? "Nothing to migrate — already up to date.\n" : "Done: {$ran} migration(s) applied.\n";
