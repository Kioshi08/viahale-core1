<div class="p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 style="color:#4311A5;">Requests</h4>
        <button class="btn btn-primary" onclick="showCreateRequest()">+ Request</button>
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