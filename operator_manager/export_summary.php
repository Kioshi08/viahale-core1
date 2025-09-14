<?php
// export_summary.php — generate Operations Summary PDF (TCPDF)
// Place this file in operator_manager/ and ensure composer autoload is available at ../vendor/autoload.php

// Basic bootstrap & auth
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1'); // ensure operator manager has admin1 role

// Try to find composer autoload in likely locations
$autoloadPaths = [
    __DIR__ . '/../vendor/autoload.php',   // project root vendor (recommended)
    __DIR__ . '/vendor/autoload.php',      // vendor inside operator_manager (less likely)
];

$found = false;
foreach ($autoloadPaths as $p) {
    if (file_exists($p)) {
        require_once $p;
        $found = true;
        break;
    }
}

if (!$found) {
    // Helpful error when autoload not present
    http_response_code(500);
    echo "<h2>Missing Composer autoload</h2>";
    echo "<p>I couldn't find <code>vendor/autoload.php</code>. Run this in your project root:</p>";
    echo "<pre>composer require tecnickcom/tcpdf</pre>";
    echo "<p>Then retry. Looked for:</p><ul>";
    foreach ($autoloadPaths as $p) echo "<li>" . htmlspecialchars($p) . "</li>";
    echo "</ul>";
    exit;
}

// TCPDF is provided by the composed package; instantiate with fully-qualified name
// No "use TCPDF;" statement to avoid warnings (TCPDF lives in global namespace)
if (!class_exists('\TCPDF')) {
    http_response_code(500);
    echo "<h2>TCPDF class not found</h2><p>Make sure <code>tecnickcom/tcpdf</code> is installed via Composer.</p>";
    exit;
}

// helper: check table existence
function table_exists(PDO $pdo, $table) {
    try {
        $pdo->query("SELECT 1 FROM `" . str_replace('`','',$table) . "` LIMIT 1");
        return true;
    } catch (Exception $e) {
        return false;
    }
}

