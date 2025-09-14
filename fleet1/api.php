<?php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/fleet_functions.php'; // Include our procedural functions

require_role('fleetstaff', 'admin1'); // Only fleetstaff or admin1

// Run migrations and auto-scheduler before any API action if they haven't run for this request
// In a production environment, auto_scheduler should be run via cron job, not on every page load/API call.
// For this single-file module refactor, we keep it here for functionality.
run_fleet_migrations($pdo);
try {
    run_auto_scheduler($pdo, $username);
} catch (Exception $e) {
    error_log("Auto scheduler failed during API call: " . $e->getMessage());
}

$action = $_GET['action'] ?? null;
if (!$action) {
    json_out(['error' => 'No action specified.']);
}

try {
    switch ($action) {
        case 'overview':
            $veh = $pdo->query("
                SELECT
                  SUM(CASE WHEN status='available' THEN 1 ELSE 0 END) AS available,
                  SUM(CASE WHEN status='in_use' THEN 1 ELSE 0 END) AS in_use,
                  SUM(CASE WHEN status='maintenance' THEN 1 ELSE 0 END) AS maintenance,
                  COUNT(*) AS total
                FROM vehicles
            ")->fetch(PDO::FETCH_ASSOC);

            $nextMaint = $pdo->query("
                SELECT ms.id, v.plate_no, ms.type, ms.scheduled_date, ms.status, ms.auto_generated
                FROM maintenance_schedule ms
                JOIN vehicles v ON v.id = ms.vehicle_id
                WHERE ms.status='scheduled'
                ORDER BY ms.scheduled_date ASC
                LIMIT 10
            ")->fetchAll(PDO::FETCH_ASSOC);

            $cost = $pdo->query("
                SELECT DATE_FORMAT(log_date, '%Y-%m') AS ym, SUM(cost) AS total_cost
                FROM repair_logs
                WHERE log_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(log_date, '%Y-%m')
                ORDER BY ym ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            json_out(['vehicles'=>$veh, 'upcoming'=>$nextMaint, 'cost_trend'=>$cost]);
            break;

        case 'vehicles':
            $rows = $pdo->query("
              SELECT v.*,
                (SELECT COUNT(*) FROM maintenance_schedule ms WHERE ms.vehicle_id=v.id AND ms.status='scheduled') AS pending_maint
              FROM vehicles v
              ORDER BY v.status DESC, v.plate_no ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['vehicles'=>$rows]);
            break;

        case 'maintenance_list':
            $rows = $pdo->query("
              SELECT ms.*, v.plate_no
              FROM maintenance_schedule ms
              JOIN vehicles v ON v.id = ms.vehicle_id
              ORDER BY ms.scheduled_date DESC, ms.created_at DESC
              LIMIT 500
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['maintenance'=>$rows]);
            break;

        case 'maintenance_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');
            $b = json_decode(file_get_contents('php://input'), true) ?: [];
            $vehicle_id = (int)($b['vehicle_id'] ?? 0);
            $date = $b['scheduled_date'] ?? null;
            $type = trim($b['type'] ?? '');
            $notes = trim($b['notes'] ?? '');
            if (!$vehicle_id || !$date || !$type) throw new Exception('vehicle_id, scheduled_date, type required');

            $st = $pdo->prepare("
              INSERT INTO maintenance_schedule
                (vehicle_id, scheduled_date, type, notes, status, created_by, auto_generated)
              VALUES (:v,:d,:t,:n,'scheduled',:u,0)
            ");
            $st->execute(['v'=>$vehicle_id,'d'=>$date,'t'=>$type,'n'=>$notes,'u'=>$username]);
            json_out(['success'=>true]);
            break;

        case 'maintenance_update_status':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');
            $b = json_decode(file_get_contents('php://input'), true) ?: [];
            $id = (int)($b['id'] ?? 0);
            $status = $b['status'] ?? '';
            if (!$id || !in_array($status, ['scheduled','done','missed','cancelled'], true)) throw new Exception('id and valid status required');
            $pdo->prepare("UPDATE maintenance_schedule SET status=:s WHERE id=:id")->execute(['s'=>$status,'id'=>$id]);
            json_out(['success'=>true]);
            break;

        case 'repairs_list':
            $rows = $pdo->query("
              SELECT r.*, v.plate_no
              FROM repair_logs r
              JOIN vehicles v ON v.id = r.vehicle_id
              ORDER BY r.log_date DESC, r.created_at DESC
              LIMIT 500
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['repairs'=>$rows]);
            break;

        case 'repairs_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');
            $b = json_decode(file_get_contents('php://input'), true) ?: [];
            $vehicle_id = (int)($b['vehicle_id'] ?? 0);
            $log_date = $b['log_date'] ?? date('Y-m-d H:i:s');
            $description = trim($b['description'] ?? '');
            $cost = (float)($b['cost'] ?? 0);
            $performed_by = trim($b['performed_by'] ?? '');
            $parts_used = trim($b['parts_used'] ?? '');
            $lifespan = isset($b['part_lifespan_months']) ? (int)$b['part_lifespan_months'] : null;
            if (!$vehicle_id || !$description) throw new Exception('vehicle_id and description required');

            $nextRep = null;
            if ($lifespan && $lifespan > 0) {
                $nextRep = (new DateTime($log_date))->modify("+{$lifespan} months")->format('Y-m-d');
            }
            $st = $pdo->prepare("
              INSERT INTO repair_logs
                (vehicle_id, log_date, description, cost, performed_by, created_by, parts_used, part_lifespan_months, next_replacement_date)
              VALUES (:v,:dt,:desc,:cost,:perf,:by,:parts,:life,:nextd)
            ");
            $st->execute([
                'v'=>$vehicle_id,'dt'=>$log_date,'desc'=>$description,'cost'=>$cost,
                'perf'=>$performed_by,'by'=>$username,
                'parts'=>$parts_used?:null,'life'=>$lifespan?:null,'nextd'=>$nextRep
            ]);
            json_out(['success'=>true]);
            break;

        case 'fuel_list':
            $rows = $pdo->query("
              SELECT f.*, v.plate_no, d.name AS driver_name
              FROM fuel_logs f
              LEFT JOIN vehicles v ON v.id = f.vehicle_id
              LEFT JOIN drivers d ON d.id = f.driver_id
              ORDER BY f.refuel_date DESC, f.created_at DESC
              LIMIT 500
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['fuel'=>$rows]);
            break;

        case 'fuel_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');
            $b = json_decode(file_get_contents('php://input'), true) ?: [];
            $vehicle_id = (int)($b['vehicle_id'] ?? 0);
            $driver_id = isset($b['driver_id']) ? (int)$b['driver_id'] : null;
            $liters = (float)($b['liters'] ?? 0);
            $cost = (float)($b['cost'] ?? 0);
            $odometer = isset($b['odometer']) && $b['odometer'] !== '' ? (int)$b['odometer'] : null;
            $refuel_date = $b['refuel_date'] ?? date('Y-m-d');
            if (!$vehicle_id || $liters <= 0) throw new Exception('vehicle_id and positive liters required');

            $pdo->beginTransaction();
            $pdo->prepare("
              INSERT INTO fuel_logs (vehicle_id, driver_id, liters, cost, odometer, refuel_date, created_by)
              VALUES (:vid,:did,:lit,:cost,:odo,:date,:by)
            ")->execute([
              'vid'=>$vehicle_id,'did'=>$driver_id,'lit'=>$liters,'cost'=>$cost,
              'odo'=>$odometer,'date'=>$refuel_date,'by'=>$username
            ]);
            if ($odometer !== null) {
                $pdo->prepare("UPDATE vehicles SET mileage = GREATEST(mileage, :odo) WHERE id = :vid")
                    ->execute(['odo'=>$odometer,'vid'=>$vehicle_id]);
            }
            $pdo->commit();
            json_out(['success'=>true]);
            break;

        case 'fuel_efficiency':
            $logs = $pdo->query("SELECT id, vehicle_id, liters, odometer, refuel_date FROM fuel_logs ORDER BY vehicle_id, COALESCE(odometer, refuel_date), refuel_date")->fetchAll(PDO::FETCH_ASSOC);

            $byVeh = [];
            foreach ($logs as $l) {
                $vid = $l['vehicle_id'];
                if (!isset($byVeh[$vid])) $byVeh[$vid] = [];
                $byVeh[$vid][] = $l;
            }

            $results = [];
            foreach ($byVeh as $vid => $list) {
                usort($list, function($a,$b){
                    if ($a['odometer'] !== null && $b['odometer'] !== null) return $a['odometer'] <=> $b['odometer'];
                    return strtotime($a['refuel_date']) <=> strtotime($b['refuel_date']);
                });
                $segments = [];
                for ($i=1;$i<count($list);$i++) {
                    $prev = $list[$i-1];
                    $cur = $list[$i];
                    if ($prev['odometer'] !== null && $cur['odometer'] !== null && $cur['odometer'] > $prev['odometer'] && $cur['liters'] > 0) {
                        $km = $cur['odometer'] - $prev['odometer'];
                        $ltrs = (float)$cur['liters'];
                        $kmpl = $km / $ltrs;
                        $segments[] = ['km'=>$km,'liters'=>$ltrs,'kmpl'=>$kmpl,'from_id'=>$prev['id'],'to_id'=>$cur['id']];
                    }
                }
                $avg = null; $latest = null;
                if (count($segments)>0) {
                    $sum = 0; foreach($segments as $s) $sum += $s['kmpl'];
                    $avg = $sum / count($segments);
                    $latest = end($segments)['kmpl'];
                }
                $results[] = ['vehicle_id'=>$vid,'avg_kmpl'=>$avg===null?null:round($avg,2),'latest_kmpl'=>$latest===null?null:round($latest,2),'segments'=>$segments];
            }

            foreach ($results as &$r) {
                $row = $pdo->prepare("SELECT plate_no FROM vehicles WHERE id=:id LIMIT 1");
                $row->execute(['id'=>$r['vehicle_id']]);
                $r['plate_no'] = $row->fetchColumn();
            }

            json_out(['eff'=>$results]);
            break;

        case 'analytics':
            $cost = $pdo->query("
              SELECT v.plate_no,
                     DATE_FORMAT(r.log_date, '%Y-%m') AS ym,
                     SUM(r.cost) AS total_cost
              FROM repair_logs r
              JOIN vehicles v ON v.id = r.vehicle_id
              WHERE r.log_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
              GROUP BY v.plate_no, DATE_FORMAT(r.log_date, '%Y-%m')
              ORDER BY v.plate_no, ym
            ")->fetchAll(PDO::FETCH_ASSOC);

            $repl = $pdo->query("
              SELECT v.plate_no, r.parts_used, r.log_date, r.part_lifespan_months, r.next_replacement_date
              FROM repair_logs r
              JOIN vehicles v ON v.id = r.vehicle_id
              WHERE r.parts_used IS NOT NULL OR r.next_replacement_date IS NOT NULL
              ORDER BY r.next_replacement_date ASC, r.log_date DESC
            ")->fetchAll(PDO::FETCH_ASSOC);

            json_out(['cost'=>$cost,'replacements'=>$repl]);
            break;

        case 'supplies_list':
            $rows = $pdo->query("SELECT id AS item_id, name AS item_name, stock_quantity AS stock, unit, unit_cost FROM items ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['supplies'=>$rows]);
            break;

        case 'request_supply':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');
            $b = json_decode(file_get_contents('php://input'), true) ?: [];
            $item_id = (int)($b['item_id'] ?? 0);
            $quantity = (int)($b['quantity'] ?? 0);
            $notes = trim($b['notes'] ?? '');
            $vehicle_id = (int)($b['vehicle_id'] ?? 0);
            if (!$item_id || $quantity <= 0) throw new Exception('item_id and positive quantity required');
            
            $st = $pdo->prepare("INSERT INTO supply_requests (item_id, quantity, requested_by, note, vehicle_id, status) VALUES (:iid,:qty,:by,:note,:vid,'pending')");
            $st->execute(['iid'=>$item_id,'qty'=>$quantity,'by'=>$username,'note'=>$notes,'vid'=>$vehicle_id]);
            json_out(['success'=>true]);
            break;

        case 'maintenance_alerts':
            $alerts = $pdo->query("
                SELECT ms.*, v.plate_no
                FROM maintenance_schedule ms
                JOIN vehicles v ON v.id = ms.vehicle_id
                WHERE ms.status='scheduled' AND ms.scheduled_date <= CURDATE() + INTERVAL 14 DAY
                ORDER BY ms.scheduled_date ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['alerts'=>$alerts]);
            break;

        case 'drivers_min': // Minimal drivers endpoint for selects
            $rows = $pdo->query("SELECT id, name FROM drivers ORDER BY name ASC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['drivers'=>$rows]);
            break;

        default:
            json_out(['error' => 'Unknown action: ' . htmlspecialchars($action)]);
            break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_out(['error' => $e->getMessage()]);
}
?>