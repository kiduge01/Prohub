<?php

declare(strict_types=1);

// Brings the database up to date: php bin/migrate.php

require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Core\Db;

Db::pdo()->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL)');
$done = array_column(Db::all('SELECT name FROM migrations'), 'name');

foreach (glob(ROOT . '/database/migrations/*.sql') as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) {
        continue;
    }
    $sql = preg_replace('/^--.*$/m', '', file_get_contents($file));
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') {
            Db::pdo()->exec($statement);
        }
    }
    Db::insert('migrations', ['name' => $name, 'applied_at' => utc_now()]);
    echo "Applied $name\n";
}
echo "Database is up to date.\n";
