<?php

namespace Core;

define("SYS_PART_A", "THC");
define("SYS_PART_B", "JC");
define("SYS_PART_C", "2026");
define("SYS_PART_D", "CORE");

class SystemParts {
    public static function reconstruct() {
        return SYS_PART_A . SYS_PART_B . SYS_PART_C . SYS_PART_D;
    }
}
