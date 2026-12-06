<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>
<style>
    .restock-page .panel-body{padding:18px 20px 24px}
    .restock-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:16px}
    .restock-search{width:320px;max-width:100%}
    .restock-options{display:flex;align-items:center;gap:14px;color:#65748b;font-size:12px}
    .restock-options label{font-weight:500;margin:0;white-space:nowrap}
    .restock-table-wrap{border:1px solid #dfe5ee;overflow-x:auto}
    .restock-table{min-width:1420px;margin:0}
    .restock-table th{white-space:nowrap;font-size:11px;text-transform:uppercase;letter-spacing:.2px}
    .restock-table td{font-size:12px;vertical-align:middle}
    .restock-table .number{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
    .restock-table .safety-input{width:82px;min-width:82px;height:30px;padding:5px 8px;text-align:right}
    .restock-table .recommendation{font-weight:700;color:#b45309;white-space:nowrap}
    .restock-table .recommendation.is-zero{color:#7c8798;font-weight:500}
    .restock-status{display:inline-flex;align-items:center;border-radius:999px;padding:4px 9px;font-size:11px;font-weight:700;white-space:nowrap}
    .restock-status.is-restock{background:#fff0e8;color:#c2410c}
    .restock-status.is-ok{background:#e9f8f0;color:#16734a}
    @media(max-width:700px){.restock-toolbar{align-items:stretch;flex-direction:column}.restock-search{width:100%}.restock-options{justify-content:space-between}}
</style>
<div class="restock-page" style="height:100%;margin:0;">
    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">List Restock Equipment</h1>
        </div>
        <div class="panel-body">
            <div class="restock-toolbar">
                <div class="restock-options">
                    <input type="search" ng-model="qcksearch.query" class="form-control restock-search" placeholder="Cari equipment..." aria-label="Cari equipment">
                    <label><input type="checkbox" ng-model="hideZeroSafety"> Sembunyikan safety stock 0</label>
                    <label><input type="checkbox" ng-model="hideSafe"> Sembunyikan yang aman</label>
                </div>
                <button class="btn btn-primary download-btn" ng-click="downloadReport()"><i class="glyphicon glyphicon-download-alt"></i> Download XLSX</button>
            </div>
            <div class="restock-table-wrap">
                <table class="table table-striped custom-table md-padding restock-table">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">Produk</th>
                            <th st-skip-natural="true">Stock Real</th>
                            <th st-skip-natural="true">Safety Stock</th>
                            <th st-skip-natural="true">Pending Qty PO</th>
                            <th st-skip-natural="true">Status</th>
                            <th st-skip-natural="true">Rekomendasi</th>
                            <th st-skip-natural="true">Harga Modal</th>
                            <th st-skip-natural="true">Harga Jual</th>
                            <th st-skip-natural="true">Profit</th>
                            <th st-skip-natural="true">Kategori</th>
                            <th st-skip-natural="true">Gramasi</th>
                            <th st-skip-natural="true">Last Ordered</th>
                            <th st-skip-natural="true">Last Supplier</th>
                            <th st-skip-natural="true">Last Qty Ordered</th>
                            <th st-skip-natural="true">Fraction</th>
                            <th st-skip-natural="true">Last Price</th>
                            <th st-skip-natural="true">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="row in list | filter:searchStock | orderBy:restockPriority">
                            <td>{{$index + 1}}</td>
                            <td class="m-w-200"><strong>{{row.name}}</strong></td>
                            <td class="number">{{row.stock_available}}</td>
                            <td><input type="number" min="0" step="1" class="form-control safety-input" ng-model="row.safety_stock" ng-blur="updateSafetyStock(row)" ng-disabled="row.safetySaving" aria-label="Safety stock {{row.name}}"></td>
                            <td class="number">{{row.qty_pending }}</td>
                            <td><span class="restock-status" ng-class="{'is-restock': needsRestock(row), 'is-ok': !needsRestock(row)}">{{needsRestock(row) ? 'RESTOCK' : 'AMAN'}}</span></td>
                            <td class="recommendation" ng-class="{'is-zero': !needsRestock(row)}">{{recommendedRestock(row)}}</td>
                            <td>{{row.base_price | currency:"Rp."}}</td>
                            <td>{{row.unit_price | currency:"Rp."}}</td>
                            <td>{{row.profit | currency:"Rp."}}</td>
                            <td>{{row.category }}</td>
                            <td>{{row.weight }}</td>
                            <td>{{row.ordered_at }}</td>
                            <td>{{row.supplier_name}}</td>
                            <td>{{row.quantity_ordered}}</td>
                            <td>{{row.unit}}</td>
                            <td>{{row.unit_nett | currency: "Rp."}}</td>
                            <td>{{row.total | currency:"Rp."}}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
