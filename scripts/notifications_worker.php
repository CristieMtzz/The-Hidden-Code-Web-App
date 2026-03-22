<?php
// Simple CLI worker to process queued notifications
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';

if (php_sapi_name() !== 'cli') {
    echo "This worker must be executed from CLI.\n";
    exit(1);
}

$limit = isset($argv[1]) ? (int)$argv[1] : 50;
$processed = Notification::processPending($limit);
echo "Processed $processed notifications.\n";

