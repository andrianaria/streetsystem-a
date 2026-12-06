<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>


<div style="height:100%;margin: 0px 0px 0px 5px;">

    <?php
    echo_err();
    echo_res();
    ?>
    <style>
        .dash-toolbar { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; }
        .dash-toolbar .left { display:flex; flex-wrap:wrap; align-items:flex-end; gap:16px; }
        .dash-kpi { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px 14px; min-width:220px; }
        .summary-heading { display:flex; align-items:baseline; justify-content:space-between; gap:12px; margin:0 0 10px; }
        .summary-heading h3 { margin:0; font-size:16px; font-weight:800; color:#1f2937; }
        .summary-heading .hint { color:#94a3b8; font-size:12px; }
        .summary-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
        .summary-grid .dash-kpi { min-width:0; min-height:116px; display:flex; flex-direction:column; justify-content:space-between; border-top:3px solid #2563eb; }
        .summary-grid .dash-kpi.net { border-top-color:#16a34a; }
        .summary-grid .dash-kpi.fee { border-top-color:#f59e0b; }
        .summary-grid .dash-kpi.projection { border-top-color:#7c3aed; background:#faf7ff; }
        .summary-grid .dash-kpi .value { font-size:20px; }
        .summary-grid .dash-kpi.projection .value { font-size:14px; line-height:1.45; }
        .insight-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
        .insight-card { min-height:92px; border:1px solid #e5e7eb; border-radius:8px; background:#fff; padding:12px 14px; }
        .insight-card .insight-label { display:block; color:#6b7280; font-size:12px; font-weight:700; margin-bottom:8px; }
        .insight-card .value { font-size:13px; line-height:1.55; font-weight:700; }
        @media (max-width:900px) { .summary-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media (max-width:600px) { .summary-grid,.insight-grid { grid-template-columns:1fr; } }
        .dash-kpi.analysis { min-width:240px; }
        .dash-kpi .label { display:block; color:#6b7280; font-weight:600; letter-spacing:.02em; }
        .dash-kpi .value { font-size:18px; font-weight:800; margin-top:4px; }
        .muted { color:#6b7280; }
        .kpi-sub { font-size:12px; margin-top:6px; display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
        .kpi-sub .pill { display:inline-flex; gap:6px; align-items:center; padding:2px 8px; border:1px solid #e5e7eb; border-radius:999px; background:#f9fafb; }
        .kpi-sub .small-muted { color:#6b7280; }
        .chart-box { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px; }
        .chart-title { font-weight:800; margin:0 0 8px 0; }
        .chart { width:100%; height:260px; }
        .col-money { min-width:140px; }

        .filter-row { display:flex; flex-wrap:wrap; gap:18px; align-items:flex-end; }
        .filter-field { min-width:240px; }
        .filter-field .label { color:#6b7280; font-weight:700; margin-bottom:6px; }
        .filter-period { min-width:420px; }
        .filter-period .period-grid { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        .filter-period .input-group { margin-bottom:0; }
        .filter-presets { min-width:220px; }
        .analysis-toolbar { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin-bottom:16px; }
        .analysis-input { min-width:220px; }
        .badge-soft { display:inline-block; padding:4px 8px; border-radius:999px; font-size:12px; font-weight:700; }
        .badge-soft.badge-warning { background:#fff7ed; color:#9a3412; }
        .sim-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; }
    </style>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Dashboard Penjualan </h1>
        </div>

        <div class="panel-body">
            <!-- Row 1: Filters -->
            <div class="col-sm-12 m-b-md">
                <div class="filter-row">
                    <div class="filter-field">
                        <div class="label">Outlet</div>
                        <select class="form-control" ng-model="model.outlet" ng-options="o.id as (o.outlet_name || o.name) for o in outletList" ng-change="reload()"></select>
                    </div>

                    <div class="filter-period">
                        <div class="label">Periode</div>
                        <div class="period-grid">
                            <p class="input-group" style="max-width:180px;">
                                <input type="text"
                                       class="form-control"
                                       datepicker-popup="yyyy-MM-dd"
                                       ng-model="model.dateStart"
                                       is-open="datepicker.openedStart"
                                       ng-required="true"
                                       close-text="Tutup"
                                       show-button-bar="false"
                                       ng-change="reload()">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" ng-click="openStart($event)"><i class="glyphicon glyphicon-calendar"></i></button>
                                </span>
                            </p>
                            <div class="muted">s/d</div>
                            <p class="input-group" style="max-width:180px;">
                                <input type="text"
                                       class="form-control"
                                       datepicker-popup="yyyy-MM-dd"
                                       ng-model="model.dateEnd"
                                       is-open="datepicker.openedEnd"
                                       ng-required="true"
                                       close-text="Tutup"
                                       show-button-bar="false"
                                       ng-change="reload()">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" ng-click="openEnd($event)"><i class="glyphicon glyphicon-calendar"></i></button>
                                </span>
                            </p>
                        </div>
                    </div>

                    <div class="filter-presets">
                        <div class="label">Preset</div>
                        <select class="form-control" ng-model="preset" ng-change="applyPreset(preset); preset=''">
                            <option value="">Pilih preset…</option>
                            <option value="this_week">Minggu ini</option>
                            <option value="last_week">Minggu lalu</option>
                            <option value="this_month">Bulan ini</option>
                            <option value="last_month">Bulan lalu</option>
                            <option value="this_year">Tahun ini</option>
                            <option value="last_year">Tahun lalu</option>
                        </select>
                    </div>
                </div>
            </div>

	            <!-- Tabs -->
	            <div class="col-sm-12" ng-init="activeTab = activeTab || 'ringkasan'">
                <ul class="nav nav-tabs">
                    <li ng-class="{active: activeTab==='ringkasan'}">
                        <a href="" ng-click="setTab('ringkasan')">Ringkasan</a>
                    </li>
                    <li ng-class="{active: activeTab==='analisa'}">
                        <a href="" ng-click="setTab('analisa')">Analisa &amp; Rekomendasi</a>
                    </li>
                    <li ng-class="{active: activeTab==='simulator'}">
                        <a href="" ng-click="setTab('simulator')">Simulasi Harga</a>
                    </li>
                    <li ng-class="{active: activeTab==='tren'}">
                        <a href="" ng-click="setTab('tren')">Tren (1 Tahun)</a>
                    </li>
                </ul>

                <div style="padding-top:12px;">
                    <!-- Tab: Ringkasan -->
                    <div ng-show="activeTab==='ringkasan'">
                        <div class="summary-heading">
                            <h3>Ringkasan Periode</h3>
                            <span class="hint">Angka utama untuk membaca performa dengan cepat</span>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="summary-grid">
                                    <div class="dash-kpi gross">
                                        <span class="label">Omzet Kotor</span>
                                        <span class="value">{{totals.gross_omzet | currency:"Rp."}}</span>
                                        <div class="kpi-sub">
                                            <span class="small-muted">Rata-rata/hari: {{averages.gross_per_day | currency:"Rp."}}</span>
                                            <span class="pill" ng-if="delta.gross">
                                                <span ng-class="deltaClass(delta.gross.dir)">{{deltaIcon(delta.gross.dir)}} {{formatPct(delta.gross.pct)}}</span>
                                                <span class="small-muted">vs bulan lalu</span>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="dash-kpi net">
                                        <span class="label">Omzet Bersih</span>
                                        <span class="value">{{totals.nett_omzet | currency:"Rp."}}</span>
                                        <div class="kpi-sub">
                                            <span class="small-muted">Rata-rata/hari: {{averages.nett_per_day | currency:"Rp."}}</span>
                                            <span class="pill" ng-if="delta.nett">
                                                <span ng-class="deltaClass(delta.nett.dir)">{{deltaIcon(delta.nett.dir)}} {{formatPct(delta.nett.pct)}}</span>
                                                <span class="small-muted">vs bulan lalu</span>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="dash-kpi fee">
                                        <span class="label">Fee Platform</span>
                                        <span class="value">{{totals.fee | currency:"Rp."}}</span>
                                    </div>
                                    <div class="dash-kpi projection" ng-if="projection">
                                        <span class="label">Proyeksi bulan ini (sampai akhir bulan)</span>
                                        <div class="value">
                                            <div><span class="muted">Omzet Kotor:</span> <b>{{projection.gross_projection | currency:"Rp."}}</b></div>
                                            <div><span class="muted">Omzet Bersih:</span> <b>{{projection.nett_projection | currency:"Rp."}}</b></div>
                                        </div>
                                        <div class="muted" style="font-size:12px;">
                                            Berdasarkan rata-rata {{projection.days_elapsed}}/{{projection.days_in_month}} hari
                                        </div>
                                    </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="insight-grid">
                                    <div class="insight-card">
                                        <span class="insight-label">Tertinggi / Terendah Hari (Omzet Kotor)</span>
                                        <div class="value">
                                            <div ng-if="extremes.high_day">
                                                <span style="color:#15803d;">Tertinggi:</span> {{extremes.high_day.label}} — {{extremes.high_day.amount | currency:"Rp."}}
                                            </div>
                                            <div ng-if="extremes.low_day">
                                                <span style="color:#b45309;">Terendah:</span> {{extremes.low_day.label}} — {{extremes.low_day.amount | currency:"Rp."}}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="insight-card">
                                        <span class="insight-label">Tertinggi / Terendah Minggu (Omzet Kotor)</span>
                                        <div class="value">
                                            <div ng-if="extremes.high_week">
                                                <span style="color:#15803d;">Tertinggi:</span> {{extremes.high_week.label}} — {{extremes.high_week.amount | currency:"Rp."}}
                                            </div>
                                            <div ng-if="extremes.low_week">
                                                <span style="color:#b45309;">Terendah:</span> {{extremes.low_week.label}} — {{extremes.low_week.amount | currency:"Rp."}}
                                            </div>
                                        </div>
                                    </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Omzet Kotor vs Omzet Bersih (Harian)</div>
                                <div id="salesDashChart" class="chart"></div>
                            </div>
                        </div>

                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="table-responsive">
                                <table class="table table-striped table-bordered custom-table md-padding" width="100%">
                                    <thead>
                                        <tr>
                                            <th>Tanggal</th>
                                            <th class="col-money">Omzet Kotor</th>
                                            <th class="col-money">PB1</th>
                                            <th class="col-money">Service Charge</th>
                                            <th class="col-money">Fee</th>
                                            <th class="col-money">Omzet Bersih</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr ng-repeat="r in rows">
                                            <td>{{r.date_label}}</td>
                                            <td>{{r.gross_omzet | currency:"Rp."}}</td>
                                            <td>{{r.pb1 | currency:"Rp."}}</td>
                                            <td>{{r.service_charge | currency:"Rp."}}</td>
                                            <td>{{r.fee | currency:"Rp."}}</td>
                                            <td>{{r.nett_omzet | currency:"Rp."}}</td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr class="bold">
                                            <td>Total</td>
                                            <td>{{totals.gross_omzet | currency:"Rp."}}</td>
                                            <td>{{totals.pb1 | currency:"Rp."}}</td>
                                            <td>{{totals.service_charge | currency:"Rp."}}</td>
                                            <td>{{totals.fee | currency:"Rp."}}</td>
                                            <td>{{totals.nett_omzet | currency:"Rp."}}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div ng-show="activeTab==='analisa'">
                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="analysis-toolbar">
                                <div class="analysis-input">
                                    <div class="muted" style="font-weight:700; margin-bottom:6px;">Target Bahan Baku (%)</div>
                                    <input type="number" class="form-control" min="1" max="100" step="0.1" ng-model="analysis.targetPct">
                                </div>
                                <div>
                                    <button type="button" class="btn btn-primary" ng-click="loadAnalysis()">Analisa</button>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="dash-toolbar">
                                <div class="left">
                                    <div class="dash-kpi analysis">
                                        <span class="label">Nett Omzet</span>
                                        <span class="value">{{analysis.summary.nett_omzet | currency:"Rp."}}</span>
                                    </div>
                                    <div class="dash-kpi analysis">
                                        <span class="label">Bahan Baku</span>
                                        <span class="value">{{analysis.summary.bahan_baku_total | currency:"Rp."}}</span>
                                        <div class="muted" style="font-size:12px; margin-top:6px;">{{analysis.summary.bahan_baku_pct | number:2}}% dari nett omzet</div>
                                    </div>
                                    <div class="dash-kpi analysis">
                                        <span class="label">Target Bahan Baku</span>
                                        <span class="value">{{analysis.summary.target_pct | number:1}}%</span>
                                        <div class="muted" style="font-size:12px; margin-top:6px;">Nett omzet ideal: {{analysis.summary.required_nett_omzet | currency:"Rp."}}</div>
                                    </div>
                                    <div class="dash-kpi analysis">
                                        <span class="label">Gap Omzet ke Target</span>
                                        <span class="value">{{analysis.summary.revenue_gap | currency:"Rp."}}</span>
                                        <div class="muted" style="font-size:12px; margin-top:6px;">0 berarti rasio bahan baku sudah sesuai target</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Top 15 Sales Item</div>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered custom-table md-padding" width="100%">
                                        <thead>
                                            <tr>
                                                <th style="width:50px;">No</th>
                                                <th>Item</th>
                                                <th class="col-money">Qty Sold</th>
                                                <th class="col-money">Harga Jual</th>
                                                <th class="col-money">Base Price</th>
                                                <th class="col-money">Food Cost %</th>
                                                <th class="col-money">Estimasi Omzet</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr ng-if="analysis.loading">
                                                <td colspan="7" class="text-center muted">Memuat analisa...</td>
                                            </tr>
                                            <tr ng-if="!analysis.loading && !analysis.topItems.length">
                                                <td colspan="7" class="text-center muted">Belum ada data penjualan pada periode ini.</td>
                                            </tr>
                                            <tr ng-repeat="item in analysis.topItems">
                                                <td>{{$index + 1}}</td>
                                                <td>{{item.menu_name}}</td>
                                                <td>{{item.qty_sold | number:0}}</td>
                                                <td>{{item.current_price | currency:"Rp."}}</td>
                                                <td>{{item.base_price | currency:"Rp."}}</td>
                                                <td>{{item.food_cost_pct | number:2}}%</td>
                                                <td>{{item.estimated_sales | currency:"Rp."}}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Rekomendasi Kenaikan Harga</div>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered custom-table md-padding" width="100%">
                                        <thead>
                                            <tr>
                                                <th style="width:50px;">No</th>
                                                <th>Item</th>
                                                <th class="col-money">Qty Sold</th>
                                                <th class="col-money">Harga Sekarang</th>
                                                <th class="col-money">Harga Rekomendasi</th>
                                                <th class="col-money">Naik</th>
                                                <th class="col-money">Potensi Tambahan Omzet</th>
                                                <th style="width:120px;">Prioritas</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr ng-if="analysis.loading">
                                                <td colspan="8" class="text-center muted">Menghitung rekomendasi...</td>
                                            </tr>
                                            <tr ng-if="!analysis.loading && !analysis.recommendations.length">
                                                <td colspan="8" class="text-center muted">Belum ada item yang perlu dinaikkan berdasarkan target ini.</td>
                                            </tr>
                                            <tr ng-repeat="item in analysis.recommendations">
                                                <td>{{$index + 1}}</td>
                                                <td>
                                                    <div>{{item.menu_name}}</div>
                                                    <div class="muted" style="font-size:12px;">Food cost saat ini {{item.current_food_cost_pct | number:2}}%</div>
                                                </td>
                                                <td>{{item.qty_sold | number:0}}</td>
                                                <td>{{item.current_price | currency:"Rp."}}</td>
                                                <td>{{item.suggested_price | currency:"Rp."}}</td>
                                                <td>{{item.price_increase | currency:"Rp."}}</td>
                                                <td>{{item.potential_uplift | currency:"Rp."}}</td>
                                                <td>
                                                    <span ng-if="item.is_priority" class="badge-soft badge-warning">Prioritas</span>
                                                    <span ng-if="!item.is_priority" class="muted">Opsional</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div ng-show="activeTab==='simulator'">
                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="analysis-toolbar">
                                <div class="analysis-input">
                                    <div class="muted" style="font-weight:700; margin-bottom:6px;">Kenaikan semua item (%)</div>
                                    <input type="number" class="form-control" step="0.1" ng-model="simulator.globalPct">
                                </div>
                                <div>
                                    <button type="button" class="btn btn-primary" ng-click="applyGlobalIncrease()">Apply ke Semua Item</button>
                                </div>
                                <div class="muted" style="padding-bottom:8px;">
                                    Simulasi memakai qty sold pada periode terpilih dan asumsi rasio PB1, service charge, dan fee tetap proporsional terhadap omzet.
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="sim-grid">
                                <div class="dash-kpi analysis">
                                    <span class="label">Gross Omzet Saat Ini</span>
                                    <span class="value">{{simulator.summary.current_gross_omzet | currency:"Rp."}}</span>
                                    <div class="muted" style="font-size:12px; margin-top:6px;">Nett saat ini: {{simulator.summary.current_nett_omzet | currency:"Rp."}}</div>
                                </div>
                                <div class="dash-kpi analysis">
                                    <span class="label">Gross Omzet Simulasi</span>
                                    <span class="value">{{simulator.summary.simulated_gross_omzet | currency:"Rp."}}</span>
                                    <div class="muted" style="font-size:12px; margin-top:6px;">Delta omzet: {{simulator.summary.omzet_delta | currency:"Rp."}}</div>
                                </div>
                                <div class="dash-kpi analysis">
                                    <span class="label">Nett Omzet Simulasi</span>
                                    <span class="value">{{simulator.summary.simulated_nett_omzet | currency:"Rp."}}</span>
                                    <div class="muted" style="font-size:12px; margin-top:6px;">Delta nett: {{simulator.summary.nett_delta | currency:"Rp."}}</div>
                                </div>
                                <div class="dash-kpi analysis">
                                    <span class="label">Bahan Baku vs Nett</span>
                                    <span class="value">{{simulator.summary.simulated_bahan_baku_pct | number:2}}%</span>
                                    <div class="muted" style="font-size:12px; margin-top:6px;">Saat ini {{simulator.summary.current_bahan_baku_pct | number:2}}%</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Utak-Atik Harga per Item</div>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered custom-table md-padding" width="100%">
                                        <thead>
                                            <tr>
                                                <th style="width:50px;">No</th>
                                                <th>Item</th>
                                                <th class="col-money">Qty Sold</th>
                                                <th class="col-money">Harga Sekarang</th>
                                                <th style="width:140px;">Naik (%)</th>
                                                <th class="col-money">Harga Simulasi</th>
                                                <th class="col-money">Omzet Saat Ini</th>
                                                <th class="col-money">Omzet Simulasi</th>
                                                <th class="col-money">Delta Omzet</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr ng-if="analysis.loading">
                                                <td colspan="9" class="text-center muted">Memuat data item...</td>
                                            </tr>
                                            <tr ng-if="!analysis.loading && !simulator.items.length">
                                                <td colspan="9" class="text-center muted">Belum ada data item terjual pada periode ini.</td>
                                            </tr>
                                            <tr ng-repeat="item in simulator.items">
                                                <td>{{$index + 1}}</td>
                                                <td>{{item.menu_name}}</td>
                                                <td>{{item.qty_sold | number:0}}</td>
                                                <td>{{item.current_price | currency:"Rp."}}</td>
                                                <td>
                                                    <input type="number" class="form-control input-sm" step="0.1" ng-model="item.increase_pct" ng-change="recalcSimulator()">
                                                </td>
                                                <td>{{item.simulated_price | currency:"Rp."}}</td>
                                                <td>{{(item.current_price * item.qty_sold) | currency:"Rp."}}</td>
                                                <td>{{item.simulated_sales | currency:"Rp."}}</td>
                                                <td>{{item.sales_delta | currency:"Rp."}}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Tren -->
                    <div ng-show="activeTab==='tren'">
                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Perbandingan Bulan per Bulan (12 Bulan)</div>
                                <div id="salesMonthChart" class="chart"></div>
                                <div class="muted" style="font-size:12px; margin-top:8px;">
                                    Menampilkan Omzet Kotor vs Omzet Bersih per bulan.
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12 m-b-md" style="padding-left:0; padding-right:0;">
                            <div class="dash-toolbar">
                                <div class="left" style="gap:10px;">
                                    <div style="min-width:220px;">
                                        <div class="muted" style="font-weight:600; margin-bottom:6px;">Bulan</div>
                                        <select class="form-control" ng-model="trend.selectedMonth" ng-options="m.ym as m.label for m in trend.monthOptions" ng-change="loadWeeklyTrend()"></select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-12" style="padding-left:0; padding-right:0;">
                            <div class="chart-box">
                                <div class="chart-title">Perbandingan Minggu per Minggu (Bulan Terpilih)</div>
                                <div id="salesWeekChart" class="chart"></div>
                                <div class="muted" style="font-size:12px; margin-top:8px;">
                                    Minggu dihitung Senin s/d Minggu.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
