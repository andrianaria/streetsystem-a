<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%; margin:0 0 0 5px;">
    <style>
        .perf-toolbar { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin-bottom:14px; }
        .perf-tabs { display:flex; gap:8px; margin:12px 0 16px; }
        .perf-tabs .btn { border-radius:6px; }
        .perf-card { border:1px solid #dbe3ef; border-radius:8px; padding:14px; background:#fff; margin-bottom:14px; }
        .perf-kpi-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px,1fr)); gap:10px; }
        .perf-kpi { border:1px solid #e5e7eb; border-radius:8px; padding:12px; background:#f8fafc; }
        .perf-kpi .label { color:#6b7280; display:block; font-size:11px; font-weight:700; text-transform:uppercase; }
        .perf-kpi .value { display:block; font-size:18px; font-weight:700; margin-top:4px; color:#111827; }
        .perf-section-title { font-weight:700; margin:8px 0 10px; }
    </style>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Performance Report</h1>
        </div>
        <div class="panel-body">
            <div class="perf-toolbar">
                <div style="min-width:260px;">
                    <label>Outlet</label>
                    <select class="form-control" ng-model="model.outlet" ng-change="changeOutlet()">
                        <option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
                    </select>
                </div>
                <div style="min-width:190px;">
                    <label>Periode</label>
                    <p class="input-group" style="margin-bottom:0;">
                        <input type="text"
                               class="form-control"
                               datepicker-popup="yyyy-MM"
                               ng-model="model.period"
                               is-open="datepicker.opened"
                               datepicker-options="{{dateOptions}}"
                               show-button-bar="false"
                               datepicker-mode="'month'"
                               ng-change="changePeriod()">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" ng-click="openMonth($event)">
                                <i class="glyphicon glyphicon-calendar"></i>
                            </button>
                        </span>
                    </p>
                </div>
                <div style="min-width:170px;">
                    <label>Versi Data</label>
                    <select class="form-control" ng-model="model.mode" ng-change="changeMode()">
                        <option value="adjusted">Adjusted</option>
                        <option value="original">Laporan Asli</option>
                    </select>
                </div>
                <button class="btn btn-primary" ng-click="generateSnapshot()" ng-disabled="loading">
                    {{loading ? 'Generate...' : 'Generate Snapshot'}}
                </button>
                <button class="btn btn-success" ng-click="finalizeSnapshot()" ng-if="canManage && snapshot && snapshot.status != 'FINAL'">
                    Finalize
                </button>
            </div>

            <div class="perf-tabs">
                <button class="btn" ng-class="{'btn-primary': tab == 'snapshot', 'btn-default': tab != 'snapshot'}" ng-click="changeTab('snapshot')">Highlight</button>
                <button class="btn" ng-class="{'btn-primary': tab == 'allocation', 'btn-default': tab != 'allocation'}" ng-click="changeTab('allocation')">Reserve & Investasi</button>
                <button class="btn" ng-class="{'btn-primary': tab == 'details', 'btn-default': tab != 'details'}" ng-click="changeTab('details')">Rekonsiliasi Detail</button>
                <button class="btn btn-success download-btn" ng-click="downloadHighlight()" ng-disabled="!generated || loading"><span class="glyphicon glyphicon-download-alt"></span> Download Highlight XLSX</button>
            </div>

            <div>
                <div class="perf-card" ng-if="tab == 'snapshot'">
                    <div class="row">
                        <div class="col-sm-2">
                            <label>Google Rating</label>
                            <input class="form-control" type="number" step="0.01" ng-model="snapshotInput.google_rating">
                        </div>
                        <div class="col-sm-2">
                            <label>Jumlah Review</label>
                            <input class="form-control" type="number" ng-model="snapshotInput.google_review_count">
                        </div>
                        <div class="col-sm-2">
                            <label>Selisih Rating</label>
                            <input class="form-control" type="number" step="0.01" ng-model="snapshotInput.google_rating_delta">
                        </div>
                        <div class="col-sm-6">
                            <label>Catatan Snapshot</label>
                            <input class="form-control" ng-model="snapshotInput.notes" placeholder="Catatan umum bulan ini">
                        </div>
                    </div>
                    <div class="row" style="margin-top:12px;">
                        <div class="col-sm-12">
                            <label style="font-weight:normal; margin-bottom:0;">
                                <input type="checkbox" ng-model="snapshotInput.disable_pb1_for_period">
                                PB1 tidak dikurangkan untuk periode ini
                            </label>
                            <div class="text-muted" style="font-size:12px; margin-top:4px;">
                                Gunakan untuk bulan yang hanya memakai Service Charge. Jika tidak dicentang, snapshot mengikuti setting outlet.
                            </div>
                        </div>
                    </div>
                    <div class="row" style="margin-top:12px;">
                        <div class="col-sm-4">
                            <label>Pengembalian Investasi Periode Ini</label>
                            <input class="form-control" type="number" min="0" step="0.01" ng-model="snapshotInput.investment_return_amount">
                        </div>
                        <div class="col-sm-8">
                            <div class="text-muted" style="font-size:12px; margin-top:25px;">
                                Setelah finalize, nominal ini masuk ke laporan pengembalian investasi. Sisa profit otomatis menjadi reserve cash.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="perf-card" ng-if="tab == 'snapshot'">
                    <div class="perf-section-title">CALK Manual</div>
                    <div class="row">
                        <div class="col-sm-4">
                            <input class="form-control" ng-model="manualItem.label" placeholder="Contoh: Kekurangan transfer pusat / Birthday / AYCE">
                        </div>
                        <div class="col-sm-3">
                            <input class="form-control" type="number" ng-model="manualItem.amount" placeholder="Nominal">
                        </div>
                        <div class="col-sm-4">
                            <input class="form-control" ng-model="manualItem.notes" placeholder="Catatan">
                        </div>
                        <div class="col-sm-1">
                            <button class="btn btn-default" ng-click="addManualCalc()">Tambah</button>
                        </div>
                    </div>
                    <table class="table table-condensed table-striped" style="margin-top:10px;" ng-if="snapshotInput.manual_calc.length">
                        <thead><tr><th>Keterangan</th><th class="text-right">Nominal</th><th>Catatan</th><th></th></tr></thead>
                        <tbody>
                        <tr ng-repeat="row in snapshotInput.manual_calc">
                            <td>{{row.label}}</td>
                            <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                            <td>{{row.notes}}</td>
                            <td><button class="btn btn-xs btn-danger" ng-click="removeManualCalc($index)">Hapus</button></td>
                        </tr>
                        </tbody>
                    </table>
                </div>

                <div class="perf-card" ng-if="tab == 'snapshot' && generated && generated.metrics">
                    <div class="perf-section-title">Ringkasan Angka</div>
                    <table class="table table-striped table-bordered" style="margin-bottom:0;">
                        <thead><tr><th>Komponen</th><th class="text-right">Nominal</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        <tr><td>Gross Omzet</td><td class="text-right">{{generated.metrics.gross_omzet | currency:"Rp."}}</td><td></td></tr>
                        <tr class="info"><th colspan="3">Penjualan per Kanal</th></tr>
                        <tr ng-repeat="channel in generated.metrics.sales_channels">
                            <td style="padding-left:24px;">{{channel.label}}</td>
                            <td class="text-right">{{channel.amount | currency:"Rp."}}</td>
                            <td></td>
                        </tr>
                        <tr><td>PB1</td><td class="text-right">{{generated.metrics.pb1 | currency:"Rp."}}</td><td>Yang dikurangkan: {{generated.metrics.pb1_deducted_from_profit | currency:"Rp."}}</td></tr>
                        <tr><td>Service Charge</td><td class="text-right">{{generated.metrics.service_charge | currency:"Rp."}}</td><td></td></tr>
                        <tr><td>Platform Fee</td><td class="text-right">{{generated.metrics.platform_fee | currency:"Rp."}}</td><td></td></tr>
                        <tr><td>Nett Revenue</td><td class="text-right">{{generated.metrics.nett_revenue | currency:"Rp."}}</td><td></td></tr>
                        <tr><td>Total Expense</td><td class="text-right">{{generated.metrics.expense_total | currency:"Rp."}}</td><td></td></tr>
                        <tr><th>Profit</th><th class="text-right">{{generated.metrics.profit | currency:"Rp."}}</th><th>{{generated.metrics.profit_margin | number:2}}%</th></tr>
                        <tr><td>Saldo Lengkap</td><td class="text-right">{{generated.metrics.reconciliation.complete_ending_balance | currency:"Rp."}}</td><td></td></tr>
                        </tbody>
                    </table>
                    <div class="perf-section-title" style="margin-top:18px;">Pembagian Profit</div>
                    <table class="table table-striped table-bordered" style="margin-bottom:0;">
                        <thead><tr><th>Alokasi</th><th>Persentase</th><th class="text-right">Nominal</th></tr></thead>
                        <tbody>
                        <tr><td>Profit Sharing</td><td>{{generated.metrics.setting.profit_sharing_percent || 0}}%</td><td class="text-right">{{generated.metrics.profit_sharing_amount | currency:"Rp."}}</td></tr>
                        <tr><td>Franchisee (hak profit sharing)</td><td>{{generated.metrics.setting.franchisee_percent || 0}}% dari profit sharing</td><td class="text-right">{{generated.metrics.franchisee_share | currency:"Rp."}}</td></tr>
                        <tr><td>Franchisee (setelah pengembalian investasi)</td><td>-</td><td class="text-right">{{generated.metrics.franchisee_net_share | currency:"Rp."}}</td></tr>
                        <tr><td>Management</td><td>{{generated.metrics.setting.management_percent || 0}}% dari profit sharing</td><td class="text-right">{{generated.metrics.management_share | currency:"Rp."}}</td></tr>
                        <tr><td>Pengembalian Investasi</td><td>-</td><td class="text-right">{{generated.metrics.investment_return_amount | currency:"Rp."}}</td></tr>
                        <tr><th>Reserve Cash</th><th>-</th><th class="text-right">{{generated.metrics.reserve_cash_amount | currency:"Rp."}}</th></tr>
                        </tbody>
                    </table>
                </div>

                <div class="perf-card" ng-if="tab == 'allocation'">
                    <div class="perf-section-title">Penyesuaian Reserve dari Investasi</div>
                    <div class="text-muted" style="font-size:12px; margin-bottom:10px;">
                        Penambahan investasi mengurangi reserve. Pengurangan investasi menambah reserve. Service Charge, Profit Sharing, dan Sewa tidak termasuk di sini.
                    </div>
                    <div class="row">
                        <div class="col-sm-3">
                            <label>Jenis</label>
                            <select class="form-control" ng-model="reserveAdjustmentForm.adjustment_type">
                                <option value="investment_increase">Investasi bertambah</option>
                                <option value="investment_decrease">Investasi berkurang</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label>Keterangan</label>
                            <input class="form-control" ng-model="reserveAdjustmentForm.description" placeholder="Contoh: Tambah equipment outlet">
                        </div>
                        <div class="col-sm-3">
                            <label>Nominal</label>
                            <input class="form-control" type="number" min="0" ng-model="reserveAdjustmentForm.amount">
                        </div>
                        <div class="col-sm-2" style="padding-top:25px;">
                            <button class="btn btn-primary" ng-click="saveReserveAdjustment()" ng-disabled="!canManage">Tambah</button>
                        </div>
                    </div>
                    <div style="overflow-x:auto; margin-top:12px;">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Jenis</th><th>Keterangan</th><th class="text-right">Nominal</th><th class="text-right">Dampak Reserve</th><th></th></tr></thead>
                            <tbody>
                            <tr ng-repeat="row in reserveAdjustments.rows">
                                <td>{{row.adjustment_type === 'investment_increase' ? 'Investasi bertambah' : 'Investasi berkurang'}}</td>
                                <td>{{row.description}}</td>
                                <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.adjustment_type === 'investment_increase' ? '-' : '+'}}{{row.amount | currency:"Rp."}}</td>
                                <td><button class="btn btn-xs btn-danger" ng-click="deleteReserveAdjustment(row)" ng-if="canManage" title="Hapus penyesuaian">Hapus</button></td>
                            </tr>
                            <tr ng-if="!reserveAdjustments.rows.length"><td colspan="5" class="text-center text-muted">Belum ada penyesuaian reserve untuk periode ini.</td></tr>
                            </tbody>
                            <tfoot><tr><th colspan="3">Dampak Reserve Periode Ini</th><th class="text-right">{{reserveAdjustments.total | currency:"Rp."}}</th><th></th></tr></tfoot>
                        </table>
                    </div>
                </div>

                <div class="perf-card" ng-if="tab == 'allocation'">
                    <div class="perf-section-title">Laporan Pengembalian Investasi</div>
                    <div class="perf-kpi-grid">
                        <div class="perf-kpi"><span class="label">Total Investasi Awal</span><span class="value">{{investmentReturns.investment_total | currency:"Rp."}}</span></div>
                        <div class="perf-kpi"><span class="label">Sudah Dikembalikan</span><span class="value">{{investmentReturns.returned_total | currency:"Rp."}}</span></div>
                        <div class="perf-kpi"><span class="label">Sisa Investasi</span><span class="value">{{investmentReturns.remaining_investment | currency:"Rp."}}</span></div>
                        <div class="perf-kpi"><span class="label">Saldo Reserve Carry Forward</span><span class="value">{{investmentReturns.reserve_balance | currency:"Rp."}}</span></div>
                    </div>
                    <div style="overflow-x:auto; margin-top:10px;">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Periode</th><th>Versi</th><th class="text-right">Franchisee Bruto</th><th class="text-right">Pengembalian Investasi</th><th class="text-right">Franchisee Netto</th><th class="text-right">Reserve Periode</th><th class="text-right">Carry Forward</th><th>Dicatat</th></tr></thead>
                            <tbody>
                            <tr ng-repeat="row in investmentReturns.rows">
                                <td>{{row.period}}</td><td>{{row.report_mode}}</td>
                                <td class="text-right">{{row.franchisee_gross_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.investment_return_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.franchisee_net_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.reserve_period_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.reserve_closing_balance | currency:"Rp."}}</td>
                                <td>{{row.created_at}}</td>
                            </tr>
                            <tr ng-if="!investmentReturns.rows.length"><td colspan="8" class="text-center text-muted">Belum ada snapshot yang difinalisasi.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="perf-card" ng-if="tab == 'details' && generated">
                    <div class="perf-section-title">Perbandingan SO-FHR: Transfer Bank vs Sistem</div>
                    <div style="overflow-x:auto;">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>SO-FHR</th><th>Jenis</th><th class="text-right">Bank</th><th class="text-right">Sistem</th><th class="text-right">Selisih</th><th>Status</th></tr></thead>
                            <tbody>
                            <tr ng-repeat="row in generated.so_fhr_comparison">
                                <td>{{row.so_fhr_ref || '-'}}</td>
                                <td>{{row.transaction_label}}</td>
                                <td class="text-right">{{row.bank_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.system_amount | currency:"Rp."}}</td>
                                <td class="text-right">{{row.difference | currency:"Rp."}}</td>
                                <td>{{row.status}}</td>
                            </tr>
                            <tr ng-if="!generated.so_fhr_comparison.length"><td colspan="6" class="text-center text-muted">Tidak ada SO-FHR dari mutasi bank periode ini.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="perf-card" ng-if="tab == 'details' && generated">
                    <div class="perf-section-title">Detail Mutasi Belanja Belum Tercatat</div>
                    <div style="overflow-x:auto;">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Tanggal</th><th>Deskripsi</th><th class="text-right">Nominal</th><th>Cabang</th></tr></thead>
                            <tbody>
                            <tr ng-repeat="row in generated.unrecorded_mutations">
                                <td>{{row.transaction_date}}</td>
                                <td>{{row.description}}</td>
                                <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                                <td>{{row.branch_code || '-'}}</td>
                            </tr>
                            <tr ng-if="!generated.unrecorded_mutations.length"><td colspan="4" class="text-center text-muted">Tidak ada mutasi belanja belum tercatat.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
