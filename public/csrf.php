<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
json(['ok'=>true,'token'=>csrf_token()]);
