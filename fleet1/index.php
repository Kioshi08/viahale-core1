<?php
/*******************************************************
 * fleet/index.php
 * Fleet Maintenance Staff — Main UI Module
 * - Renders the HTML structure and loads frontend assets.
 * - Injects dynamic PHP values like branding colors and username.
 *******************************************************/
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/configs.php'; // For V_PRIMARY, V_DARK, V_ACCENT
require_once __DIR__ . '/fleet_functions.php'; // Include our procedural functions

require_role('fleetstaff', 'admin1'); // Only fleetstaff or admin1

// Run migrations and auto-scheduler on page load
// In a production environment, auto_scheduler should be run via cron job, not on every page load.
// For this single-file module refactor, we keep it here for functionality.
run_fleet_migrations($pdo);
try {
    run_auto_scheduler($pdo, $username);
} catch (Exception $e) {
    error_log("Auto scheduler failed on page load: " . $e->getMessage());
}

// These will be injected into the CSS via style attribute or passed to JS if needed
$V_PRIMARY = V_PRIMARY;
$V_DARK = V_DARK;
$V_ACCENT = V_ACCENT;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ViaHale — Fleet Maintenance</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
<!-- Link to external CSS file -->
<link rel="stylesheet" href="fleet.css">
<!-- Inject dynamic CSS variables -->
<style>
:root{
  --main-primary: <?php echo $V_PRIMARY;?>;
  --main-dark: <?php echo $V_DARK;?>;
  --main-accent: <?php echo $V_ACCENT;?>;
}
</style>
</head>
<body>
<div class="topbar">
  <div style="display:flex;align-items:center;gap:12px">
    <img src="../logo.png" alt="logo" style="height:36px">
    <div>
      <div class="brand"><h1>ViaHale Fleet — Maintenance</h1></div>
      <div class="small">Signed in as <strong><?php echo htmlspecialchars($username); ?></strong></div>
    </div>
  </div>
  <div style="display:flex;gap:10px;align-items:center">
    <button class="btn" onclick="refreshAll()">Refresh</button>
    <a class="vih-logout-btn" href="/core1/logout.php" onclick="return confirm('Are you sure you want to log out?')">Logout</a>
  </div>
</div>

