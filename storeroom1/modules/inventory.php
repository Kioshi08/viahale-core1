<div class="p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 style="color:#9A66FF;">Inventory</h4>
        <button class="btn btn-outline-primary" onclick="showCreateItem()">+ New Item</button>
    </div>
    <div id="lowStockAlerts" class="mb-3">
        <!-- Low stock alerts loaded here by script.js -->
    </div>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-hover" id="itemsTable">
            <thead class="table-light">
                <tr><th>Item</th><th>Stock</th><th>Reorder</th><th>Unit</th><th>Supplier</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                <!-- Item list loaded here by script.js -->
            </tbody>
        </table>
    </div>
    <h5 style="color:#9A66FF;">Reorder List</h5>
    <p class="text-muted mb-2">Items below reorder level</p>
    <div class="table-responsive">
        <table class="table table-striped table-hover" id="reorderTable">
            <thead class="table-light">
                <tr><th>Item</th><th>Stock</th><th>Reorder</th><th>Supplier</th><th class="text-end">Reorder</th></tr>
            </thead>
            <tbody>
                <!-- Reorder list loaded here by script.js -->
            </tbody>
        </table>
    </div>
</div>