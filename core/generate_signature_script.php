<?php
require_once __DIR__ . '/system_signature.php';
use Core\SystemSignature;

$signature = SystemSignature::generateIdentityFile();
echo "System Signature Generated: " . $signature . PHP_EOL;
echo "File created at: " . __DIR__ . '/system_identity.json' . PHP_EOL;
