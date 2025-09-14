<?php
// This file contains utility functions and the auto-scheduler,
// designed to be included and called procedurally.

/**
 * Ensures necessary database columns and tables exist.
 * Designed to be non-destructive where possible (ADD COLUMN IF NOT EXISTS).
 *
 * @param PDO $pdo The PDO database connection object.
 */
function run_fleet_migrations(PDO $pdo): void {
    try {
        // maintenance_schedule.auto_generated
        $pdo->exec("ALTER TABLE maintenance_schedule ADD COLUMN IF NOT EXISTS auto_generated TINYINT(1) DEFAULT 0");

        // repair_logs enhancement columns
        $pdo->exec("ALTER TABLE repair_logs ADD COLUMN IF NOT EXISTS parts_used VARCHAR(255) NULL");
        $pdo->exec("ALTER TABLE repair_logs ADD COLUMN IF NOT EXISTS part_lifespan_months INT NULL");
        $pdo->exec("ALTER TABLE repair_logs ADD COLUMN IF NOT EXISTS next_replacement_date DATE NULL");

        // vehicles.mileage (optional, useful for mileage based scheduling later)
        $pdo->exec("ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS mileage INT DEFAULT 0");

        // Create fuel_logs table if missing
        $pdo->exec("
          CREATE TABLE IF NOT EXISTS fuel_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            driver_id INT NULL,
            liters DECIMAL(8,2) NOT NULL,
            cost DECIMAL(12,2) DEFAULT 0,
            odometer INT NULL,
            refuel_date DATE NOT NULL,
            created_by VARCHAR(100) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (vehicle_id),
            INDEX (refuel_date),
            CONSTRAINT fuel_logs_fk_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        
        // Create items table if missing (for storeroom integration)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                stock_quantity INT DEFAULT 0,
                unit VARCHAR(50) NULL,
                unit_cost DECIMAL(10,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Create supply_requests table if missing (for storeroom integration)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS supply_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_id INT NOT NULL,
                quantity INT NOT NULL,
                requested_by VARCHAR(100) NOT NULL,
                note TEXT NULL,
                vehicle_id INT NULL,
                status ENUM('pending', 'approved', 'rejected', 'fulfilled') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
                FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

    } catch (Exception $e) {
        // If migrations fail, log the error. UI will still work for reads/writes where possible.
        error_log("Fleet migrations failed: " . $e->getMessage());
    }
}

/**
 * Runs the time-based auto-scheduler for maintenance.
 *
 * @param PDO $pdo The PDO database connection object.
 * @param string $username The current logged-in username for auditing.
 */
function run_auto_scheduler(PDO $pdo, string $username): void {
    // Basic schedule plan: create 'Oil Change' & 'General Preventive Maintenance' every 6 months
    $plans = ['Oil Change' => 6, 'General Preventive Maintenance' => 6];
    $vehicles = $pdo->query("SELECT id FROM vehicles")->fetchAll(PDO::FETCH_ASSOC);
    $today = new DateTimeImmutable('today');

    $insertStmt = $pdo->prepare("
      INSERT INTO maintenance_schedule (vehicle_id, scheduled_date, type, notes, status, created_by, auto_generated)
      VALUES (:vid, :date, :type, :notes, 'scheduled', :by, 1)
    ");

    foreach ($vehicles as $v) {
        $vid = (int)$v['id'];
        foreach ($plans as $type => $months) {
            $st = $pdo->prepare("
              SELECT
                MAX(CASE WHEN status='done' THEN scheduled_date ELSE NULL END) AS last_done,
                MAX(scheduled_date) AS last_any
              FROM maintenance_schedule
              WHERE vehicle_id = :vid AND type = :type
            ");
            $st->execute(['vid'=>$vid,'type'=>$type]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if (!empty($row['last_done'])) $base = new DateTimeImmutable($row['last_done']);
            elseif (!empty($row['last_any'])) $base = new DateTimeImmutable($row['last_any']);
            else $base = $today;

            $nextDue = $base->modify("+{$months} months");
            // Only schedule if nextDue within next 14 days and not already scheduled
            if ($nextDue <= $today->modify('+14 days')) {
                $chk = $pdo->prepare("
                  SELECT COUNT(*) FROM maintenance_schedule
                  WHERE vehicle_id = :vid AND type = :type AND status = 'scheduled' AND scheduled_date >= :due
                ");
                $chk->execute(['vid'=>$vid,'type'=>$type,'due'=>$nextDue->format('Y-m-d')]);
                if ((int)$chk->fetchColumn() === 0) {
                    $insertStmt->execute([
                        'vid'=>$vid,'date'=>$nextDue->format('Y-m-d'),
                        'type'=>$type,'notes'=>"Auto-generated ({$months}m)", 'by'=>$username
                    ]);
                }
            }
        }
    }
}

/**
 * Outputs an array as a JSON response and terminates script execution.
 *
 * @param array $arr The data array to encode as JSON.
 */
function json_out(array $arr): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($arr);
    exit;
}
?>