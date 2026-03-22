<?php

namespace Core;

class ServerFingerprint {

    public static function generate() {

        $data = 
        php_uname() . 
        ($_SERVER['SERVER_NAME'] ?? 'unknown_host') . 
        ($_SERVER['SERVER_ADDR'] ?? 'unknown_ip') . 
        ($_SERVER['DOCUMENT_ROOT'] ?? 'unknown_root');

        return hash('sha256', $data);

    }

}
