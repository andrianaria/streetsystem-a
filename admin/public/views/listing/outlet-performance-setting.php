<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%; margin:0 0 0 5px;">
    <style>
        .ops-page-header { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .ops-subtitle { color:#6b7280; font-size:12px; margin-top:4px; }
        .ops-card { border:1px solid #dbe3ef; border-radius:8px; background:#fff; padding:16px; margin-bottom:16px; }
        .ops-card-title { font-weight:700; margin:0 0 12px; color:#111827; }
        .ops-card-title-row { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
        .ops-card-title-row .ops-card-title { margin:0; }
        .ops-summary-pill { border:1px solid #bfdbfe; background:#eff6ff; color:#1d4ed8; border-radius:8px; padding:8px 12px; font-weight:700; }
        .ops-row { margin-bottom:12px; }
        .ops-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .ops-muted { color:#6b7280; }
    </style>

    <?php
    echo_err();
    echo_res();
    ?>

    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="ops-page-header">
                <div>
                    <h1 class="panel-title">Setting Performance Outlet</h1>
                    <div class="ops-subtitle">{{selectedOutletName() || 'Pilih outlet'}} - target performance, mode download pajak/fee, dan investasi awal</div>
                </div>
                <button class="btn btn-default" ng-click="goBack()">
                    <span class="glyphicon glyphicon-chevron-left"></span> Kembali
                </button>
            </div>
        </div>

        <div class="panel-body">
            <div class="ops-card">
                <div class="ops-card-title">Target dan Formula Performance</div>
                <div class="row ops-row">
                    <div class="col-sm-3">
                        <label>Baseline Target</label>
                        <input class="form-control" type="number" ng-model="setting.baseline_target">
                    </div>
                    <div class="col-sm-3">
                        <label>Optimal Target</label>
                        <input class="form-control" type="number" ng-model="setting.optimal_target">
                    </div>
                    <div class="col-sm-2">
                        <label>Profit Sharing %</label>
                        <input class="form-control" type="number" ng-model="setting.profit_sharing_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Franchisee %</label>
                        <input class="form-control" type="number" ng-model="setting.franchisee_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Management %</label>
                        <input class="form-control" type="number" ng-model="setting.management_percent">
                    </div>
                </div>

                <div class="row ops-row">
                    <div class="col-sm-2">
                        <label>Reserved %</label>
                        <input class="form-control" type="number" ng-model="setting.reserved_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Target Food Cost %</label>
                        <input class="form-control" type="number" ng-model="setting.food_cost_target_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Target Payroll %</label>
                        <input class="form-control" type="number" ng-model="setting.payroll_target_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Target Profit %</label>
                        <input class="form-control" type="number" ng-model="setting.profit_margin_target_percent">
                    </div>
                    <div class="col-sm-2">
                        <label>Download Pajak/Fee</label>
                        <select class="form-control" ng-model="setting.tax_download_mode">
                            <option value="pb1_sc">PB1 + Service Charge</option>
                            <option value="sc_only">Service Charge saja</option>
                        </select>
                    </div>
                    <div class="col-sm-2">
                        <label>Mulai Periode</label>
                        <input class="form-control" ng-model="setting.tax_download_effective_period" placeholder="YYYY-MM">
                    </div>
                </div>

                <div class="ops-actions">
                    <button class="btn btn-primary" ng-click="saveSetting()" ng-disabled="saving || !model.outlet_id">
                        {{saving ? 'Menyimpan...' : 'Simpan Setting'}}
                    </button>
                </div>
            </div>

            <div class="ops-card">
                <div class="ops-card-title-row">
                    <div class="ops-card-title">Investasi Awal Outlet</div>
                    <div class="ops-summary-pill">
                        Total Investasi: {{totalInvestment() | currency:"Rp."}}
                    </div>
                </div>
                <div class="row ops-row">
                    <div class="col-sm-5">
                        <label>Keterangan</label>
                        <input class="form-control" ng-model="investmentForm.description" placeholder="Contoh: Renovasi, deposit sewa, equipment">
                    </div>
                    <div class="col-sm-3">
                        <label>Nominal</label>
                        <input class="form-control" type="number" ng-model="investmentForm.amount">
                    </div>
                    <div class="col-sm-3">
                        <label>Catatan</label>
                        <input class="form-control" ng-model="investmentForm.notes">
                    </div>
                    <div class="col-sm-1" style="padding-top:25px;">
                        <button class="btn btn-primary" ng-click="saveInvestment()" ng-disabled="savingInvestment || !model.outlet_id">Simpan</button>
                    </div>
                </div>

                <div class="ops-actions" style="margin-bottom:10px;">
                    <button class="btn btn-default btn-sm" ng-click="resetInvestmentForm()">Reset Form</button>
                </div>

                <div style="overflow-x:auto;">
                    <table class="table table-striped table-bordered">
                        <thead>
                        <tr>
                            <th>Keterangan</th>
                            <th class="text-right">Nominal</th>
                            <th>Catatan</th>
                            <th style="width:140px;">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr ng-repeat="row in investments">
                            <td>{{row.description}}</td>
                            <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                            <td>{{row.notes || '-'}}</td>
                            <td>
                                <button class="btn btn-xs btn-default" ng-click="editInvestment(row)">Edit</button>
                                <button class="btn btn-xs btn-danger" ng-click="deleteInvestment(row)">Hapus</button>
                            </td>
                        </tr>
                        <tr ng-if="!investments.length">
                            <td colspan="4" class="text-center ops-muted">Belum ada investasi awal untuk outlet ini.</td>
                        </tr>
                        </tbody>
                        <tfoot ng-if="investments.length">
                        <tr>
                            <th>Total Investasi</th>
                            <th class="text-right">{{totalInvestment() | currency:"Rp."}}</th>
                            <th colspan="2"></th>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
