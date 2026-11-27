<?php

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$connection = Illuminate\Support\Facades\DB::connection('radius');
$sql = file_get_contents(__DIR__ . '/radius_schema.sql');

if ($sql === false) {
    throw new RuntimeException('Unable to read radius_schema.sql');
}

$statements = explode(';', $sql);

foreach ($statements as $statement) {
    $statement = trim($statement);

    if ($statement !== '') {
        $connection->statement($statement);
    }
}

$tables = $connection->select(
    "SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY TABLE_NAME"
);

foreach ($tables as $table) {
    echo $table->TABLE_NAME, PHP_EOL;
}

echo 'TABLE_COUNT=', count($tables), PHP_EOL;