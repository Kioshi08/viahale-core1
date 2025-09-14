<?php
// index.php
require_once __DIR__ . '/../includes/db_connect.php'; // Not strictly needed here, but good practice for any future PHP logic
require_once __DIR__ . '/../includes/auth.php';
// Authenticate and authorize the user for the dashboard
require_role('storeclerk', 'admin1');

// Define an array for modules that require PHP pre-rendering or variable access (though less needed with JS APIs)
$dashboard_modules = [
    'overview' => 'Overview',
    'inventory' => 'Inventory',
    'requests' => 'Requests',
    'suppliers' => 'Suppliers',
    'usage' => 'Usage Trends',
    // Add new modules here: 'new_module_slug' => 'New Module Display Name',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ViaHale — Store Room Clerk Dashboard</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
<script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>
<link rel="stylesheet" href="style.css"> <!-- Link to external CSS -->
</head>
<body>

<!-- Sidebar -->
<div class="sidebar d-flex flex-column justify-content-between">
  <div>
    <div class="d-flex justify-content-center align-items-center mb-5 mt-3">
      <img src="../logo1.png" class="img-fluid" style="max-width: 200px; height: auto;" alt="Logo">
    </div>
    <nav class="nav flex-column">
      <?php
      // Map icons to module slugs for dynamic sidebar generation
      $module_icons = [
          'overview'  => 'grid-outline',
          'inventory' => 'cube-outline',
          'requests'  => 'clipboard-outline',
          'suppliers' => 'people-outline',
          'usage'     => 'trending-up-outline',
          // Add icons for new modules here: 'new_module_slug' => 'new-icon-name-outline',
      ];
      foreach ($dashboard_modules as $slug => $name):
          $icon = $module_icons[$slug] ?? 'information-circle-outline'; // Default icon
      ?>
        <a class="nav-link <?= ($slug === 'overview' ? 'active' : '') ?>" href="#" data-section="<?= $slug ?>">
          <ion-icon name="<?= $icon ?>"></ion-icon><?= htmlspecialchars($name) ?>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>
  <div class="p-3 border-top mb-2">
    <a class="nav-link text-danger" href="/core1/logout.php" onclick="return confirm('Are you sure you want to log out?')">
      <ion-icon name="log-out-outline" style="vertical-align:middle;margin-right:4px;"></ion-icon>Logout
    </a>
  </div>
</div>

<!-- Main Content -->
<div class="main-content">
  <div class="card mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center p-4">
      <div>
        <h2 style="font-weight:700;color:#6532c9;font-size:2rem;">Store Room Clerk Dashboard</h2>
        <div class="text-muted" style="font-size:1rem;">Welcome back, <span style="color:#4311a5;font-weight:600;"><?=htmlspecialchars($username)?></span></div>
      </div>
      <div class="d-flex align-items-center gap-3">
        <ion-icon name="person-circle-outline" style="font-size:2.2rem;color:#4311a5;"></ion-icon>
        <span style="font-weight:600;color:#4311a5;"><?=htmlspecialchars($username)?></span>
      </div>
    </div>
  </div>

<div class="container-fluid"> <!-- Changed to container-fluid for wider content -->
  <!-- Dynamic Module Loading Area -->

  <!-- === Overview Section === -->
  <section id="section-overview" class="card module-section mb-4 active">
    <div class="p-4">
      <h4 style="color:#4311A5;" class="mb-4">Overview</h4>
      <div class="row g-3 mb-4" id="overviewBlocks">
        <!-- Stat cards will be loaded here by JS -->
      </div>
      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <div class="card h-100">
            <div class="card-body">
              <h6 class="card-title">Usage Trends (Past 6 Months)</h6>
              <div class="d-flex justify-content-between align-items-center mb-3">
                <select id="trendMonths" class="form-select form-select-sm w-auto">
                  <option value="3">Last 3 Months</option>
                  <option value="6" selected>Last 6 Months</option>
                  <option value="12">Last 12 Months</option>
                </select>
              </div>
              <div class="table-responsive" style="height: 250px; overflow-y: auto;">
                <table class="table table-sm table-hover" id="trendTable">
                  <thead class="sticky-top bg-light">
                    <tr><th>Month</th><th>Item</th><th class="text-end">Used Qty</th></tr>
                  </thead>
                  <tbody>
                    <!-- Usage trends loaded here -->
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
        <div class="col-12 col-lg-6">
          <div class="card h-100">
            <div class="card-body">
              <h6 class="card-title">Low Stock Items</h6>
              <div id="lowStockAlerts" class="mb-3">
                <!-- Low stock alerts will be loaded here by JS -->
              </div>
              <div class="table-responsive" style="height: 250px; overflow-y: auto;">
                <table class="table table-sm table-hover" id="reorderTable">
                  <thead class="sticky-top bg-light">
                    <tr><th>Item</th><th>Stock</th><th>Reorder</th><th>Supplier</th><th class="text-end">Action</th></tr>
                  </thead>
                  <tbody>
                    <!-- Reorder list loaded here by JS -->
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- === Inventory Section === -->
  <section id="section-inventory" class="card module-section mb-4">
    <div class="p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 style="color:#4311A5;">Inventory</h4>
            <button class="btn btn-primary" onclick="showCreateItem()">
                <ion-icon name="add-circle-outline" class="me-1"></ion-icon> New Item
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="itemsTable">
                <thead class="table-light">
                    <tr><th>Item</th><th>Stock</th><th>Reorder</th><th>Unit</th><th>Supplier</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    <!-- Inventory items loaded here by script.js -->
                </tbody>
            </table>
        </div>
    </div>
  </section>

  <!-- === Requests Section === -->
  <section id="section-requests" class="card module-section mb-4">
    <div class="p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 style="color:#4311A5;">Requests</h4>
            <button class="btn btn-primary" onclick="showCreateRequest()">
                <ion-icon name="add-circle-outline" class="me-1"></ion-icon> Request
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="requestsTable">
                <thead class="table-light">
                    <tr><th>When</th><th>Item</th><th>Qty</th><th>Priority</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    <!-- Requests list loaded here by script.js -->
                </tbody>
            </table>
        </div>
    </div>
  </section>

  <!-- === Suppliers Section === -->
  <section id="section-suppliers" class="card module-section mb-4">
    <div class="p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 style="color:#6532C9;">Suppliers</h4>
            <button class="btn btn-primary" onclick="showCreateSupplier()">
                <ion-icon name="add-circle-outline" class="me-1"></ion-icon> Supplier
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="suppliersTable">
                <thead class="table-light">
                    <tr><th>Name</th><th>Contact</th><th>Email</th></tr> <!-- Added Email for suppliers -->
                </thead>
                <tbody>
                    <!-- Suppliers list loaded here by script.js -->
                </tbody>
            </table>
        </div>
    </div>
  </section>

  <!-- === Usage Trends Section (Placeholder, actual content moved to overview for now) === -->
  <section id="section-usage" class="card module-section mb-4">
    <div class="p-4">
        <h4 style="color:#4311A5;">Usage Trends</h4>
        <p class="text-muted">Usage trends are displayed in the Overview section.</p>
        <!-- The content for Usage Trends is currently displayed in the Overview section for consolidated view.
             If you want a dedicated, more detailed usage section, you would put it here. -->
    </div>
  </section>

</div>

<!-- Modals -->
<div id="modalBackdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);align-items:center;justify-content:center;z-index:999">
  <div id="modal" style="background:#0f1220;border-radius:10px;padding:20px;width:640px;max-width:96%;color:#222;box-shadow:0 10px 30px rgba(0,0,0,0.2);">
    <div id="modalTitle" style="font-weight:700;margin-bottom:15px;font-size:1.5rem;color:#4311A5;"></div>
    <div id="modalBody"></div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px">
      <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
      <button class="btn btn-primary" id="modalSaveBtn">Save</button>
    </div>
  </div>
</div>

<script>
    // Pass PHP variables to JavaScript
    const CURRENT_USERNAME = "<?php echo addslashes($username); ?>";
    const API_ENDPOINT = "api.php"; // Define your API endpoint
</script>
<script src="script.js"></script> <!-- Link to external JavaScript -->
</body>
</html>