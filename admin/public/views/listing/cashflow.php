<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>
<style>
    .cashflow-page {
        height: 100%;
        margin: 0;
    }

    .cashflow-panel {
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .04);
    }

    .cashflow-panel .panel-heading {
        background: #fff;
        border-bottom: 1px solid #e5e7eb;
        padding: 18px 24px;
    }

    .cashflow-panel .panel-title {
        font-size: 20px;
        font-weight: 800;
        color: #111827;
    }

    .cashflow-toolbar {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        padding: 18px;
        margin-bottom: 18px;
    }

    .cashflow-filter-grid {
        display: grid;
        grid-template-columns: minmax(260px, 1.25fr) minmax(220px, .8fr) minmax(240px, .9fr);
        gap: 16px;
        align-items: start;
    }

    .cashflow-field label {
        display: block;
        margin-bottom: 7px;
        color: #374151;
        font-weight: 700;
    }

    .cashflow-field .form-control,
    .cashflow-field select,
    .cashflow-field .btn {
        height: 42px;
        border-radius: 10px;
    }

    .cashflow-field .input-group {
        width: 100%;
        margin-bottom: 0;
    }

    .cashflow-field select {
        width: 100%;
        border: 1px solid #d1d5db;
        background: #fff;
        padding: 6px 12px;
    }

    .cashflow-toolbar-footer {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 12px;
        align-items: center;
        border-top: 1px solid #eef2f7;
        margin-top: 18px;
        padding-top: 14px;
    }

    .cashflow-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .cashflow-tab {
        border: 1px solid #e5e7eb;
        background: #fff;
        color: #111827;
        border-radius: 999px;
        padding: 10px 16px;
        font-weight: 700;
        transition: all .15s ease;
    }

    .cashflow-tab.active,
    .cashflow-tab:hover {
        background: #2563eb;
        border-color: #2563eb;
        color: #fff;
    }

    .cashflow-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
        position: relative;
    }

    .cashflow-actions .btn {
        border-radius: 10px;
        font-weight: 700;
        padding: 10px 16px;
    }

    .cashflow-download-menu {
        position: absolute;
        right: 0;
        top: 46px;
        z-index: 20;
        min-width: 260px;
        padding: 8px;
        margin: 0;
        list-style: none;
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        box-shadow: 0 18px 38px rgba(15, 23, 42, .14);
    }

    .cashflow-download-menu a {
        display: block;
        padding: 10px 12px;
        color: #111827;
        border-radius: 8px;
        cursor: pointer;
        text-decoration: none;
        font-weight: 600;
    }

    .cashflow-download-menu a:hover {
        background: #f3f4f6;
    }

    .cashflow-detail-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin: 18px 0 12px;
    }

    .cashflow-search {
        width: 100%;
        max-width: 360px;
        height: 42px;
        border-radius: 10px;
    }

    /* Keep the filters above the reconciliation summary and detail table. */
    .cashflow-panel .panel-body { display:flex; flex-direction:column; }
    .cashflow-panel .panel-body > .col-sm-12 { order:2; }
    .cashflow-panel .panel-body > .col-sm-12[ng-if="option == 0"] { display:contents; }
    .cashflow-toolbar { order:1; }
    .cashflow-summary-block { order:2; }
    .cashflow-detail-toolbar { order:3; }
    .cashflow-detail-error { order:3; }
    .cashflow-detail-table { order:4; }

    .cashflow-reconciliation-card {
        border:1px solid #dbe3ee !important;
        border-radius:14px !important;
        padding:18px !important;
        background:#f8fafc !important;
        box-shadow:0 8px 20px rgba(15,23,42,.04) !important;
    }
    .cashflow-summary-grid {
        display:grid;
        grid-template-columns:repeat(4, minmax(0,1fr));
        gap:10px;
    }
    .cashflow-summary-grid > div {
        border:1px solid #e2e8f0 !important;
        border-radius:10px !important;
        padding:12px !important;
        background:#fff !important;
        min-height:92px;
    }
    .cashflow-summary-grid > div > div:nth-child(2) {
        color:#1f2937;
        font-size:19px !important;
        line-height:1.2;
        margin-top:5px;
    }
    .cashflow-summary-grid-secondary {
        grid-template-columns:repeat(3, minmax(0,1fr));
        margin-top:10px !important;
    }
    .cashflow-summary-grid-secondary > div {
        min-height:88px;
        background:#fff !important;
    }
    .cashflow-summary-grid-secondary > div:nth-child(2) {
        border-color:#bfdbfe !important;
        background:#f8fbff !important;
    }
    .cashflow-summary-grid-secondary > div:nth-child(3) {
        border-color:#fed7aa !important;
        background:#fff7ed !important;
    }
    @media (max-width:1100px) {
        .cashflow-summary-grid { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .cashflow-summary-grid-secondary { grid-template-columns:1fr; }
    }
    @media (max-width:600px) {
        .cashflow-summary-grid { grid-template-columns:1fr; }
    }

    @media (max-width: 900px) {
        .cashflow-filter-grid {
            grid-template-columns: 1fr;
        }

        .cashflow-actions,
        .cashflow-tabs,
        .cashflow-actions .btn {
            width: 100%;
        }

        .cashflow-actions .btn,
        .cashflow-tab {
            justify-content: center;
            text-align: center;
        }

        .cashflow-download-menu {
            left: 0;
            right: auto;
            width: 100%;
        }
    }
</style>
<div class="cashflow-page"> <?php
                                                        echo_err();
                                                        echo_res();
                                                        ?> <div class="panel panel-default cashflow-panel">
        <div class="panel-heading">
            <h1 class="panel-title"> Cash Flow (Monthly) </h1>
        </div>
        <div class="panel-body">
            <div class="cashflow-toolbar">
                <div class="cashflow-filter-grid">
                    <div class="cashflow-field">
                        <label>Outlet</label>
                        <select class="form-control" ng-change="changeOutlet()" ng-model="model.outlet" ng-options="x.id as x.name for x in outletList" ng-init="model.outlet = model.outlet || outletList[0].id" name="outlet" id="outlet"></select>
                    </div>
                    <div class="cashflow-field">
                        <label>Tanggal</label>
                        <p class="input-group">
                            <input type="text" class="form-control" datepicker-popup="yyyy-MM" ng-model="model.period" is-open="datepicker.openedModel" datepicker-options="{{dateOptions1}}" ng-required="true" close-text="Close" show-button-bar="false" required="" datepicker-mode="'month'" ng-change="changeOutlet()" ng-disabled="isNotAdmin()">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default" ng-click="openModelStartDate($event)">
                                    <i class="glyphicon glyphicon-calendar"></i>
                                </button>
                            </span>
                        </p>
                    </div>
                    <div class="cashflow-field">
                        <label>Versi Laporan</label>
                        <select class="form-control" ng-if="isSuperAdmin()" ng-model="model.reportMode" ng-options="x.id as x.name for x in reportModeList" ng-change="changeOutlet()"></select>
                        <input type="text" class="form-control" ng-if="!isSuperAdmin()" value="Laporan Asli" disabled>
                        <div class="text-muted" style="font-size:11px; margin-top:6px;" ng-if="model.reportMode == 'original'">Data asli tanpa adjustment manual.</div>
                        <div class="text-muted" style="font-size:11px; margin-top:6px;" ng-if="isSuperAdmin() && model.reportMode == 'adjusted'">Mengikuti transaksi yang dikeluarkan/diadjust.</div>
                    </div>
                </div>
                <div class="cashflow-toolbar-footer">
                    <div class="cashflow-tabs">
                        <button type="button" class="cashflow-tab" ng-class="{'active': option == 0}" ng-click="openOption(0)">Cash Flow</button>
                        <button type="button" class="cashflow-tab" ng-class="{'active': option == 1}" ng-click="openOption(1)">Laporan Profit</button>
                        <button type="button" class="cashflow-tab" ng-class="{'active': option == 2}" ng-click="openOption(2)">Detail Sales</button>
                        <button type="button" class="cashflow-tab" ng-class="{'active': option == 3}" ng-click="openOption(3)">Petty Cash</button>
                        <button type="button" class="cashflow-tab" ng-class="{'active': option == 4}" ng-click="openOption(4)">Fee Komisi</button>
                    </div>
                    <div class="cashflow-actions">
                        <button type="button" class="btn btn-default" ng-if="option == 0" ng-click="refreshLastCash()">Refresh Cash Awal</button>
                        <button type="button" class="btn btn-primary download-btn" ng-click="downloadMenuOpen = !downloadMenuOpen">
                            <i class="glyphicon glyphicon-download-alt"></i> Download Laporan <span class="caret"></span>
                        </button>
                        <ul class="cashflow-download-menu" ng-show="downloadMenuOpen">
                            <li><a ng-click="downloadMenuOpen=false; downloadReportPb1AndServiceCharge()">Laporan Profit PB1+SC</a></li>
                            <li><a ng-click="downloadMenuOpen=false; downloadReportServiceChargeOnly()">Laporan Profit SC saja</a></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-sm-12" ng-if="option == 0">
                <div class="col-xs-12 m-b-md cashflow-summary-block" style="padding:0;">
                    <div class="text-muted" ng-if="endingReconciliationLoading" style="padding:10px 0;">Memuat rekonsiliasi saldo akhir...</div>
                    <div class="alert alert-danger" ng-if="endingReconciliationError">{{endingReconciliationError}}</div>
                    <div class="cashflow-reconciliation-card" ng-if="endingReconciliation" style="border:1px solid #e2e8f0; border-radius:12px; padding:16px; background:#fff; box-shadow:0 8px 24px rgba(15,23,42,.05);">
                        <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start; flex-wrap:wrap; margin-bottom:12px;">
                            <div>
                                <div style="font-weight:700; font-size:16px;">Rekonsiliasi Saldo Akhir</div>
                                <div class="text-muted" style="font-size:12px;">Periode {{endingReconciliation.period_start | date:'dd MMM yyyy'}} s/d {{endingReconciliation.period_end | date:'dd MMM yyyy'}}</div>
                            </div>
                            <span class="label" ng-class="{'label-success': Math.abs(endingReconciliation.difference) < 1, 'label-danger': Math.abs(endingReconciliation.difference) >= 1}" style="font-size:12px; padding:6px 10px;">
                                {{Math.abs(endingReconciliation.difference) < 1 ? 'Balance' : 'Ada Selisih'}}
                            </span>
                        </div>
                        <div class="cashflow-summary-grid">
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo akhir dari mutasi</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.bank_ending_balance | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">{{endingReconciliation.bank_ending_balance_date || 'Belum ada mutasi'}}</div>
                            </div>
                            <div ng-if="endingReconciliation.bank_next_day_balance_date" style="border:1px solid #bfdbfe; border-radius:10px; padding:12px; background:#f8fbff;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo mutasi tanggal 1 berikutnya</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.bank_next_day_balance | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">{{endingReconciliation.bank_next_day_balance_date}}</div>
                            </div>
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo kas akhir outlet</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.cash_ending_balance | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">{{endingReconciliation.cash_ending_balance_date || 'Belum ada laporan kas'}}</div>
                            </div>
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Selisih rekonsiliasi pendapatan</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.revenue_reconciliation_difference | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Dana belum diterima termasuk refund SO-FHR yang belum masuk</div>
                                <div class="text-muted" style="font-size:11px; margin-top:6px;" ng-if="endingReconciliation.so_fhr_refund_difference > 0">
                                    Pendapatan/platform: {{endingReconciliation.revenue_reconciliation_base_difference | currency:'Rp.'}}
                                    + refund SO-FHR: {{endingReconciliation.so_fhr_refund_difference | currency:'Rp.'}}
                                </div>
                            </div>
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Biaya mutasi belum tercatat</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.unrecorded_bank_expense | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">{{endingReconciliation.unrecorded_bank_expense_count}} transaksi DB</div>
                            </div>
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Inventory dari cash flow</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.inventory_adjustment | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Nilai cashflow inventory dibuat positif</div>
                            </div>
                            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Selisih refund SO-FHR</div>
                                <div style="font-size:20px; font-weight:800;">{{endingReconciliation.so_fhr_refund_difference | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Komponen positif dalam selisih rekonsiliasi pendapatan</div>
                            </div>
                        </div>
                        <div class="cashflow-summary-grid cashflow-summary-grid-secondary">
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo lengkap + inventory</div>
                                <div style="font-size:22px; font-weight:800;">{{endingReconciliation.complete_ending_balance | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Mutasi akhir + kas akhir + dana belum diterima/refund + inventory + biaya belum tercatat</div>
                            </div>
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo akhir cash flow</div>
                                <div style="font-size:22px; font-weight:800;">{{endingReconciliation.system_ending_balance | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Saldo akhir berdasarkan data cash flow sistem</div>
                            </div>
                            <div style="background:#fff7ed; border:1px solid #fed7aa; border-radius:10px; padding:12px;">
                                <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Selisih cash flow vs saldo lengkap</div>
                                <div style="font-size:22px; font-weight:800;" ng-style="{'color': Math.abs(endingReconciliation.difference) < 1 ? '#15803d' : '#b91c1c'}">{{endingReconciliation.difference | currency:'Rp.'}}</div>
                                <div class="text-muted" style="font-size:12px;">Saldo akhir cash flow - saldo lengkap</div>
                            </div>
                        </div>
                        <div ng-if="endingReconciliation.unrecorded_bank_expense_details.length" style="margin-top:16px;">
                            <button type="button" class="btn btn-default btn-sm" ng-click="endingReconciliation.showUnrecordedDetail = !endingReconciliation.showUnrecordedDetail">
                                {{endingReconciliation.showUnrecordedDetail ? 'Sembunyikan' : 'Lihat'}} detail mutasi belum tercatat
                            </button>
                            <div ng-if="endingReconciliation.showUnrecordedDetail" style="overflow-x:auto; margin-top:10px;">
                                <div style="display:flex; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                                    <button type="button"
                                            class="btn btn-success btn-sm"
                                            ng-click="confirmSelectedBankMutationsReconciled()"
                                            ng-disabled="confirmingSelectedBankMutations || selectedUnrecordedCount() === 0">
                                        {{confirmingSelectedBankMutations ? 'Memproses...' : 'Confirm terpilih'}}
                                    </button>
                                    <span class="text-muted" style="font-size:12px;">{{selectedUnrecordedCount()}} transaksi dipilih</span>
                                </div>
                                <table class="table table-striped table-bordered" style="min-width:960px; margin-bottom:0;">
                                    <thead>
                                        <tr>
                                            <th style="width:42px;" class="text-center">
                                                <input type="checkbox"
                                                       ng-model="endingReconciliation.selectedUnrecorded"
                                                       ng-change="toggleSelectAllUnrecorded()">
                                            </th>
                                            <th>No</th>
                                            <th>Tanggal</th>
                                            <th>Deskripsi Mutasi</th>
                                            <th>Cabang</th>
                                            <th class="text-right">Amount</th>
                                            <th class="text-right">Saldo Mutasi</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr ng-repeat="row in endingReconciliation.unrecorded_bank_expense_details">
                                            <td class="text-center">
                                                <input type="checkbox" ng-model="row._selected" ng-disabled="row.confirming || !row.id">
                                            </td>
                                            <td>{{$index + 1}}</td>
                                            <td>{{row.transaction_date}}</td>
                                            <td>{{row.description}}</td>
                                            <td>{{row.branch_code || '-'}}</td>
                                            <td class="text-right">{{row.amount | currency:'Rp.'}}</td>
                                            <td class="text-right">{{row.balance | currency:'Rp.'}}</td>
                                            <td>
                                                <button type="button" class="btn btn-success btn-xs" ng-click="$event.stopPropagation(); confirmBankMutationReconciled(row)" ng-disabled="row.confirming || !row.id">
                                                    {{row.confirming ? 'Memproses...' : 'Confirm sudah tercatat'}}
                                                </button>
                                                <div class="text-danger" style="font-size:11px; margin-top:4px;" ng-if="!row.id">ID mutasi kosong</div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div ng-if="endingReconciliation.inventory_adjustment_details.length" style="margin-top:10px;">
                            <button type="button" class="btn btn-default btn-sm" ng-click="endingReconciliation.showInventoryDetail = !endingReconciliation.showInventoryDetail">
                                {{endingReconciliation.showInventoryDetail ? 'Sembunyikan' : 'Lihat'}} detail inventory cash flow
                            </button>
                            <div ng-if="endingReconciliation.showInventoryDetail" style="overflow-x:auto; margin-top:10px;">
                                <table class="table table-striped table-bordered" style="min-width:900px; margin-bottom:0;">
                                    <thead>
                                        <tr>
                                            <th>No</th>
                                            <th>Tanggal</th>
                                            <th>Keterangan</th>
                                            <th>Kategori</th>
                                            <th>Catatan</th>
                                            <th class="text-right">Amount</th>
                                            <th class="text-right">Signed</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr ng-repeat="row in endingReconciliation.inventory_adjustment_details">
                                            <td>{{$index + 1}}</td>
                                            <td>{{row.cash_date}}</td>
                                            <td>{{row.ref_no || '-'}}</td>
                                            <td>{{row.category_name}}</td>
                                            <td>{{row.remarks || '-'}}</td>
                                            <td class="text-right">{{row.amount | currency:'Rp.'}}</td>
                                            <td class="text-right">{{row.signed_amount | currency:'Rp.'}}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div ng-if="endingReconciliation.so_fhr_refund_details.length" style="margin-top:10px;">
                            <button type="button" class="btn btn-default btn-sm" ng-click="endingReconciliation.showSoFhrRefundDetail = !endingReconciliation.showSoFhrRefundDetail">
                                {{endingReconciliation.showSoFhrRefundDetail ? 'Sembunyikan' : 'Lihat'}} detail refund SO-FHR
                            </button>
                            <div ng-if="endingReconciliation.showSoFhrRefundDetail" style="overflow-x:auto; margin-top:10px;">
                                <table class="table table-condensed table-bordered" style="background:#fff; min-width:760px;">
                                    <thead>
                                        <tr>
                                            <th>SO-FHR</th>
                                            <th>Status</th>
                                            <th class="text-right">Refund Sistem</th>
                                            <th class="text-right">Transfer Bank</th>
                                            <th class="text-right">Selisih</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr ng-repeat="row in endingReconciliation.so_fhr_refund_details">
                                            <td>{{row.so_fhr_ref || 'Tidak terdeteksi'}}</td>
                                            <td>{{row.status == 'BELUM_DITRANSFER' ? 'Belum ditransfer' : 'Selisih'}}</td>
                                            <td class="text-right">{{row.system_amount | currency:'Rp.'}}</td>
                                            <td class="text-right">{{row.bank_amount | currency:'Rp.'}}</td>
                                            <td class="text-right">{{row.difference | currency:'Rp.'}}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
	                <div class="cashflow-detail-toolbar">
	                    <div>
	                        <button type="button" class="btn btn-default" ng-click="toggleCashFlowDetail()">
	                            {{cashFlowDetail.visible ? 'Sembunyikan detail cash flow' : 'Lihat detail cash flow'}}
	                        </button>
	                        <button type="button" class="btn btn-warning" ng-if="isSuperAdmin() && cashFlowDetail.visible" ng-click="toggleMassCashFlowEdit()">
	                            {{cashFlowDetail.massEdit ? 'Selesai edit massal' : 'Edit massal'}}
	                        </button>
	                        <span class="text-muted" style="margin-left:10px;" ng-if="cashFlowDetail.loading">Memuat transaksi...</span>
	                        <span class="text-muted" style="margin-left:10px;" ng-if="cashFlowDetail.loaded && !cashFlowDetail.visible">{{input.length}} transaksi siap ditampilkan</span>
	                    </div>
	                    <div ng-if="model.reportMode == 'adjusted'" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
	                        <select class="form-control input-sm"
	                                style="width:220px;"
	                                ng-model="cashFlowDetail.resetCategoryId"
	                                ng-options="cat.id as cat.name for cat in expenseCategories">
	                            <option value="">Pilih kategori</option>
	                        </select>
	                        <button type="button"
	                                class="btn btn-default btn-sm"
	                                ng-click="batchResetAdjustedAmountByCategory()"
	                                ng-disabled="cashFlowDetail.resetSaving || !cashFlowDetail.resetCategoryId">
	                            {{cashFlowDetail.resetSaving ? 'Reset...' : 'Reset amount kategori'}}
	                        </button>
	                    </div>
	                    <input ng-if="cashFlowDetail.visible" type="text" ng-model="qcksearch.query" class="form-control cashflow-search" placeholder="Cari transaksi cash flow">
	                </div>
                <div class="alert alert-danger cashflow-detail-error" ng-if="cashFlowDetail.error">{{cashFlowDetail.error}}</div>
                <div class="cashflow-detail-table" ng-if="cashFlowDetail.visible" style="overflow-x:auto;">
                    <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                        <thead>
                            <tr>
                                <th st-skip-natural="true">No</th>
                                <th st-skip-natural="true">Tanggal</th>
                                <th st-skip-natural="true">Keterangan</th>
                                <th st-skip-natural="true">Kategori</th>
                                <th st-skip-natural="true">Debit</th>
                                <th st-skip-natural="true">Kredit</th>
                                <th st-skip-natural="true">Total</th>
                                <th st-skip-natural="true">Deskripsi</th>
                                <th st-skip-natural="true" ng-if="model.reportMode == 'adjusted'">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr ng-repeat="row in input  | filter:searchCashFlow">
                                <td>{{row.no}}</td>
                                <td width="160px">{{row.cash_date | date:'dd MMM yyyy'}}</td>
                                <td width="190px">{{row.ref_no}}</td>
                                <td class="m-w-200">
                                    <span ng-if="!cashFlowDetail.massEdit && !canEditAdjustedCashFlow(row)">{{row.category_name}}</span>
                                    <select ng-if="cashFlowDetail.massEdit" class="form-control input-sm" ng-model="row.category_id" ng-change="saveMassCashFlowMetadata(row)" ng-options="cat.id as cat.name for cat in cashFlowCategories | filter:{type: row.type}"></select>
                                    <select ng-if="!cashFlowDetail.massEdit && canEditAdjustedCashFlow(row)" class="form-control input-sm" ng-model="row.category_id" ng-options="cat.id as cat.name for cat in expenseCategories"></select>
                                </td>
                                <td class="m-w-200">
                                    <span ng-if="row.type == 'INCOME'"> {{row.amount | currency:"Rp."}} </span>
                                </td>
                                <td class="m-w-200">
                                    <span ng-if="row.type == 'EXPENSE' && !canEditAdjustedCashFlow(row)"> {{row.amount | currency:"Rp."}} </span>
                                    <input ng-if="row.type == 'EXPENSE' && canEditAdjustedCashFlow(row)" class="form-control input-sm text-right" type="number" ng-model="row.amount">
                                </td>
                                <td class="m-w-200">{{row.total | currency:"Rp."}}</td>
                                <td class="m-w-200">
                                    <span ng-if="!cashFlowDetail.massEdit && !canEditAdjustedCashFlow(row)">{{row.remarks}}</span>
                                    <input ng-if="cashFlowDetail.massEdit" class="form-control input-sm" ng-model="row.remarks" ng-blur="saveMassCashFlowMetadata(row)" ng-disabled="row.massEditSaving">
                                    <input ng-if="!cashFlowDetail.massEdit && canEditAdjustedCashFlow(row)" class="form-control input-sm" ng-model="row.remarks">
                                </td>
                                <td class="m-w-200" ng-if="model.reportMode == 'adjusted'">
                                    <button type="button" class="btn btn-success btn-xs" ng-if="canEditAdjustedCashFlow(row)" ng-disabled="row.savingAdjusted" ng-click="saveAdjustedCashFlowItem(row)">Simpan</button>
                                    <button type="button" class="btn btn-warning btn-xs" ng-if="canEditAdjustedCashFlow(row)" ng-click="setCashFlowReportExclusion(row, true)">Tidak masuk adjusted</button>
                                    <button type="button" class="btn btn-danger btn-xs" ng-if="canEditAdjustedCashFlow(row)" ng-click="deleteAdjustedCashFlowItem(row)" ng-disabled="row.deletingAdjusted">
                                        {{row.deletingAdjusted ? 'Menghapus...' : 'Hapus row'}}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
	            </div>
            <div class="col-sm-12" ng-if="option == 1"> LAPORAN <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
	                    <tbody>
                        <tr>
	                            <td>TOTAL OMZET</td>
	                            <td width="160px">{{ gross_omzet | currency:"Rp." }}</td>
	                            <td>&nbsp;</td>
	                            <td></td>
                        </tr>
                        <tr class="info"><td colspan="4"><strong>PENJUALAN PER KANAL (SETELAH DISKON)</strong></td></tr>
                        <tr ng-repeat="row in sales_channels">
                            <td style="padding-left:24px;">{{row.label}}</td>
                            <td width="160px">{{row.amount | currency:"Rp."}}</td>
                            <td>&nbsp;</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td>DISKON</td>
                            <td>&nbsp;</td>
                            <td width="160px">-{{ discount | currency:"Rp." }}</td>
                            <td></td>
                        </tr>
                        <tr>
	                            <td>PB1</td>
	                            <td>&nbsp;</td>
	                            <td width="160px">{{ pb1 | currency:"Rp." }}</td>
	                            <td></td>
	                        </tr>
	                        <tr>
	                            <td>SERVICE CHARGE</td>
	                            <td>&nbsp;</td>
	                            <td width="160px">{{ service_charge | currency:"Rp." }}</td>
	                            <td></td>
	                        </tr>
	                        <tr class="bold">
	                            <td>NETT OMZET</td>
	                            <td width="160px">{{ nett_omzet | currency:"Rp." }}</td>
	                            <td>&nbsp;</td>
	                            <td></td>
	                        </tr>
	                        <tr ng-repeat="row in fee">
	                            <td>{{row.category_name}}
	                            </td>
                            <td> -{{row.amount |currency:"Rp."}}
                            </td>
                            <td width="160px"></td>
                            <td></td>
                        </tr>
                        <tr ng-repeat="row in expense">
                            <td>{{row.category_name}}
                            </td>
                            <td> &nbsp; </td>
                            <td width="160px"> {{row.amount |currency:"Rp."}}</td>
                            <td> {{row.percentage * 100| number :1 }}%</td>
                        </tr>
                        <tr class="bold">
                            <td>TOTAL </td>
                            <td>
                                {{total_income |currency:"Rp."}}
                            </td>
                            <td width="160px"> {{total_expense |currency:"Rp."}}</td>
                            <td></td>
                        </tr>
                        <tr class="bold">
                            <td>PROFIT </td>
                            <td>
                                {{profit |currency:"Rp."}}
                            </td>
                            <td></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-12" ng-if="option == 2">
                <div style="border:1px solid #e2e8f0; border-radius:8px; padding:14px; margin-bottom:16px; background:#f8fafc;">
                    <div style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap;">
                        <div>
                            <label style="display:block; margin-bottom:5px;">Tanggal Mulai</label>
                            <p class="input-group" style="width:190px; margin:0;">
                                <input type="text" class="form-control" datepicker-popup="yyyy-MM-dd" ng-model="salesDetail.dateStart" is-open="salesDetailDatepicker.start" close-text="Tutup" show-button-bar="false">
                                <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openSalesDetailDate($event, 'start')"><i class="glyphicon glyphicon-calendar"></i></button></span>
                            </p>
                        </div>
                        <div>
                            <label style="display:block; margin-bottom:5px;">Tanggal Akhir</label>
                            <p class="input-group" style="width:190px; margin:0;">
                                <input type="text" class="form-control" datepicker-popup="yyyy-MM-dd" ng-model="salesDetail.dateEnd" is-open="salesDetailDatepicker.end" close-text="Tutup" show-button-bar="false">
                                <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openSalesDetailDate($event, 'end')"><i class="glyphicon glyphicon-calendar"></i></button></span>
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary" ng-click="applySalesDetailFilter()" ng-disabled="transactionLoading">Tampilkan</button>
                    </div>
                </div>
                <div class="m-b-md" style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                    <input style="width:320px; max-width:100%;" type="text" ng-model="qcksearch.transaction" class="form-control" placeholder="Cari nota atau payment di halaman ini">
                    <span class="text-muted">{{salesDetail.total}} transaksi sales</span>
                </div>
                <div class="alert alert-danger" ng-if="transactionError">{{transactionError}}</div>
                <div class="text-muted" ng-if="transactionLoading" style="padding:24px; text-align:center;">Memuat detail transaksi...</div>
                <div style="overflow-x:auto;" ng-if="!transactionLoading">
                    <table class="table table-striped table-bordered custom-table" style="min-width:1400px;">
                        <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>No. Referensi</th>
                            <th>Payment</th>
                            <th class="text-right">Omzet Sebelum Diskon</th>
                            <th class="text-right">Diskon</th>
                            <th class="text-right">PB1</th>
                            <th class="text-right">Service Charge</th>
                            <th class="text-right">Total Bill</th>
                            <th>Keterangan</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr ng-repeat="row in transactions | filter:qcksearch.transaction">
                            <td>{{((salesDetail.page - 1) * salesDetail.pageSize) + $index + 1}}</td>
                            <td>{{row.cash_date | date:'dd MMM yyyy'}}</td>
                            <td>{{row.ref_no || '-'}}</td>
                            <td>{{row.payment_name || '-'}}</td>
                            <td class="text-right">{{row.sub_amount | currency:'Rp.'}}</td>
                            <td class="text-right">{{row.discount | currency:'Rp.'}}</td>
                            <td class="text-right">{{row.tax | currency:'Rp.'}}</td>
                            <td class="text-right">{{row.service_charge | currency:'Rp.'}}</td>
                            <td class="text-right"><strong>{{row.amount | currency:'Rp.'}}</strong></td>
                            <td>{{row.remarks || '-'}}</td>
                        </tr>
                        <tr ng-if="!transactions.length">
                            <td colspan="10" class="text-center text-muted" style="padding:24px;">Tidak ada transaksi sales pada rentang tanggal ini.</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
                <div ng-if="!transactionLoading && salesDetail.totalPages > 1" style="display:flex; justify-content:flex-end; align-items:center; gap:10px; margin-top:12px;">
                    <button type="button" class="btn btn-default" ng-click="changeSalesDetailPage(salesDetail.page - 1)" ng-disabled="salesDetail.page <= 1">Sebelumnya</button>
                    <strong>Halaman {{salesDetail.page}} dari {{salesDetail.totalPages}}</strong>
                    <button type="button" class="btn btn-default" ng-click="changeSalesDetailPage(salesDetail.page + 1)" ng-disabled="salesDetail.page >= salesDetail.totalPages">Berikutnya</button>
                </div>
            </div>
            <div class="col-sm-12" ng-if="option == 3">
                <div class="alert alert-danger" ng-if="pettyCash.error">{{pettyCash.error}}</div>
                <div class="text-muted" ng-if="pettyCash.loading" style="padding:24px; text-align:center;">Memuat data petty cash...</div>
                <div ng-if="!pettyCash.loading">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; margin-bottom:16px;">
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Total Transaksi Cash</div>
                            <div style="font-size:22px; font-weight:800;">{{pettyCash.summary.total_cash_transaction | currency:'Rp.'}}</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Total Expense Cash</div>
                            <div style="font-size:22px; font-weight:800;">{{pettyCash.summary.total_expense_cash | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">{{pettyCash.summary.expense_rows || 0}} transaksi expense cash</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Cashflow Petty Cash</div>
                            <div style="font-size:22px; font-weight:800;">{{pettyCash.summary.net_cash_flow | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">Cash masuk - expense - kas disetor + kas ditambah</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo Kas Terakhir</div>
                            <div style="font-size:22px; font-weight:800;">{{pettyCash.summary.last_cash_end | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">{{pettyCash.summary.last_cash_end_date || 'Belum ada laporan'}}</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Saldo Menurut Cashflow</div>
                            <div style="font-size:22px; font-weight:800;">{{pettyCash.summary.calculated_cash_end | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">Kas awal + penyesuaian + cash - expense - kas diambil + kas ditambah</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Penyesuaian Kas Awal</div>
                            <div style="font-size:22px; font-weight:800;" ng-style="{'color': Math.abs(pettyCash.summary.cash_beginning_adjustment || 0) < 1 ? '#111827' : '#b45309'}">{{pettyCash.summary.cash_beginning_adjustment | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">Perubahan kas awal vs saldo hari sebelumnya</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff7ed;" ng-style="{'background': Math.abs(pettyCash.summary.cash_difference || 0) < 1 ? '#f0fdf4' : '#fff7ed'}">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Selisih Saldo Kas</div>
                            <div style="font-size:22px; font-weight:800;" ng-style="{'color': Math.abs(pettyCash.summary.cash_difference || 0) < 1 ? '#15803d' : '#b91c1c'}">{{pettyCash.summary.cash_difference | currency:'Rp.'}}</div>
                            <div class="text-muted" style="font-size:12px;">Saldo kas terakhir - saldo menurut cashflow</div>
                        </div>
                    </div>
                    <div class="m-b-md">
                        <button type="button" class="btn btn-primary download-btn" ng-click="downloadPettyCashFlow()"><i class="glyphicon glyphicon-download-alt"></i> Download Petty Cash XLSX</button>
                        <div ng-if="model.reportMode == 'adjusted'" style="display:inline-flex; gap:8px; align-items:center; margin-left:12px; flex-wrap:wrap;">
                            <select class="form-control input-sm"
                                    style="width:220px;"
                                    ng-model="pettyCash.batchCategoryId"
                                    ng-options="cat.id as cat.name for cat in expenseCategories">
                                <option value="">Batch pilih kategori</option>
                            </select>
                            <button type="button"
                                    class="btn btn-warning btn-sm"
                                    ng-click="batchSetPettyCashCategoryAdjusted(true)"
                                    ng-disabled="pettyCash.batchSaving || !pettyCash.batchCategoryId">
                                {{pettyCash.batchSaving ? 'Memproses...' : 'Keluarkan kategori dari Adjusted'}}
                            </button>
                            <button type="button"
                                    class="btn btn-default btn-sm"
                                    ng-click="batchSetPettyCashCategoryAdjusted(false)"
                                    ng-disabled="pettyCash.batchSaving || !pettyCash.batchCategoryId">
                                Masukkan kembali kategori
                            </button>
                        </div>
                    </div>
                    <table class="table table-striped table-bordered custom-table" width="100%">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Tanggal</th>
                                <th class="text-right">Total Transaksi Cash</th>
                                <th class="text-right">Total Expense Cash</th>
                                <th class="text-right">Kas Ditambah dari Bank</th>
                                <th class="text-right">Kas Disetor/Diambil ke Bank</th>
                                <th class="text-right">Penyesuaian Kas Awal</th>
                                <th class="text-right">Cashflow Petty Cash</th>
                                <th class="text-right">Saldo Kas</th>
                                <th class="text-right">Saldo Kas Tercatat</th>
                                <th>Deskripsi</th>
                                <th class="text-right">Jumlah Transaksi Expense</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr ng-repeat-start="row in pettyCash.daily">
                                <td>
                                    <button type="button" class="btn btn-link btn-xs" ng-click="togglePettyCashDailyDetail(row)" style="padding:0; margin-right:6px;">
                                        {{row.showDetails ? '▾' : '▸'}}
                                    </button>
                                    {{$index + 1}}
                                </td>
                                <td>
                                    {{row.cash_date | date:'dd MMM yyyy'}}
                                    <div class="text-muted" ng-if="$index == 0" style="font-size:11px;">Kas awal: {{row.cash_beginning | currency:'Rp.'}}</div>
                                </td>
                                <td class="text-right">{{row.total_cash_transaction | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.total_expense_cash | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.cash_put | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.cash_taken | currency:'Rp.'}}</td>
                                <td class="text-right" ng-style="{'color': Math.abs(row.cash_beginning_adjustment || 0) < 1 ? '#111827' : '#b45309'}">{{row.cash_beginning_adjustment | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.net_cash_flow | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.running_cash_balance | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.cash_end_actual | currency:'Rp.'}}</td>
                                <td>
                                    <div ng-if="row.cash_put > 0">Kas ditambah dari bank<span ng-if="row.cash_put_by"> oleh {{row.cash_put_by}}</span></div>
                                    <div ng-if="row.cash_taken > 0">Kas disetor/diambil ke bank<span ng-if="row.cash_taken_by"> oleh {{row.cash_taken_by}}</span></div>
                                    <div ng-if="row.cash_beginning_adjustment != 0">Penyesuaian kas awal: {{row.cash_beginning_adjustment | currency:'Rp.'}}</div>
                                    <span ng-if="!(row.cash_put > 0) && !(row.cash_taken > 0) && row.cash_beginning_adjustment == 0" class="text-muted">-</span>
                                </td>
                                <td class="text-right">{{row.expense_rows}}</td>
                            </tr>
                            <tr ng-repeat-end ng-if="row.showDetails">
                                <td colspan="12" style="padding:0 14px 14px 42px; background:#fafafa;">
                                    <div class="text-muted" ng-if="row.detail_loading" style="padding:12px;">Memuat detail transaksi...</div>
                                    <div ng-if="!row.detail_loading" style="overflow-x:auto; margin-top:10px;">
                                        <table class="table table-striped table-bordered custom-table" style="min-width:900px; margin-bottom:0;">
                                            <thead>
                                                <tr>
                                                    <th>No</th>
                                                    <th>Keterangan</th>
                                                    <th>Kategori</th>
                                                    <th>Catatan</th>
                                                    <th class="text-right">Amount</th>
                                                    <th>Status Laporan</th>
                                                    <th ng-if="model.reportMode == 'adjusted'">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr ng-repeat="detail in row.details">
                                                    <td>{{$index + 1}}</td>
                                                    <td>{{detail.ref_no || '-'}}</td>
                                                    <td>
                                                        <span ng-if="model.reportMode != 'adjusted'">{{detail.category_name || '-'}}</span>
                                                        <select ng-if="model.reportMode == 'adjusted'"
                                                                class="form-control input-sm"
                                                                ng-model="detail.category_id"
                                                                ng-options="cat.id as cat.name for cat in expenseCategories">
                                                        </select>
                                                    </td>
                                                    <td>{{detail.remarks || '-'}}</td>
                                                    <td class="text-right">{{detail.amount | currency:'Rp.'}}</td>
                                                    <td>
                                                        <span class="label" ng-class="detail.exclude_from_cashflow_profit == 1 ? 'label-warning' : 'label-success'">
                                                            {{detail.exclude_from_cashflow_profit == 1 ? 'Dikeluarkan dari adjusted' : 'Masuk adjusted'}}
                                                        </span>
                                                    </td>
                                                    <td ng-if="model.reportMode == 'adjusted'">
                                                        <button type="button"
                                                                class="btn btn-primary btn-xs"
                                                                ng-click="savePettyCashAdjustedCategory(detail, row)"
                                                                ng-disabled="detail.savingAdjusted || !detail.category_id">
                                                            {{detail.savingAdjusted ? 'Menyimpan...' : 'Simpan kategori'}}
                                                        </button>
                                                        <button type="button" class="btn btn-warning btn-xs" ng-if="detail.exclude_from_cashflow_profit != 1" ng-click="setPettyCashReportExclusion(detail, row, true)">
                                                            Keluarkan dari Adjusted
                                                        </button>
                                                        <button type="button" class="btn btn-success btn-xs" ng-if="detail.exclude_from_cashflow_profit == 1" ng-click="setPettyCashReportExclusion(detail, row, false)">
                                                            Masukkan ke Adjusted
                                                        </button>
                                                    </td>
                                                </tr>
                                                <tr ng-if="!row.details.length">
                                                    <td ng-attr-colspan="{{model.reportMode == 'adjusted' ? 7 : 6}}" class="text-center text-muted" style="padding:14px;">Tidak ada detail expense cash untuk tanggal ini.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                            <tr ng-if="!pettyCash.daily.length">
                                <td colspan="12" class="text-center text-muted" style="padding:24px;">Tidak ada data petty cash pada bulan ini.</td>
                            </tr>
                            <tr ng-if="pettyCash.daily.length" class="bold">
                                <td colspan="2">TOTAL</td>
                                <td class="text-right">{{pettyCash.summary.total_cash_transaction | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.total_expense_cash | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.cash_put | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.cash_taken | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.cash_beginning_adjustment | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.net_cash_flow | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.calculated_cash_end | currency:'Rp.'}}</td>
                                <td class="text-right">{{pettyCash.summary.last_cash_end | currency:'Rp.'}}</td>
                                <td></td>
                                <td class="text-right">{{pettyCash.summary.expense_rows}}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-sm-12" ng-if="option == 4">
                <div class="alert alert-danger" ng-if="commissionFee.error">{{commissionFee.error}}</div>
                <div class="text-muted" ng-if="commissionFee.loading" style="padding:24px; text-align:center;">Memuat detail fee komisi...</div>
                <div ng-if="!commissionFee.loading">
                    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; margin-bottom:16px;">
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Total Fee Komisi</div>
                            <div style="font-size:22px; font-weight:800;">{{commissionFee.summary.total_fee | currency:'Rp.'}}</div>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px; background:#fff;">
                            <div class="text-muted" style="font-size:11px; text-transform:uppercase; letter-spacing:.04em;">Jumlah Transaksi</div>
                            <div style="font-size:22px; font-weight:800;">{{commissionFee.summary.total_rows || 0}}</div>
                        </div>
                    </div>
                    <div class="m-b-md">
                        <button type="button" class="btn btn-primary download-btn" ng-click="downloadCommissionFeeDetail()"><i class="glyphicon glyphicon-download-alt"></i> Download Fee Komisi XLSX</button>
                    </div>
                    <h4>Ringkasan per Kategori / Payment</h4>
                    <table class="table table-striped table-bordered custom-table" width="100%">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kategori Fee</th>
                                <th>Payment</th>
                                <th class="text-right">Total Fee</th>
                                <th class="text-right">Jumlah Transaksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr ng-repeat="row in commissionFee.byCategory">
                                <td>{{$index + 1}}</td>
                                <td>{{row.category_name}}</td>
                                <td>{{row.payment_name}}</td>
                                <td class="text-right">{{row.amount | currency:'Rp.'}}</td>
                                <td class="text-right">{{row.total_rows}}</td>
                            </tr>
                            <tr ng-if="!commissionFee.byCategory.length">
                                <td colspan="5" class="text-center text-muted" style="padding:24px;">Tidak ada fee komisi pada bulan ini.</td>
                            </tr>
                        </tbody>
                    </table>
                    <h4>Detail Fee Komisi</h4>
                    <div style="overflow-x:auto;">
                        <table class="table table-striped table-bordered custom-table" style="min-width:1000px;">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th>Keterangan</th>
                                    <th>Kategori Fee</th>
                                    <th>Payment</th>
                                    <th>Catatan</th>
                                    <th class="text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr ng-repeat="row in commissionFee.details">
                                    <td>{{$index + 1}}</td>
                                    <td>{{row.cash_date | date:'dd MMM yyyy'}}</td>
                                    <td>{{row.ref_no || '-'}}</td>
                                    <td>{{row.category_name}}</td>
                                    <td>{{row.payment_name}}</td>
                                    <td>{{row.remarks || '-'}}</td>
                                    <td class="text-right">{{row.amount | currency:'Rp.'}}</td>
                                </tr>
                                <tr ng-if="!commissionFee.details.length">
                                    <td colspan="7" class="text-center text-muted" style="padding:24px;">Tidak ada detail fee komisi pada bulan ini.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
