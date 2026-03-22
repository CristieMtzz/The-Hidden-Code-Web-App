<?php
// Since we don't have composer, we'll need to manually include the library or assume it's pre-loaded.
// For this environment, we will create a helper file that *would* load the autoloader if it existed,
// or fail gracefully with instructions.

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
} else {
    // Check if we have a manual download of Stripe SDK (init.php)
    if (file_exists(__DIR__ . '/../stripe-php/init.php')) {
        require_once __DIR__ . '/../stripe-php/init.php';
    } else {
        // Fallback for simulation mode if SDK is missing
        if (getenv('APP_ENV') === 'production') {
            die('Error: Stripe SDK not found. Please run "composer require stripe/stripe-php"');
        }
        
        // Mock class for simulation mode so code doesn't crash
        if (!class_exists('Stripe\Stripe')) {
            class StripeMock { 
                public static function setApiKey($k) {} 
            }
            class_alias('StripeMock', 'Stripe\Stripe');
        }
    }
}
