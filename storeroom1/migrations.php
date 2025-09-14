<?php
// migrations.php
require_once __DIR__ . '/../includes/db_connect.php'; // This connects to $pdo

echo "Running database migrations...\n";

try {
    // Suppliers table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS suppliers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            contact_person VARCHAR(150) NULL,
            phone VARCHAR(50) NULL,
            email VARCHAR(150) NULL,
            address VARCHAR(255) NULL,
            category VARCHAR(80) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'suppliers' checked/created.\n";

    // Items (inventory) table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            description TEXT NULL,
            stock_quantity INT NOT NULL DEFAULT 0,
            reorder_level INT NOT NULL DEFAULT 5,
            unit VARCHAR(40) NULL,
            unit_cost DECIMAL(12,2) NULL,
            supplier_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP, -- Added ON UPDATE for automatic update
            INDEX (supplier_id),
            CONSTRAINT items_supplier_fk FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'items' checked/created.\n";

    // Supply requests table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS supply_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            item_id INT NOT NULL,
            requested_by VARCHAR(150) NULL,
            quantity INT NOT NULL,
            priority ENUM('high','medium','low') DEFAULT 'medium',
            status ENUM('pending','approved','issued','rejected') DEFAULT 'pending',
            trip_id INT NULL,
            vehicle_id INT NULL,
            note TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP, -- Added ON UPDATE for automatic update
            INDEX (item_id),
            INDEX (trip_id),
            CONSTRAINT sr_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
            -- CONSTRAINT sr_trip_fk FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL -- Requires 'trips' table
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'supply_requests' checked/created.\n";

    // Item usage log (history) table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS item_usage (
            id INT AUTO_INCREMENT PRIMARY KEY,
            item_id INT NOT NULL,
            quantity INT NOT NULL,
            used_for_trip INT NULL,
            used_by VARCHAR(150) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (item_id),
            CONSTRAINT usage_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'item_usage' checked/created.\n";

    // Trips table (assuming this exists or needs to be created for foreign keys to work)
    // If you have a separate 'trips' system, ensure this table exists there.
    // For this dashboard, we'll create a basic one if it doesn't exist.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS trips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            trip_code VARCHAR(100) NOT NULL UNIQUE,
            passenger_name VARCHAR(150) NULL,
            scheduled_time DATETIME NOT NULL,
            status ENUM('scheduled','ongoing','completed','cancelled') DEFAULT 'scheduled',
            priority TINYINT(1) DEFAULT 0, -- 0 for normal, 1 for high
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'trips' checked/created.\n";
    // Now add the foreign key to supply_requests
    try {
        $pdo->exec("ALTER TABLE supply_requests ADD CONSTRAINT sr_trip_fk FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL;");
        echo "Foreign key 'sr_trip_fk' added to 'supply_requests'.\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate foreign key constraint name') === false) {
            echo "Warning: Could not add sr_trip_fk to supply_requests (might already exist or error): " . $e->getMessage() . "\n";
        } else {
             echo "Foreign key 'sr_trip_fk' already exists.\n";
        }
    }


    echo "All migrations completed successfully!\n";

} catch (Exception $e) {
    echo "An error occurred during migration: " . $e->getMessage() . "\n";
    exit(1);
}
?>