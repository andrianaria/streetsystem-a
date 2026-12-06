<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%;margin:0 0 0 5px;">
    <?php
    echo_err();
    echo_res();
    ?>
    <style>
        .payment-fee-toolbar { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin-bottom:16px; }
        .payment-fee-toolbar .field { min-width:220px; }
        .payment-fee-panel-note { color:#667085; font-size:12px; margin-top:8px; }
        .payment-fee-table th, .payment-fee-table td { vertical-align:middle !important; }
        .payment-row-inactive { opacity:.65; background:#fafafa; }
        .payment-status { display:flex; align-items:center; justify-content:center; }
        .ss-switch { position:relative; display:inline-block; width:46px; height:24px; margin:0; }
        .ss-switch input { opacity:0; width:0; height:0; }
        .ss-switch-slider {
            position:absolute;
            cursor:pointer;
            top:0; left:0; right:0; bottom:0;
            background-color:#d0d5dd;
            transition:.2s ease;
            border-radius:999px;
        }
        .ss-switch-slider:before {
            position:absolute;
            content:"";
            height:18px;
            width:18px;
            left:3px;
            top:3px;
            background-color:#fff;
            transition:.2s ease;
            border-radius:50%;
            box-shadow:0 1px 2px rgba(16,24,40,.25);
        }
        .ss-switch input:checked + .ss-switch-slider { background-color:#2563eb; }
        .ss-switch input:focus + .ss-switch-slider { box-shadow:0 0 0 3px rgba(37,99,235,.18); }
        .ss-switch input:checked + .ss-switch-slider:before { transform:translateX(22px); }
        .bulk-fee-box { border:1px solid #dce3ec; border-radius:8px; background:#f8fafc; padding:16px; margin:0 0 18px; }
        .bulk-fee-grid { display:grid; grid-template-columns:repeat(4, minmax(180px, 1fr)); gap:12px; }
        .bulk-outlet-list { display:grid; grid-template-columns:repeat(3, minmax(180px, 1fr)); gap:8px 16px; max-height:240px; overflow:auto; background:#fff; border:1px solid #e4e7ec; border-radius:6px; padding:12px; }
        .bulk-outlet-list label { font-weight:normal; margin:0; }
        @media (max-width:900px) { .bulk-fee-grid, .bulk-outlet-list { grid-template-columns:1fr; } }
    </style>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Payment &amp; Fee Setup</h1>
        </div>

        <div class="panel-body">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>Master Payment</strong>
                </div>
                <div class="panel-body">
                    <div class="col-sm-12 m-b-md">
                        <button class="btn btn-primary" ng-click="addPaymentRow()">Tambah Payment</button>
                    </div>

                    <div class="col-sm-12 m-b-md">
                        <div class="payment-fee-toolbar">
                            <div class="field">
                                <label style="display:block; margin-bottom:6px;">Search Payment</label>
                                <input type="text" class="form-control" ng-model="filters.paymentSearch" placeholder="Cari payment atau remarks">
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-12">
                        <table class="table table-striped custom-table md-padding payment-fee-table">
                            <thead>
                            <tr>
                                <th style="width:70px;">ID</th>
                                <th style="min-width:260px;">Nama Payment</th>
                                <th style="width:120px;">Status</th>
                                <th style="width:130px;">Voucher</th>
                                <th>Remarks</th>
                                <th style="width:120px;">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr ng-repeat="row in filteredPayments()" ng-class="{'payment-row-inactive': !row.active}">
                                <td>{{row.payment_id || '-'}}</td>
                                <td><input type="text" class="form-control" ng-model="row.payment_name" placeholder="Nama payment"></td>
                                <td>
                                    <div class="payment-status">
                                        <label class="ss-switch">
                                            <input type="checkbox"
                                                   ng-model="row.active"
                                                   ng-change="savePaymentStatus(row, !row.active)"
                                                   ng-disabled="row._saving || !row.payment_id">
                                            <span class="ss-switch-slider"></span>
                                        </label>
                                    </div>
                                </td>
                                <td style="text-align:center;">
                                    <input type="checkbox" ng-model="row.voucher">
                                </td>
                                <td><input type="text" class="form-control" ng-model="row.remarks" placeholder="Remarks"></td>
                                <td>
                                    <button class="btn btn-success btn-sm" ng-click="savePaymentRow(row)" ng-disabled="row._saving">Simpan</button>
                                </td>
                            </tr>
                            <tr ng-if="filteredPayments().length == 0">
                                <td colspan="6" style="text-align:center; color:#777;">Belum ada payment yang cocok.</td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>Fee per Outlet</strong>
                </div>
                <div class="panel-body">
                    <div class="col-sm-12 m-b-md">
                        <div class="payment-fee-toolbar">
                            <div class="field">
                                <label style="display:block; margin-bottom:6px;">Outlet</label>
                                <select class="form-control" ng-model="filters.outletId" ng-change="loadFeeRows()">
                                    <option ng-repeat="outlet in outletOptions()" ng-value="outlet.id">{{outlet.name}}</option>
                                </select>
                            </div>
                            <div class="field" style="min-width:180px;">
                                <label style="display:block; margin-bottom:10px;">Outlet Filter</label>
                                <label style="font-weight:normal;">
                                    <input type="checkbox" ng-model="filters.showInactiveOutlet">
                                    Show inactive outlet
                                </label>
                            </div>
                            <div class="field">
                                <label style="display:block; margin-bottom:6px;">Search Fee</label>
                                <input type="text" class="form-control" ng-model="filters.feeSearch" placeholder="Cari payment / kategori / persen">
                            </div>
                            <div class="field">
                                <button class="btn btn-primary" ng-click="addFeeRow()">Tambah Fee Mapping</button>
                                <button class="btn btn-default" ng-click="openBulkFee()">Tambah ke Banyak Outlet</button>
                            </div>
                        </div>
                        <div class="payment-fee-panel-note">
                            Fee outlet ini akan dipakai saat input laporan harian untuk auto-calculate fee berdasarkan payment yang dipilih.
                        </div>
                    </div>

                    <div class="col-sm-12" ng-if="bulkFee.visible">
                        <div class="bulk-fee-box">
                            <h4 style="margin-top:0;">Tambah Fee Mapping ke Banyak Outlet</h4>
                            <div class="bulk-fee-grid">
                                <div>
                                    <label>Payment</label>
                                    <select class="form-control" ng-model="bulkFee.payment_id"
                                            ng-options="payment.payment_id as payment.payment_name for payment in payments">
                                        <option value="">Pilih payment</option>
                                    </select>
                                </div>
                                <div>
                                    <label>Kategori Fee</label>
                                    <select class="form-control" ng-model="bulkFee.category_id"
                                            ng-options="category.category_id as category.category_name for category in categories">
                                        <option value="">Pilih kategori fee</option>
                                    </select>
                                </div>
                                <div>
                                    <label>Persentase (%)</label>
                                    <input type="number" step="0.001" min="0" class="form-control" ng-model="bulkFee.percentage">
                                </div>
                                <div>
                                    <label>Mode Hitung</label>
                                    <select class="form-control" ng-model="bulkFee.tax">
                                        <option ng-repeat="tax in taxOptions" ng-value="tax.id">{{tax.name}}</option>
                                    </select>
                                </div>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; margin:16px 0 8px; flex-wrap:wrap;">
                                <div style="min-width:260px;">
                                    <label>Cari Outlet</label>
                                    <input type="text" class="form-control" ng-model="bulkFee.outletSearch" placeholder="Cari nama outlet">
                                </div>
                                <div>
                                    <button class="btn btn-default btn-sm" ng-click="setAllBulkOutlets(true)">Pilih Semua</button>
                                    <button class="btn btn-default btn-sm" ng-click="setAllBulkOutlets(false)">Kosongkan</button>
                                </div>
                            </div>
                            <div class="bulk-outlet-list">
                                <label ng-repeat="outlet in bulkOutletOptions()">
                                    <input type="checkbox" ng-model="bulkFee.outlet_ids[outlet.id]">
                                    {{outlet.name}} <small ng-if="outlet.status != 'ACTIVE'">({{outlet.status}})</small>
                                </label>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:14px;">
                                <strong>{{selectedBulkOutletCount()}} outlet dipilih</strong>
                                <div>
                                    <button class="btn btn-default" ng-click="closeBulkFee()" ng-disabled="bulkFee.saving">Batal</button>
                                    <button class="btn btn-primary" ng-click="saveBulkFee()" ng-disabled="bulkFee.saving || selectedBulkOutletCount() == 0">
                                        {{bulkFee.saving ? 'Menyimpan...' : 'Simpan ke Outlet Terpilih'}}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-12">
                        <table class="table table-striped custom-table md-padding payment-fee-table">
                            <thead>
                            <tr>
                                <th style="width:70px;">ID</th>
                                <th style="min-width:230px;">Payment</th>
                                <th style="min-width:260px;">Kategori Fee</th>
                                <th style="width:140px;">Persentase (%)</th>
                                <th style="min-width:260px;">Mode Hitung</th>
                                <th style="width:170px;">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr ng-repeat="row in filteredFeeRows()">
                                <td>{{row.fee_id || '-'}}</td>
                                <td>
                                    <select class="form-control"
                                            ng-model="row.payment_id"
                                            ng-options="payment.payment_id as payment.payment_name for payment in payments">
                                        <option value="">Pilih payment</option>
                                    </select>
                                </td>
                                <td>
                                    <select class="form-control"
                                            ng-model="row.category_id"
                                            ng-options="category.category_id as category.category_name for category in categories">
                                        <option value="">Pilih kategori fee</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" step="0.001" class="form-control" ng-model="row.percentage" placeholder="0.000">
                                </td>
                                <td>
                                    <select class="form-control" ng-model="row.tax">
                                        <option ng-repeat="tax in taxOptions" ng-value="tax.id">{{tax.name}}</option>
                                    </select>
                                </td>
                                <td>
                                    <button class="btn btn-success btn-sm" ng-click="saveFeeRow(row)" ng-disabled="row._saving">Simpan</button>
                                    <button class="btn btn-danger btn-sm" ng-click="deleteFeeRow(row)" ng-disabled="!row.fee_id || row._saving">Hapus</button>
                                </td>
                            </tr>
                            <tr ng-if="filteredFeeRows().length == 0">
                                <td colspan="6" style="text-align:center; color:#777;">Belum ada fee mapping untuk outlet ini.</td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
