<?php
require_once __DIR__ . '/../config/app.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
try {
    $start = microtime(true);
    $utcMs = null;
    $latency = null;
    $ch = curl_init('https://worldtimeapi.org/api/timezone/Etc/UTC');
    if ($ch) {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $latency = (int)round((microtime(true) - $start) * 1000);
        if ($body && $code >= 200 && $code < 300) {
            $data = json_decode($body, true);
            if (isset($data['unixtime'])) {
                $utcMs = (int)$data['unixtime'] * 1000;
            } elseif (isset($data['utc_datetime'])) {
                $utcMs = (int)strtotime($data['utc_datetime']) * 1000;
            }
        }
    }
    $estimate = null;
    if ($utcMs !== null && $latency !== null) {
        $estimate = $utcMs + (int)floor($latency / 2);
    }
    $serverNowMs = (int)round(microtime(true) * 1000);
    $serverTzOffsetMin = (int)date('Z') / 60;
    App::success([
        'server_now_ms' => $serverNowMs,
        'server_tz_offset_min' => $serverTzOffsetMin,
        'accurate_utc_ms' => $utcMs,
        'accurate_utc_ms_estimate' => $estimate,
        'latency_ms' => $latency
    ]);
} catch (Throwable $e) {
    App::success([
        'server_now_ms' => (int)round(microtime(true) * 1000),
        'server_tz_offset_min' => (int)date('Z') / 60,
        'accurate_utc_ms' => null,
        'accurate_utc_ms_estimate' => null,
        'latency_ms' => null
    ]);
}

