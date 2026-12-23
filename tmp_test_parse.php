<?php
ob_start();
require __DIR__ . '/index.php';
ob_end_clean();
$rows = parseAssetImportFile(__DIR__ . '/EXCEL/ASSET INVENTORY.xlsx', 'xlsx');
echo 'rows=' . count($rows) . "\n";
print_r(array_slice($rows, 0, 3));
