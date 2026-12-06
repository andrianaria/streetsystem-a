<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%;margin: 0px 0px 0px 5px;">
    <?php
    echo_err();
    echo_res();
    ?>
    <style>
        .royalty-filter-panel { background:#f7f9fc; border:1px solid #dfe6ef; border-radius:8px; padding:16px; }
        .royalty-section-title { color:#243247; font-size:14px; font-weight:700; margin:0 0 12px; }
        .royalty-section-title small { color:#7b8798; font-size:11px; font-weight:400; margin-left:8px; }
        .royalty-filter-grid { display:grid; grid-template-columns:minmax(170px,1fr) minmax(190px,1fr) minmax(220px,1.25fr) minmax(190px,1fr) minmax(140px,.75fr); gap:12px; align-items:end; }
        .royalty-filter-field label { display:block; color:#697586; font-size:11px; font-weight:600; letter-spacing:.02em; margin-bottom:6px; }
        .royalty-filter-field .form-control { width:100%; height:35px; }
        .royalty-summary { margin-top:16px; }
        .royalty-summary-grid { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px; }
        .royalty-kpi { background:#fff; border:1px solid #dfe6ef; border-radius:8px; padding:14px 16px; min-height:72px; }
        .royalty-kpi .label { display:block; color:#697586; font-size:11px; font-weight:600; letter-spacing:.02em; text-transform:uppercase; }
        .royalty-kpi .value { color:#1f2937; font-size:18px; font-weight:700; margin-top:5px; }
        .badge-paid { background:#16a34a; }
        .badge-unpaid { background:#f59e0b; }
        .badge { display:inline-block; padding:4px 8px; border-radius:999px; color:#fff; font-weight:700; font-size:11px; }
        .cell-actions { white-space:nowrap; }
        .cell-actions .btn { margin-right:6px; }
        .muted { color:#6b7280; }
        .col-operating { min-width:180px; }
        .col-outlet { min-width:220px; }
        .col-action { min-width:260px; }
        .col-money { min-width:140px; }
        .invoice-type-pill { display:inline-block; padding:4px 8px; border-radius:6px; background:#eef2ff; color:#3730a3; font-weight:700; font-size:11px; }
        @media(max-width:1000px){.royalty-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr));}.royalty-summary-grid{grid-template-columns:1fr 1fr;}}
        @media(max-width:600px){.royalty-filter-grid,.royalty-summary-grid{grid-template-columns:1fr;}}
    </style>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Invoice Fee</h1>
        </div>

        <div class="panel-body">
            <div class="col-sm-12 m-b-md">
                <div class="royalty-filter-panel">
                    <div class="royalty-section-title">Filter Data <small>Pilih tipe, periode, dan data yang ingin ditampilkan</small></div>
                    <div class="royalty-filter-grid">
                        <div class="royalty-filter-field">
                            <label>Tipe Invoice</label>
                            <select class="form-control" ng-model="model.invoiceType" ng-options="x.id as x.name for x in invoiceTypeList" ng-change="changeInvoiceType()"></select>
                        </div>
                        <div class="royalty-filter-field">
                            <label>Periode</label>
                            <div class="input-group">
                                <input type="text" class="form-control" datepicker-popup="yyyy-MM" ng-model="model.period" is-open="datepicker.openedModel" datepicker-options="{{dateOptions1}}" ng-required="true" close-text="Close" show-button-bar="false" required="" datepicker-mode="'month'" ng-change="reload()">
                                <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openModelStartDate($event)" aria-label="Pilih periode"><i class="glyphicon glyphicon-calendar"></i></button></span>
                            </div>
                        </div>
                        <div class="royalty-filter-field" ng-if="model.invoiceType == 'ROYALTY' || model.invoiceType == 'ALL'">
                            <label>Cari Outlet</label>
                            <input type="text" ng-model="qcksearch.query" class="form-control" placeholder="Nama outlet...">
                        </div>
                        <div class="royalty-filter-field" ng-if="model.invoiceType == 'MANAGEMENT_FEE' || model.invoiceType == 'ALL'">
                            <label>Outlet Management Fee</label>
                            <select class="form-control" ng-model="model.managementOutlet" ng-change="reloadManagementFee()">
                                <option value="">Semua Outlet</option><option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
                            </select>
                        </div>
                        <div class="royalty-filter-field" ng-if="model.invoiceType == 'MANAGEMENT_FEE' || model.invoiceType == 'ALL'">
                            <label>Status</label>
                            <select class="form-control" ng-model="model.managementStatus" ng-options="x.id as x.name for x in statusList" ng-change="reloadManagementFee()"></select>
                        </div>
                    </div>
                </div>
                <div class="royalty-summary" ng-if="model.invoiceType == 'ROYALTY' || model.invoiceType == 'MANAGEMENT_FEE' || model.invoiceType == 'ALL'">
                    <div class="royalty-section-title">Ringkasan Periode <small>Periode {{model.period | date:'MMMM yyyy'}}</small></div>
                    <div class="royalty-summary-grid">
                        <div class="royalty-kpi" ng-if="model.invoiceType == 'ROYALTY' || model.invoiceType == 'ALL'"><span class="label">Total Royalty</span><span class="value">{{totals.royalty | currency:"Rp."}}</span></div>
                        <div class="royalty-kpi" ng-if="model.invoiceType == 'MANAGEMENT_FEE' || model.invoiceType == 'ALL'"><span class="label">Total Management Fee</span><span class="value">{{totals.management_fee | currency:"Rp."}}</span></div>
                        <div class="royalty-kpi" ng-if="model.invoiceType == 'ROYALTY' || model.invoiceType == 'ALL'"><span class="label">Total Nett Omzet</span><span class="value">{{totals.nett_omzet | currency:"Rp."}}</span></div>
                    </div>
                </div>
            </div>

            <div class="col-sm-12" ng-if="loading">
                <div class="text-muted" style="padding:18px; text-align:center;">Memuat invoice fee...</div>
            </div>

            <div class="col-sm-12" ng-if="!loading && (model.invoiceType == 'ROYALTY' || model.invoiceType == 'ALL')">
                <h4 ng-if="model.invoiceType == 'ALL'" style="margin:4px 0 12px;">Royalty</h4>
                <div class="table-responsive">
                <table class="table table-striped table-bordered custom-table md-padding" width="100%">
                    <thead>
                    <tr>
                        <th>No</th>
                        <th style="width:130px;">Tipe</th>
                        <th class="col-outlet">Outlet</th>
                        <th class="col-operating">Operating</th>
                        <th style="width:110px; text-align:center;">Disc 50%</th>
                        <th class="col-money">Gross</th>
                        <th class="col-money">PB1</th>
                        <th class="col-money">SC</th>
                        <th class="col-money">Fee</th>
                        <th class="col-money">Nett</th>
                        <th class="col-money">Royalty</th>
                        <th style="width:90px; text-align:center;">Status</th>
                        <th class="col-action">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="row in rows | filter:quickSearch">
                        <td>{{$index + 1}}</td>
                        <td><span class="invoice-type-pill">Royalty</span></td>
                        <td>
                            <div style="font-weight:700">{{row.outlet_name}}</div>
                            <div class="muted" style="font-size:11px" ng-if="row.opening_date">Opening: {{row.opening_date}}</div>
                        </td>
                        <td class="muted">{{row.operating_label}}</td>
                        <td style="text-align:center">
                            <input type="checkbox"
                                   ng-model="row.discount50"
                                   ng-change="recalcRow(row)"
                            >
                        </td>
                        <td>{{row.gross_omzet | currency:"Rp."}}</td>
                        <td>{{row.pb1 | currency:"Rp."}}</td>
                        <td>{{row.service_charge | currency:"Rp."}}</td>
                        <td>{{row.commission_fee | currency:"Rp."}}</td>
                        <td>{{row.nett_omzet | currency:"Rp."}}</td>
                        <td>{{row.royalty_final | currency:"Rp."}}</td>
                        <td style="text-align:center">
                            <span class="badge badge-paid" ng-if="row.royalty_final <= 0">FREE</span>
                            <span class="badge badge-paid" ng-if="row.royalty_final > 0 && row.invoice_status == 'PAID'">PAID</span>
                            <span class="badge badge-unpaid" ng-if="row.royalty_final > 0 && row.invoice_status != 'PAID'">UNPAID</span>
                        </td>
                        <td class="cell-actions">
                            <button class="btn btn-sm btn-default"
                                    ng-click="tarikPosMonth(row)"
                                    ng-disabled="row._posLoading"
                                    title="Tarik data POS 1 bulan">
                                <i class="glyphicon glyphicon-refresh" style="font-size:16px; vertical-align:middle"></i>
                                <span style="margin-left:6px">Tarik POS</span>
                            </button>
                            <button class="btn btn-sm btn-primary download-btn"
                                    ng-click="downloadInvoice(row)"
                                    title="Download invoice PDF">
                                <i class="glyphicon glyphicon-download-alt"></i>
                                <span>Download PDF</span>
                            </button>
                            <button class="btn btn-sm btn-success"
                                    ng-if="row.royalty_final > 0 && row.invoice_status != 'PAID'"
                                    ng-click="markPaid(row)"
                                    title="Mark invoice as paid">
                                <i class="glyphicon glyphicon-ok" style="font-size:16px; vertical-align:middle"></i>
                                <span style="margin-left:6px">Mark Paid</span>
                            </button>
                            <span class="text-muted" style="margin-left:6px" ng-if="row._posLoading">Running...</span>
                            <span class="muted" style="margin-left:10px; font-size:11px" ng-if="row.invoice_status == 'PAID' && row.paid_at">
                                Paid at: {{row.paid_at}}
                            </span>
                        </td>
                    </tr>
                    </tbody>
                    <tfoot>
                    <tr class="bold">
                        <td colspan="3">TOTAL</td>
                        <td></td>
                        <td></td>
                        <td>{{totals.gross_omzet | currency:"Rp."}}</td>
                        <td>{{totals.pb1 | currency:"Rp."}}</td>
                        <td>{{totals.service_charge | currency:"Rp."}}</td>
                        <td>{{totals.commission_fee | currency:"Rp."}}</td>
                        <td>{{totals.nett_omzet | currency:"Rp."}}</td>
                        <td>{{totals.royalty | currency:"Rp."}}</td>
                        <td></td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>
                </div>
            </div>

            <div class="col-sm-12" ng-if="!loading && (model.invoiceType == 'MANAGEMENT_FEE' || model.invoiceType == 'ALL')" style="margin-top:18px;">
                <h4 ng-if="model.invoiceType == 'ALL'" style="margin:4px 0 12px;">Management Fee</h4>
                <div style="overflow-x:auto;">
                    <table class="table table-striped table-bordered custom-table" style="min-width:1100px;">
                        <thead>
                        <tr>
                            <th>No</th>
                            <th style="width:150px;">Tipe</th>
                            <th>Invoice</th>
                            <th>Tanggal</th>
                            <th>Outlet</th>
                            <th>Ref</th>
                            <th class="text-right">Basis</th>
                            <th class="text-right">%</th>
                            <th class="text-right">Amount</th>
                            <th>Status</th>
                            <th>Paid At</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr ng-repeat="row in managementFeeRows">
                            <td>{{$index + 1}}</td>
                            <td><span class="invoice-type-pill">Management Fee</span></td>
                            <td>{{row.invoice_no}}</td>
                            <td>{{row.invoice_date}}</td>
                            <td>{{row.outlet_name}}</td>
                            <td>{{row.ref_no}}</td>
                            <td class="text-right">{{row.basis_amount | currency:"Rp."}}</td>
                            <td class="text-right">{{row.percentage}}%</td>
                            <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                            <td>
                                <span class="label label-success" ng-if="row.status == 'PAID'">PAID</span>
                                <span class="label label-warning" ng-if="row.status != 'PAID'">UNPAID</span>
                            </td>
                            <td>{{row.paid_at || '-'}}</td>
                            <td>
                                <button class="btn btn-xs btn-primary" ng-click="downloadManagementFeeInvoice(row)">
                                    Download
                                </button>
                                <button class="btn btn-xs btn-success"
                                        ng-if="row.status != 'PAID'"
                                        ng-click="markManagementFeePaid(row)"
                                        ng-disabled="row._saving">
                                    {{row._saving ? 'Menyimpan...' : 'Mark Paid'}}
                                </button>
                            </td>
                        </tr>
                        <tr ng-if="!managementFeeRows.length">
                            <td colspan="12" class="text-center text-muted">Belum ada invoice management fee untuk filter ini.</td>
                        </tr>
                        </tbody>
                        <tfoot ng-if="managementFeeRows.length">
                        <tr class="bold">
                            <td colspan="8">TOTAL</td>
                            <td class="text-right">{{totals.management_fee | currency:"Rp."}}</td>
                            <td colspan="3"></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
