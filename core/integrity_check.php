<?php

namespace Core;

class IntegrityCheck {

    public static function verify($file) {
        if (!file_exists($file)) {
            error_log("[SYSTEM INTEGRITY WARNING] File missing: " . $file);
            return;
        }

        // In a real scenario, you would compare against a known hash stored securely.
        // For this implementation, we log the current hash for traceability.
        $current = hash_file('sha256', $file);
        error_log("[SYSTEM INTEGRITY CHECK] " . basename($file) . ": " . $current);
    }

}
