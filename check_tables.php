<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$name = '2026_05_30_202620_create_permission_tables';
$exists = DB::table('migrations')->where('migration', $name)->exists();
if ($exists) {
    echo "already recorded\n";
} else {
    $batch = (int) DB::table('migrations')->max('batch');
    DB::table('migrations')->insert(['migration' => $name, 'batch' => $batch ?: 1]);
    echo "recorded $name in batch " . ($batch ?: 1) . "\n";
}
