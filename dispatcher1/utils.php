<?php
// utils.php

// Database connection assumed to be available via $pdo from db_connect.php
// Ensure this file is included AFTER db_connect.php where needed.

/**
 * Notifies the Socket.IO server of a data update.
 * @param string $type The type of update (e.g., 'trips', 'drivers').
 * @param string $socketUrl The URL of the Socket.IO server.
 */
function notify_socket($type, $socketUrl) {
    $url = rtrim($socketUrl, '/') . '/update?type=' . urlencode($type);
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 0.5]]);
    @file_get_contents($url, false, $ctx); // Use @ to suppress connection errors
}

/**
 * Calculates the distance between two points on Earth using the Haversine formula.
 * @param float $lat1 Latitude of point 1.
 * @param float $lon1 Longitude of point 1.
 * @param float $lat2 Latitude of point 2.
 * @param float $lon2 Longitude of point 2.
 * @return float Distance in kilometers.
 */
function haversine($lat1, $lon1, $lat2, $lon2) {
    $R = 6371; // Earth's radius in kilometers
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/**
 * Geocodes an address using Nominatim.
 * @param string $address The address to geocode.
 * @param string $email The email for Nominatim's User-Agent policy.
 * @return array|null An array with 'lat', 'lng', 'display_name' or null on failure.
 */
function geocode_address($address, $email) {
    if (!$address) return null;
    $q = http_build_query(['q' => $address, 'format' => 'json', 'limit' => 1, 'addressdetails' => 1, 'email' => $email]);
    $url = "https://nominatim.openstreetmap.org/search?{$q}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'ViaHale-Dispatcher/1.0', CURLOPT_TIMEOUT => 6]);
    $out = curl_exec($ch);
    if ($out === false) return null;
    $arr = json_decode($out, true);
    if (!$arr || !isset($arr[0])) return null;
    return ['lat' => (float)$arr[0]['lat'], 'lng' => (float)$arr[0]['lon'], 'display_name' => $arr[0]['display_name'] ?? ''];
}

/**
 * Sends a trip summary to the DIS (stub implementation).
 * @param int $trip_id The ID of the trip to summarize.
 * @param PDO $pdo The PDO database connection object.
 * @return bool True on success, false on failure.
 */
function sendTripSummaryToDIS($trip_id, PDO $pdo) {
    $st = $pdo->prepare("SELECT t.*, d.name AS driver_name FROM trips t LEFT JOIN drivers d ON d.id = t.driver_id WHERE t.id=:id");
    $st->execute(['id' => $trip_id]);
    $trip = $st->fetch(PDO::FETCH_ASSOC);
    if (!$trip) return false;
    // Stub: Replace with actual DIS API call
    file_put_contents(__DIR__ . '/dis_trip_log.txt', json_encode($trip) . "\n", FILE_APPEND);
    return true;
}

/**
 * Ensures required database columns and tables exist.
 * This should ideally run as a migration script, but for a single-file app, this is a safety measure.
 * @param PDO $pdo The PDO database connection object.
 */
function ensure_db_structure(PDO $pdo) {
    try { $pdo->exec("ALTER TABLE trips ADD COLUMN customer_contact VARCHAR(50) NULL AFTER passenger_name"); } catch(Exception $e) {}
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS trip_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            trip_id INT NOT NULL,
            driver_id INT NOT NULL,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status ENUM('assigned','reassigned','cancelled') DEFAULT 'assigned',
            FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
            FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch(Exception $e) {}
    try { $pdo->exec("CREATE INDEX idx_drivers_status ON drivers(status)"); } catch(Exception $e) {}
    try { $pdo->exec("CREATE INDEX idx_driver_location ON drivers(current_location_lat, current_location_lng)"); } catch(Exception $e) {}
}
?>