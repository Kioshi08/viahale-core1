<?php
// config.php

// Database connection details (assuming db_connect.php handles this, but good to have a central config)
// require_once __DIR__ . '/../includes/db_connect.php'; // This will remain in your entry points

// External service URLs
define('SOCKET_IO_URL', getenv('SOCKET_IO_URL') ?: 'http://localhost:3001');
define('NOMINATIM_EMAIL', getenv('NOMINATIM_EMAIL') ?: 'pyketyson42@gmail.com');

// UI Colors (can be moved to CSS variables directly, but here for PHP access)
define('V_PRIMARY', '#6532C9');
define('V_DARK', '#4311A5');
define('V_ACCENT', '#9A66FF');

// Other global configurations can go here
// define('DEFAULT_RATING', 5.0); // Example
// define('TRIP_EARNING_FIXED', 100); // Example
?>