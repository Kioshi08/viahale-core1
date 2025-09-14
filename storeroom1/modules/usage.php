<div class="p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 style="color:#9A66FF;">Usage Trends</h4>
        <select id="trendMonths" class="form-select w-auto">
            <option value="6">Last 6 months</option>
            <option value="3">Last 3 months</option>
            <option value="12">Last 12 months</option>
        </select>
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-hover" id="trendTable">
            <thead class="table-light">
                <tr><th>Month</th><th>Item</th><th class="text-end">Used</th></tr>
            </thead>
            <tbody>
                <!-- Usage trends data loaded here by script.js -->
            </tbody>
        </table>
    </div>
</div>