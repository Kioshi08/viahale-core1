<?php
// api.php - Backend for dispatcher dashboard AJAX requests

require_once __DIR__ . '/../includes/db_connect.php'; // Your existing DB connection
require_once __DIR__ . '/../includes/auth.php';     // Your existing authentication
require_once __DIR__ . '/configs.php';              // New config file
require_once __DIR__ . '/utils.php';               // New utility functions

require_role('dispatcher'); // Only dispatcher or admin

header('Content-Type: application/json; charset=utf-8');

// Ensure DB structure on every request (can be optimized for production)
ensure_db_structure($pdo);

$action = $_GET['action'] ?? null;
if (!$action) {
    echo json_encode(['error' => 'No action specified']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];

switch ($action) {
    case 'getDrivers':
        // Include shift_end_time for shift alerts in the main list
        $stmt = $pdo->query("SELECT id,name,phone,status,current_location_lat,current_location_lng,shift_end_time,rating_average FROM drivers");
        $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($drivers as &$d) {
            $d['current_location_lat'] = $d['current_location_lat'] !== null ? (float)$d['current_location_lat'] : null;
            $d['current_location_lng'] = $d['current_location_lng'] !== null ? (float)$d['current_location_lng'] : null;
            $d['rating_average'] = $d['rating_average'] !== null ? (float)$d['rating_average'] : 5.0; // Default rating
        }
        echo json_encode(['drivers' => $drivers]);
        break;

    case 'getTrips':
        // Include new tracking columns
        $stmt = $pdo->query("SELECT t.*, d.name AS driver_name, d.phone AS driver_phone
                             FROM trips t
                             LEFT JOIN drivers d ON d.id = t.driver_id
                             ORDER BY t.priority DESC, t.created_at ASC");
        $trips = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // Ensure numeric types for new columns
        foreach ($trips as &$t) {
            $t['current_trip_progress_percent'] = $t['current_trip_progress_percent'] !== null ? (float)$t['current_trip_progress_percent'] : 0.00;
            $t['eta_to_destination_minutes'] = $t['eta_to_destination_minutes'] !== null ? (int)$t['eta_to_destination_minutes'] : null;
            $t['pickup_lat'] = $t['pickup_lat'] !== null ? (float)$t['pickup_lat'] : null;
            $t['pickup_lng'] = $t['pickup_lng'] !== null ? (float)$t['pickup_lng'] : null;
            $t['dropoff_lat'] = $t['dropoff_lat'] !== null ? (float)$t['dropoff_lat'] : null;
            $t['dropoff_lng'] = $t['dropoff_lng'] !== null ? (float)$t['dropoff_lng'] : null;
        }
        echo json_encode(['trips' => $trips]);
        break;

    case 'createTrip':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $passenger = trim($input['passenger_name'] ?? 'Passenger');
        $customer_contact = trim($input['customer_contact'] ?? '');
        $origin = trim($input['origin'] ?? '');
        $destination = trim($input['destination'] ?? '');
        $priority = (int)($input['priority'] ?? 0);
        if (!$origin || !$destination) { echo json_encode(['error' => 'Origin and destination required']); break; }

        $geoO = geocode_address($origin, NOMINATIM_EMAIL);
        usleep(200000); // Respect Nominatim usage policy
        $geoD = geocode_address($destination, NOMINATIM_EMAIL);

        $trip_code = 'TRP' . strtoupper(substr(md5(uniqid('', true)), 0, 12));
        try {
            // Include new columns with default values
            $sql = "INSERT INTO trips (trip_code, passenger_name, customer_contact, origin, destination, scheduled_time, priority, status, created_at, pickup_lat, pickup_lng, dropoff_lat, dropoff_lng, current_trip_progress_percent, eta_to_destination_minutes)
                    VALUES (:tc,:pn,:cc,:o,:d, NOW(), :p, 'pending', NOW(), :plat, :plng, :dlat, :dlng, 0.00, NULL)";
            $st = $pdo->prepare($sql);
            $st->execute([
                'tc' => $trip_code, 'pn' => $passenger, 'cc' => $customer_contact, 'o' => $origin, 'd' => $destination, 'p' => $priority,
                'plat' => $geoO['lat'] ?? null, 'plng' => $geoO['lng'] ?? null, 'dlat' => $geoD['lat'] ?? null, 'dlng' => $geoD['lng'] ?? null
            ]);
            $trip_id = $pdo->lastInsertId();
        } catch (Exception $e) {
            // Fallback for cases where geo data might cause issues or not be fully set up
            error_log("Error creating trip with geo data: " . $e->getMessage());
            // Fallback: Also include new columns
            $st = $pdo->prepare("INSERT INTO trips (trip_code, passenger_name, customer_contact, origin, destination, scheduled_time, priority, status, created_at, current_trip_progress_percent, eta_to_destination_minutes) VALUES (:tc,:pn,:cc,:o,:d, NOW(), :p, 'pending', NOW(), 0.00, NULL)");
            $st->execute(['tc' => $trip_code, 'pn' => $passenger, 'cc' => $customer_contact, 'o' => $origin, 'd' => $destination, 'p' => $priority]);
            $trip_id = $pdo->lastInsertId();
        }

        notify_socket('trips', SOCKET_IO_URL);
        echo json_encode(['success' => true, 'trip_code' => $trip_code, 'trip_id' => $trip_id, 'pickup' => $geoO, 'dropoff' => $geoD]);
        break;

    case 'suggestDriver':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $plat = (float)($input['pickup_lat'] ?? 0);
        $plng = (float)($input['pickup_lng'] ?? 0);
        if (!$plat || !$plng) { echo json_encode(['error' => 'Pickup lat/lng required']); break; }

        $stmt = $pdo->prepare("SELECT * FROM drivers WHERE status='available'");
        $stmt->execute();
        $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $cands = [];
        foreach ($drivers as $d) {
            if ($d['current_location_lat'] === null || $d['current_location_lng'] === null) continue;
            $dist = haversine($plat, $plng, (float)$d['current_location_lat'], (float)$d['current_location_lng']);
            $est_min = ($dist / 40) * 60; // Assuming avg speed 40 km/h
            $shift_ok = true;
            if (!empty($d['shift_end_time'])) {
                // Check if shift ends within 30 minutes + estimated time to pickup
                $shift_ts = strtotime(date('Y-m-d') . ' ' . $d['shift_end_time']);
                if ($shift_ts <= time() + (($est_min + 30) * 60)) $shift_ok = false; // Adjusted check for buffer
            }
            $rating = (float)($d['rating_average'] ?? 5.0);
            $score = ($dist * 0.6) - ($rating * 0.4); // Prioritize closer, then higher rating
            $cands[] = [
                'driver' => ['id' => (int)$d['id'], 'name' => $d['name'], 'phone' => $d['phone'], 'status' => $d['status'], 'rating_average' => $rating],
                'distance_km' => round($dist, 3),
                'est_min' => max(1, round($est_min)),
                'shift_ok' => $shift_ok,
                'score' => $score
            ];
        }
        usort($cands, fn($a, $b) => $a['score'] <=> $b['score']); // Sort by score
        echo json_encode(['candidates' => $cands]);
        break;

    case 'assignDriver':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $trip_id = (int)($input['trip_id'] ?? 0);
        $driver_id = (int)($input['driver_id'] ?? 0);
        if (!$trip_id || !$driver_id) { echo json_encode(['error' => 'Trip ID & Driver ID required']); break; }

        // Driver validation
        $st = $pdo->prepare("SELECT id,status,shift_end_time FROM drivers WHERE id=:id LIMIT 1");
        $st->execute(['id' => $driver_id]);
        $driver = $st->fetch(PDO::FETCH_ASSOC);
        if (!$driver) { echo json_encode(['error' => 'Driver not found']); break; }
        if ($driver['status'] !== 'available') { echo json_encode(['error' => 'Driver not available']); break; }

        // Conflict check: active trip
        $chk = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE driver_id=:d AND status='ongoing'");
        $chk->execute(['d' => $driver_id]);
        if ($chk->fetchColumn() > 0) { echo json_encode(['error' => 'Driver already has an ongoing trip']); break; }

        // Fetch trip to detect reassign
        $tq = $pdo->prepare("SELECT id, driver_id, status FROM trips WHERE id=:t LIMIT 1");
        $tq->execute(['t' => $trip_id]);
        $trip = $tq->fetch(PDO::FETCH_ASSOC);
        if (!$trip) { echo json_encode(['error' => 'Trip not found']); break; }

        $warning = null;
        if (!empty($driver['shift_end_time'])) {
            $shift_ts = strtotime(date('Y-m-d') . ' ' . $driver['shift_end_time']);
            if ($shift_ts <= time() + (30 * 60)) $warning = "Driver's shift ends within ~30 minutes.";
        }

        try {
            $pdo->beginTransaction();

            // If trip already had a driver, release them and log as 'reassigned'
            if (!empty($trip['driver_id']) && (int)$trip['driver_id'] !== $driver_id) {
                $prev = (int)$trip['driver_id'];
                $pdo->prepare("UPDATE drivers SET status='available' WHERE id=:id")->execute(['id' => $prev]);
                $pdo->prepare("INSERT INTO trip_assignments (trip_id, driver_id, status) VALUES (:t,:d,'reassigned')")
                    ->execute(['t' => $trip_id, 'd' => $prev]);
            }

            // Assign new driver and reset tracking data for the new trip
            $pdo->prepare("UPDATE trips SET driver_id = :d, status = 'ongoing', current_trip_progress_percent = 0.00, eta_to_destination_minutes = NULL WHERE id = :t")
                ->execute(['d' => $driver_id, 't' => $trip_id]);
            $pdo->prepare("UPDATE drivers SET status = 'on_trip' WHERE id = :d")
                ->execute(['d' => $driver_id]);

            // Log assignment
            $pdo->prepare("INSERT INTO trip_assignments (trip_id, driver_id, status) VALUES (:t,:d,'assigned')")
                ->execute(['t' => $trip_id, 'd' => $driver_id]);

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
            break;
        }

        notify_socket('trips', SOCKET_IO_URL);
        notify_socket('drivers', SOCKET_IO_URL);
        echo json_encode(['success' => true, 'warning' => $warning]);
        break;

    case 'updateDriverLocation': // For mobile simulation, might move to driver-facing API
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $driver_id = (int)($input['driver_id'] ?? 0);
        $lat = $input['lat'] ?? null;
        $lng = $input['lng'] ?? null;
        // New: progress and ETA simulation for the driver's *current ongoing trip*
        $progress = $input['progress'] ?? null; // e.g., 0.00 to 100.00
        $eta = $input['eta'] ?? null; // e.g., minutes

        if (!$driver_id || $lat === null || $lng === null) { echo json_encode(['error' => 'Driver ID, lat, lng required']); break; }

        try {
            $pdo->beginTransaction();

            $u = $pdo->prepare("UPDATE drivers SET current_location_lat = :lat, current_location_lng = :lng WHERE id = :id");
            $u->execute(['lat' => $lat, 'lng' => $lng, 'id' => $driver_id]);

            // If progress/ETA provided, update the current ongoing trip for this driver
            if ($progress !== null || $eta !== null) {
                $trip_update_sql = "UPDATE trips SET";
                $trip_update_params = [];
                if ($progress !== null) {
                    $trip_update_sql .= " current_trip_progress_percent = :progress,";
                    $trip_update_params['progress'] = max(0.00, min(100.00, (float)$progress)); // Clamp between 0 and 100
                }
                if ($eta !== null) {
                    $trip_update_sql .= " eta_to_destination_minutes = :eta,";
                    $trip_update_params['eta'] = max(0, (int)$eta); // Ensure non-negative
                }
                $trip_update_sql = rtrim($trip_update_sql, ','); // Remove trailing comma
                $trip_update_sql .= " WHERE driver_id = :driver_id AND status = 'ongoing'";
                $trip_update_params['driver_id'] = $driver_id;

                if (!empty($trip_update_params)) { // Only execute if there are parameters to update
                    $tu = $pdo->prepare($trip_update_sql);
                    $tu->execute($trip_update_params);
                }
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error updating driver location/trip progress: " . $e->getMessage());
            echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
            break;
        }


        notify_socket('drivers', SOCKET_IO_URL);
        notify_socket('trips', SOCKET_IO_URL); // Also notify trips for progress updates
        echo json_encode(['success' => true]);
        break;

    case 'setDriverStatus':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $driver_id = (int)($input['driver_id'] ?? 0);
        $status = $input['status'] ?? '';
        if (!$driver_id || !in_array($status, ['available', 'offline', 'on_trip'], true)) {
            echo json_encode(['error' => 'Driver ID and valid status required']);
            break;
        }
        $u = $pdo->prepare("UPDATE drivers SET status = :status WHERE id = :id");
        $u->execute(['status' => $status, 'id' => $driver_id]);
        notify_socket('drivers', SOCKET_IO_URL);
        echo json_encode(['success' => true]);
        break;

    case 'updateTripStatus':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $trip_id = (int)($input['trip_id'] ?? 0);
        $new_status = $input['status'] ?? '';
        if (!$trip_id || !in_array($new_status, ['completed', 'cancelled', 'pending', 'ongoing'], true)) {
            echo json_encode(['error' => 'Trip ID and valid status required']);
            break;
        }

        $st = $pdo->prepare("SELECT id, driver_id, status FROM trips WHERE id=:t LIMIT 1");
        $st->execute(['t' => $trip_id]);
        $trip = $st->fetch(PDO::FETCH_ASSOC);
        if (!$trip) { echo json_encode(['error' => 'Trip not found']); break; }

        try {
            $pdo->beginTransaction();

            // When trip is completed or cancelled, reset its tracking data
            $update_trip_sql = "UPDATE trips SET status=:s";
            $update_trip_params = ['s' => $new_status, 't' => $trip_id];
            if (in_array($new_status, ['completed', 'cancelled'], true)) {
                $update_trip_sql .= ", current_trip_progress_percent = 0.00, eta_to_destination_minutes = NULL";
            }
            $update_trip_sql .= " WHERE id=:t";
            $pdo->prepare($update_trip_sql)->execute($update_trip_params);


            if (in_array($new_status, ['completed', 'cancelled'], true) && !empty($trip['driver_id'])) {
                $pdo->prepare("UPDATE drivers SET status='available' WHERE id=:d")->execute(['d' => $trip['driver_id']]);
                if ($new_status === 'cancelled') {
                    $pdo->prepare("INSERT INTO trip_assignments (trip_id, driver_id, status) VALUES (:t,:d,'cancelled')")
                        ->execute(['t' => $trip_id, 'd' => $trip['driver_id']]);
                }
                if ($new_status === 'completed') {
                    $pdo->prepare("UPDATE drivers SET wallet = wallet + 100, earnings = earnings + 100 WHERE id=:d")->execute(['d' => $trip['driver_id']]);
                }
            }

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
            break;
        }

        if ($new_status === 'completed') sendTripSummaryToDIS($trip_id, $pdo);

        notify_socket('trips', SOCKET_IO_URL);
        notify_socket('drivers', SOCKET_IO_URL);
        echo json_encode(['success' => true]);
        break;

    case 'sendSMS':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['error' => 'Invalid method']); break; }
        $to = trim($input['to'] ?? '');
        $trip_id = isset($input['trip_id']) ? (int)$input['trip_id'] : 0;
        $message = $input['message'] ?? '';
        if (!$to && $trip_id) {
            $q = $pdo->prepare("SELECT customer_contact FROM trips WHERE id=:t");
            $q->execute(['t' => $trip_id]);
            $to = (string)$q->fetchColumn();
        }
        if (!$to) { echo json_encode(['error' => 'No phone provided']); break; }
        echo json_encode(['success' => true, 'note' => 'SMS endpoint is stubbed. Integrate Twilio to send real SMS.', 'to' => $to, 'message' => $message]);
        break;

    default:
        echo json_encode(['error' => 'Unknown action']);
        break;
}
exit;
?>