try {
    // ----- Gather data (defensive: check tables first) -----
    // Drivers (prefer driver_profiles, fallback to drivers)
    $drivers = [];
    if (table_exists($pdo, 'driver_profiles')) {
        $drivers = $pdo->query("
            SELECT
              dp.driver_id AS id,
              CONCAT(dp.first_name, ' ', dp.last_name) AS name,
              dp.contact_number AS phone,
              dp.email,
              dp.license_number,
              dp.license_expiry,
              dp.status,
              COALESCE(dp.rating, 0) AS rating,
              (SELECT COUNT(*) FROM trips t WHERE t.driver_id = dp.driver_id) AS trips
            FROM driver_profiles dp
            ORDER BY dp.driver_id ASC
            LIMIT 1000
        ")->fetchAll(PDO::FETCH_ASSOC);
    } elseif (table_exists($pdo, 'drivers')) {
        $drivers = $pdo->query("
            SELECT d.id, d.name, d.phone, NULL email, NULL license_number, NULL license_expiry, d.status, COALESCE(d.rating_average,0) AS rating,
                   (SELECT COUNT(*) FROM trips t WHERE t.driver_id = d.id) AS trips
            FROM drivers d
            ORDER BY d.id ASC
            LIMIT 1000
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Trips (recent)
    $trips = [];
    $tripStats = [];
    if (table_exists($pdo, 'trips')) {
        $trips = $pdo->query("
            SELECT t.id, t.trip_code, t.passenger_name, t.driver_id,
                   (SELECT name FROM drivers d WHERE d.id = t.driver_id LIMIT 1) AS driver_name,
                   t.status, t.scheduled_time AS date
            FROM trips t
            ORDER BY t.created_at DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC);

        $rows = $pdo->query("SELECT status, COUNT(*) cnt FROM trips GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
        $tripStats = [
            'completed' => isset($rows['completed']) ? (int)$rows['completed'] : 0,
            'ongoing'   => isset($rows['ongoing']) ? (int)$rows['ongoing'] : 0,
            'pending'   => isset($rows['pending']) ? (int)$rows['pending'] : 0,
            'cancelled' => isset($rows['cancelled']) ? (int)$rows['cancelled'] : 0,
            'total'     => array_sum(array_values($rows))
        ];
    }

    // Fleet
    $fleet = [];
    if (table_exists($pdo, 'vehicles')) {
        $fleet = $pdo->query("SELECT id, plate_no, model, status, COALESCE(mileage,0) AS mileage FROM vehicles ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Supplies (items table from storeroom)
    $supplies = [];
    if (table_exists($pdo, 'items')) {
        $supplies = $pdo->query("SELECT id, name, stock_quantity, unit, reorder_level FROM items ORDER BY name ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Approvals
    $approvals = [];
    if (table_exists($pdo, 'approvals')) {
        $approvals = $pdo->query("SELECT id, entity_type AS type, entity_id AS ref_id, amount, status, requested_by, requested_at FROM approvals ORDER BY requested_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Incidents
    $incidents = [];
    if (table_exists($pdo, 'driver_incidents')) {
        $incidents = $pdo->query("
            SELECT di.id, di.driver_id, COALESCE(d.name, CONCAT(dp.first_name,' ',dp.last_name)) AS driver_name,
                   di.incident_type, di.severity, di.status, di.reported_at
            FROM driver_incidents di
            LEFT JOIN drivers d ON d.id = di.driver_id
            LEFT JOIN driver_profiles dp ON dp.driver_id = di.driver_id
            ORDER BY di.reported_at DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // ----- Create PDF with TCPDF -----
    $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('ViaHale OPS');
    $pdf->SetAuthor($_SESSION['username'] ?? 'operator');
    $pdf->SetTitle('ViaHale Operations Summary');
    $pdf->SetMargins(10, 12, 10);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();

    // Basic styles
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 8, 'ViaHale — Operations Summary', 0, 1, 'C');
    $pdf->Ln(3);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'Generated: ' . date('Y-m-d H:i:s'), 0, 1, 'R');
    $pdf->Ln(4);

    // Section helper
    function write_table(\TCPDF $pdf, $title, $cols, $rows) {
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 6, $title, 0, 1);
        $pdf->SetFont('helvetica', '', 9);

        // build HTML table
        $html = '<table cellspacing="0" cellpadding="4" border="1">';
        $html .= '<tr style="background-color:#f0f0f0;font-weight:bold;">';
        foreach ($cols as $c) $html .= "<th>{$c}</th>";
        $html .= '</tr>';

        if (empty($rows)) {
            $html .= '<tr><td colspan="' . count($cols) . '">No data</td></tr>';
        } else {
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $cell) {
                    $cell = is_null($cell) ? '' : htmlspecialchars((string)$cell);
                    $html .= "<td>{$cell}</td>";
                }
                $html .= '</tr>';
            }
        }
        $html .= '</table>';
        $pdf->writeHTML($html, true, false, false, false, '');
        $pdf->Ln(4);
    }

    // Drivers
    $drvCols = ['ID','Name','Phone','Email','License','Expiry','Status','Rating','Trips'];
    $drvRows = array_map(function($d){
        return [
            $d['id'] ?? '',
            ($d['name'] ?? ''),
            ($d['phone'] ?? ''),
            ($d['email'] ?? ''),
            ($d['license_number'] ?? ''),
            ($d['license_expiry'] ?? ''),
            ($d['status'] ?? ''),
            ($d['rating'] ?? ''),
            ($d['trips'] ?? 0)
        ];
    }, $drivers);
    write_table($pdf, 'Driver Oversight', $drvCols, $drvRows);

    // Trips summary
    $tripCols = ['ID','Code','Passenger','Driver','Status','Date'];
    $tripRows = array_map(function($t){ return [
        $t['id'] ?? '', $t['trip_code'] ?? '', $t['passenger_name'] ?? '', $t['driver_name'] ?? $t['driver_id'] ?? '', $t['status'] ?? '', $t['date'] ?? ''
    ];}, $trips);
    write_table($pdf, 'Recent Trips', $tripCols, $tripRows);

    // Small stats line for trips
    if (!empty($tripStats)) {
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->Cell(0, 6, 'Trips totals — Completed: ' . ($tripStats['completed'] ?? 0) . '  |  Ongoing: ' . ($tripStats['ongoing'] ?? 0) . '  |  Cancelled: ' . ($tripStats['cancelled'] ?? 0), 0, 1);
        $pdf->Ln(2);
    }

    // Fleet
    $fleetCols = ['ID','Plate','Model','Status','Mileage'];
    $fleetRows = array_map(function($f){ return [$f['id'] ?? '', $f['plate_no'] ?? '', $f['model'] ?? '', $f['status'] ?? '', $f['mileage'] ?? '']; }, $fleet);
    write_table($pdf, 'Fleet Overview', $fleetCols, $fleetRows);

    // Supplies
    $supCols = ['ID','Name','Stock','Unit','Reorder Level'];
    $supRows = array_map(function($s){ return [$s['id'] ?? '', $s['name'] ?? '', $s['stock_quantity'] ?? '', $s['unit'] ?? '', $s['reorder_level'] ?? '']; }, $supplies);
    write_table($pdf, 'Supplies & Consumables', $supCols, $supRows);

    // Approvals
    $appCols = ['ID','Type','Reference ID','Amount','Status','Requested By','Requested At'];
    $appRows = array_map(function($a){ return [$a['id'] ?? '', $a['type'] ?? '', $a['ref_id'] ?? '', $a['amount'] ?? '', $a['status'] ?? '', $a['requested_by'] ?? '', $a['requested_at'] ?? '']; }, $approvals);
    write_table($pdf, 'Approvals (latest)', $appCols, $appRows);

    // Incidents
    $incCols = ['ID','Driver','Type','Severity','Status','Reported At'];
    $incRows = array_map(function($i){ return [$i['id'] ?? '', $i['driver_name'] ?? $i['driver_id'] ?? '', $i['incident_type'] ?? '', $i['severity'] ?? '', $i['status'] ?? '', $i['reported_at'] ?? '']; }, $incidents);
    write_table($pdf, 'Incidents (latest)', $incCols, $incRows);

    // Output PDF inline in browser
    $pdf->Output('viahale_ops_summary.pdf', 'I');

} catch (Exception $ex) {
    http_response_code(500);
    echo "<h2>Failed to generate summary</h2>";
    echo "<pre>" . htmlspecialchars($ex->getMessage()) . "</pre>";
    exit;
}
?>