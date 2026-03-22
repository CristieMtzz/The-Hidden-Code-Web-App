<?php

namespace Core;

class SystemSignature {
    public static function generate() {
        $developer = "Johan Castro";
        $project = "The Hidden Code Platform";
        $domain = "thehiddencode.com.mx";
        $year = "2026";

        $base = $developer . $project . $domain . $year;

        return hash('sha256', $base);
    }
}
