<div class="panel panel-default" ng-init="activate()">
    <style>
        .inventory-toolbar { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; }
        .inventory-toolbar .left { display:flex; flex-wrap:wrap; align-items:flex-end; gap:16px; }
        .inventory-kpi { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px 14px; min-width:220px; }
        .inventory-kpi .label { display:block; color:#6b7280; font-weight:600; letter-spacing:.02em; }
        .inventory-kpi .value { font-size:18px; font-weight:800; margin-top:4px; }
        .muted { color:#6b7280; }
        .cell-name { font-weight:700; }
        .cell-name .warn { margin-left:8px; }
    </style>
    <div class="panel-heading">
        <h1 class="panel-title">Inventory</h1>
    </div>
    <div class="panel-body">
        <ul class="nav nav-tabs" style="margin-bottom:12px;">
            <li ng-class="{active: activeTab=='general'}">
                <a ng-click="setTab('general')">General Inventory</a>
            </li>
            <li ng-class="{active: activeTab=='equipment'}">
                <a ng-click="setTab('equipment')">Equipment</a>
            </li>
        </ul>
        <div class="row m-b-md">
            <div class="col-sm-12">
                <div class="inventory-toolbar">
                    <div class="left">
                        <div class="inventory-kpi">
                            <span class="label">Total Inventory Value</span>
                            <span class="value">{{totalValue | currency:"Rp."}}</span>
                            <div class="muted" style="font-size:12px; margin-top:4px;">
                                Shown: {{filteredTotalValue | currency:"Rp."}}
                            </div>
                        </div>
                        <div class="inventory-kpi">
                            <span class="label">Items</span>
                            <span class="value">{{stats.shown_items}} / {{stats.total_items}}</span>
                            <div class="muted" style="font-size:12px; margin-top:4px;">
                                Negative stock: {{stats.negative_items}}
                            </div>
                        </div>
                        <div style="padding-bottom:4px;">
                            <label class="checkbox-inline" style="margin:0;">
                                <input type="checkbox" ng-model="showZeroStock" ng-change="applyFilter()">
                                Show zero stock
                            </label>
                        </div>
                        <div style="padding-bottom:4px;">
                            <button class="btn btn-sm btn-primary download-btn" ng-click="downloadXls()">
                                <i class="glyphicon glyphicon-download-alt"></i>
                                <span>Download XLSX</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row m-b-md" ng-if="!loading">
            <div class="col-sm-12" style="max-width:520px;">
                <div class="muted" style="font-weight:600; margin-bottom:6px;">Search Bahan Baku</div>
                <input type="text"
                       ng-model="qcksearch.query"
                       ng-change="applyFilter()"
                       class="form-control"
                       placeholder="Type nama bahan baku...">
            </div>
        </div>

        <div class="row m-t-md" ng-if="loading">
            <div class="col-sm-12">
                Loading inventory...
            </div>
        </div>

        <div class="row m-t-md" ng-if="!loading">
            <div class="col-sm-12">
                <!-- moved to KPI cards -->
            </div>
        </div>

        <div class="row m-t-md" ng-if="!loading">
            <div class="col-sm-12 scrollablediv">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Bahan Baku</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Base Price</th>
                            <th class="text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="row in filteredItems track by $index">
                            <td>{{$index+1}}</td>
                            <td>
                                <span class="cell-name">{{row.name}}</span>
                                <span ng-if="row.is_negative_stock" class="text-danger warn" title="Stock minus dianggap 0 untuk perhitungan value">
                                    <i class="fa fa-exclamation-triangle"></i>
                                </span>
                            </td>
                            <td class="text-right">{{row.stock_available}}</td>
                            <td class="text-right">{{row.base_price | currency:"Rp."}}</td>
                            <td class="text-right">{{row.value | currency:"Rp."}}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-right"><b>Total</b></td>
                            <td class="text-right"><b>{{totalValue | currency:"Rp."}}</b></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