<div class="container">
  <!-- Overview -->
  <section class="card span-12">
    <h2>Overview</h2>
    <div id="overviewBoxes" style="display:flex;gap:12px;margin-top:10px"></div>
  </section>

  <!-- Vehicles -->
  <section class="card span-6">
    <h2>Vehicles</h2>
    <div class="scroll">
      <table class="table" id="vehTable">
        <thead><tr><th>Plate</th><th>Model</th><th>Status</th><th>Year</th><th class="right">Pending</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </section>

  <!-- Maintenance -->
  <section class="card span-6">
    <h2>Maintenance Schedule</h2>
    <div style="margin-top:8px" class="grid-row">
      <select id="msVehicle" class="input"></select>
      <input type="date" id="msDate" class="input">
    </div>
    <div style="margin-top:8px" class="grid-row">
      <input type="text" id="msType" class="input" placeholder="Type (Oil Change)">
    </div>
    <div style="margin-top:8px">
      <textarea id="msNotes" rows="2" class="input" placeholder="Notes (optional)"></textarea>
    </div>
    <div style="margin-top:8px">
      <button class="btn" onclick="createMaintenance()">Add Maintenance</button>
    </div>

    <div style="margin-top:12px" class="scroll">
      <table class="table" id="msTable">
        <thead><tr><th>When</th><th>Plate</th><th>Type</th><th>Status</th><th>Auto</th><th>Action</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </section>

  <!-- Repairs -->
  <section class="card span-6">
    <h2>Repairs & Cost Tracker</h2>
    <div class="grid-row" style="margin-top:8px">
      <select id="rpVehicle" class="input"></select>
      <input type="datetime-local" id="rpDate" class="input">
    </div>
    <div class="grid-row" style="margin-top:8px">
      <input id="rpDesc" class="input" placeholder="Description">
      <input id="rpCost" class="input" type="number" min="0" step="0.01" placeholder="Cost">
    </div>
    <div class="grid-row" style="margin-top:8px">
      <input id="rpBy" class="input" placeholder="Performed by">
      <input id="rpParts" class="input" placeholder="Parts used">
      <input id="rpLife" class="input" type="number" min="0" placeholder="Lifespan (months)">
    </div>
    <div style="margin-top:8px"><button class="btn" onclick="createRepair()">Log Repair</button></div>

    <div style="margin-top:12px" class="scroll">
      <table class="table" id="rpTable">
        <thead><tr><th>Date</th><th>Plate</th><th>Desc</th><th class="right">Cost</th><th>Parts</th><th>Next Replace</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </section>

  <!-- Fuel -->
  <section class="card span-6">
    <h2>Fuel Logs</h2>
    <div class="grid-row" style="margin-top:8px">
      <select id="fuelVehicle" class="input"></select>
      <select id="fuelDriver" class="input"></select>
    </div>
    <div class="grid-row" style="margin-top:8px">
      <input id="fuelLiters" class="input" type="number" step="0.01" placeholder="Liters">
      <input id="fuelCost" class="input" type="number" step="0.01" placeholder="Cost">
      <input id="fuelOdo" class="input" type="number" placeholder="Odometer (km)">
    </div>
    <div style="margin-top:8px">
      <input id="fuelDate" class="input" type="date">
      <button class="btn" style="margin-left:8px" onclick="createFuel()">Add Fuel</button>
    </div>

    <div style="margin-top:12px" class="scroll">
      <table class="table" id="fuelTable">
        <thead><tr><th>Date</th><th>Plate</th><th>Driver</th><th>Liters</th><th class="right">Cost</th><th>Odometer</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </section>

  <!-- Analytics -->
  <section class="card span-6">
    <h2>Analytics</h2>
    <div style="margin-top:8px">
      <div class="small">Maintenance cost (last 6 months)</div>
      <table class="table" id="costTable">
        <thead><tr><th>Plate</th><th>Month</th><th class="right">Total Cost</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>

    <div style="margin-top:12px">
      <div class="small">Fuel efficiency (estimated)</div>
      <table class="table" id="effTable">
        <thead><tr><th>Plate</th><th>Avg km/L</th><th>Latest km/L</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>

    <div style="margin-top:12px">
      <div class="small">Parts replacement watchlist</div>
      <table class="table" id="replTable"><thead><tr><th>Plate</th><th>Part</th><th>Installed</th><th>Life</th><th>Next</th><th>Status</th></tr></thead><tbody></tbody></table>
    </div>
  </section>

  <!-- Supplies Section -->
  <section class="card span-6">
    <h2>Supplies (Storeroom)</h2>
    <div style="margin-bottom:8px">
      <table class="table" id="supTable">
        <thead><tr><th>Item</th><th>Stock</th><th>Unit</th><th>Price</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
    <div style="margin-bottom:8px; display:flex; flex-direction:column; gap:8px;">
      <select id="supItem" class="input"></select>
      <input id="supQty" class="input" type="number" min="1" placeholder="Quantity">
      <select id="supVehicle" class="input"></select>
      <input id="supNotes" class="input" placeholder="Notes (optional)">
      <button class="btn" onclick="requestSupply()">Request Supply</button>
    </div>
    <div id="supReqResult" class="small" style="margin-top: 8px;"></div>
  </section>

  <!-- Preventive Maintenance Alerts Section -->
  <section class="card span-6">
    <h2>Preventive Maintenance Alerts</h2>
    <div class="scroll">
      <table class="table" id="alertTable">
        <thead><tr><th>Date</th><th>Plate</th><th>Type</th><th>Status</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </section>
</div>

<!-- Link to external JavaScript file -->
<script src="fleet.js"></script>
</body>
</html>