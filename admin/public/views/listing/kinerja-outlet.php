<?php include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" ); ?>
<style>
  .kinerja-page { color:#253247; }
  .kinerja-filter { background:#f7f9fc; border:1px solid #e4e9f0; padding:16px; margin-bottom:20px; }
  .kinerja-filter label { font-size:12px; text-transform:uppercase; letter-spacing:.3px; color:#697586; }
  .kinerja-kpi { border:1px solid #e2e8f0; border-left:4px solid #2f66d0; background:#fff; min-height:128px; padding:17px 18px; }
  .kinerja-kpi.kpi-teal { border-left-color:#0f9d8a; }
  .kinerja-kpi.kpi-orange { border-left-color:#e59b2f; }
  .kinerja-kpi.kpi-purple { border-left-color:#7657c8; }
  .kinerja-kpi .kpi-label { color:#6b778c; font-size:12px; text-transform:uppercase; letter-spacing:.35px; }
  .kinerja-kpi .kpi-value { font-size:25px; font-weight:600; margin:9px 0 4px; color:#1c2738; }
  .kinerja-kpi .kpi-foot { color:#7c8798; font-size:12px; }
  .kinerja-section { border:1px solid #e2e8f0; background:#fff; margin-top:20px; }
  .kinerja-section-title { border-bottom:1px solid #e8edf3; padding:14px 17px; font-size:15px; font-weight:600; }
  .kinerja-section-subtitle { color:#7c8798; font-size:12px; font-weight:400; margin-left:8px; }
  .kinerja-metric { padding:13px 17px; border-bottom:1px solid #eef1f5; }
  .kinerja-metric:last-child { border-bottom:0; }
  .kinerja-metric-name { font-weight:600; }
  .kinerja-metric-source { color:#8792a2; font-size:11px; text-transform:uppercase; margin-left:6px; }
  .kinerja-metric-amount { font-weight:600; text-align:right; white-space:nowrap; }
  .kinerja-bar-track { height:8px; background:#edf1f5; margin-top:8px; overflow:hidden; }
  .kinerja-bar-fill { height:100%; background:#2f66d0; }
  .kinerja-bar-fill.kinerja-danger { background:#d9534f; }
  .kinerja-bar-fill.kinerja-warning { background:#e59b2f; }
  .kinerja-bar-fill.kinerja-ok { background:#18a276; }
  .kinerja-percent { color:#697586; font-size:12px; text-align:right; }
  .kinerja-risk { padding:12px 15px; border-bottom:1px solid #eef1f5; }
  .kinerja-risk:last-child { border-bottom:0; }
  .kinerja-risk-dot { display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:8px; }
  .kinerja-risk-dot.kinerja-danger { background:#d9534f; }
  .kinerja-risk-dot.kinerja-warning { background:#e59b2f; }
  .kinerja-risk-dot.kinerja-ok { background:#18a276; }
  .kinerja-risk-action { color:#7c8798; font-size:12px; margin-top:4px; }
  .kinerja-status { padding:13px 16px; border-left:4px solid #18a276; background:#f0faf6; color:#276b55; }
  .kinerja-status.attention { border-left-color:#e59b2f; background:#fff8e9; color:#8b621c; }
  .kinerja-actions { padding:16px 17px; text-align:right; border-top:1px solid #e8edf3; }
  .kinerja-overview-head, .kinerja-overview-row { display:grid !important; grid-template-columns: minmax(250px, 2.1fr) minmax(125px, 1.15fr) minmax(135px, 1.25fr) minmax(135px, 1.25fr) minmax(90px, .8fr) minmax(155px, 1.35fr); gap:12px; align-items:center; }
  .kinerja-overview-head { padding:9px 15px !important; background:#f7f9fc; color:#697586; font-size:11px; text-transform:uppercase; letter-spacing:.25px; }
  .kinerja-overview-head > div, .kinerja-overview-row > div { min-width:0; }
  .kinerja-overview-head > div:not(:first-child), .kinerja-overview-row > div:not(:first-child) { text-align:right; }
  .kinerja-overview-head > div:last-child, .kinerja-overview-row > div:last-child { text-align:left; }
  .kinerja-overview-row { padding:13px 15px; border-bottom:1px solid #eef1f5; font-size:12px; }
  .kinerja-overview-row:last-child { border-bottom:0; }
  .kinerja-overview-focus { background:#fff9ef; box-shadow:inset 4px 0 0 #e59b2f; }
  .kinerja-overview-name small { display:block; color:#ad7420; margin:4px 0 0 17px; }
  .kinerja-overview-row small { color:#7c8798; display:block; margin-top:3px; }
  .kinerja-filter-options { clear:both; position:relative; z-index:1; }
  .kinerja-status-pill { display:inline-block; padding:3px 7px; font-size:10px; font-weight:600; border-radius:10px; white-space:nowrap; }
  .kinerja-status-pill.kinerja-danger { color:#a94442; background:#fbe8e7; }
  .kinerja-status-pill.kinerja-warning { color:#8b621c; background:#fff0ce; }
  .kinerja-status-pill.kinerja-ok { color:#276b55; background:#e2f4ec; }
  @media (max-width: 900px) {
    .kinerja-overview-head { display:none !important; }
    .kinerja-overview-row { grid-template-columns: 1fr 1fr; gap:8px; }
    .kinerja-overview-row > div:nth-child(n+2) { text-align:right; }
  }
</style>
<div class="kinerja-page" style="height:100%; margin:0 0 0 5px;">
  <div class="panel panel-default">
    <div class="panel-heading">
      <h1 class="panel-title">Kinerja Outlet</h1>
      <div class="text-muted" style="margin-top:5px;">Dashboard cepat untuk menemukan indikasi waste, pembelian tidak wajar, dan transaksi yang perlu dicek</div>
    </div>
    <div class="panel-body">
      <div class="kinerja-filter row">
        <div class="col-sm-12" style="margin-bottom:12px;">
          <label>Tampilan</label>
          <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn" ng-class="viewMode === 'compare' ? 'btn-primary' : 'btn-default'" ng-click="setViewMode('compare')"><i class="glyphicon glyphicon-th-list"></i> Semua Outlet</button>
            <button type="button" class="btn" ng-class="viewMode === 'detail' ? 'btn-primary' : 'btn-default'" ng-click="setViewMode('detail')"><i class="glyphicon glyphicon-search"></i> Detail Outlet</button>
          </div>
        </div>
        <div class="col-sm-3" ng-if="viewMode === 'detail'">
          <label>Outlet Detail</label>
          <select class="form-control" ng-model="model.outlet" ng-options="x.id as x.name for x in outletList" ng-change="changeOutlet()"></select>
        </div>
        <div class="col-sm-4" ng-if="viewMode === 'compare'">
          <label>Cakupan Perbandingan</label>
          <div class="form-control text-muted" style="background:#fff;">Semua outlet dalam akses Anda</div>
        </div>
        <div class="col-sm-2">
          <label>Mulai</label>
          <div class="input-group">
            <input class="form-control" type="text" datepicker-popup="yyyy-MM-dd" ng-model="dateStartPicker" is-open="datepicker.openedStart" datepicker-options="dateOptions" close-text="Tutup" show-button-bar="false" aria-label="Tanggal mulai">
            <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openStartDate($event)" aria-label="Buka kalender tanggal mulai"><i class="glyphicon glyphicon-calendar"></i></button></span>
          </div>
        </div>
        <div class="col-sm-2">
          <label>Sampai</label>
          <div class="input-group">
            <input class="form-control" type="text" datepicker-popup="yyyy-MM-dd" ng-model="dateEndPicker" is-open="datepicker.openedEnd" datepicker-options="dateOptions" close-text="Tutup" show-button-bar="false" aria-label="Tanggal sampai">
            <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openEndDate($event)" aria-label="Buka kalender tanggal sampai"><i class="glyphicon glyphicon-calendar"></i></button></span>
          </div>
        </div>
        <div class="col-sm-2">
          <label>Preset Periode</label>
          <select class="form-control" ng-model="model.preset" ng-change="applyPreset()">
            <option value="current_month">Bulan ini</option>
            <option value="previous_month">Bulan lalu</option>
            <option value="current_year">Tahun ini</option>
            <option value="previous_year">Tahun lalu</option>
          </select>
        </div>
        <div class="col-sm-3" style="margin-top:20px;">
          <button type="button" class="btn btn-primary btn-block" ng-click="applyFilters()"><i class="glyphicon glyphicon-refresh"></i> Terapkan Filter</button>
        </div>
        <div class="col-sm-12 kinerja-filter-options" style="margin-top:12px;">
          <label style="font-weight:400; text-transform:none; letter-spacing:0;"><input type="checkbox" ng-model="model.exclude_recent_purchases" ng-change="load()"> Keluarkan pembelian bahan baku 5 hari terakhir dari analisa</label>
          <span class="text-muted" style="font-size:12px; margin-left:8px;">Untuk mencegah pembelian baru terbaca sebagai penggunaan periode berjalan.</span>
        </div>
      </div>
      <div class="alert alert-danger" ng-if="filterError" style="margin:0 0 15px;">{{filterError}}</div>

      <div class="kinerja-section" ng-if="viewMode === 'compare' && outletList && outletList.length">
        <div class="kinerja-section-title"><i class="glyphicon glyphicon-th-list"></i> Perbandingan Outlet <span class="kinerja-section-subtitle">semua outlet dalam akses Anda · urut dari yang paling perlu diperiksa</span><span class="kinerja-section-subtitle" ng-if="model.exclude_recent_purchases">· exclude pembelian 5 hari terakhir</span><span class="pull-right text-muted" ng-if="overviewLoading"><i class="glyphicon glyphicon-refresh"></i> Memuat...</span></div>
        <div class="kinerja-overview-head hidden-xs"><div>Outlet</div><div>Nett Omzet</div><div>Bahan Baku</div><div>Operasional</div><div>Total Biaya</div><div>Status</div></div>
        <div class="kinerja-overview-row" ng-repeat="row in outletOverview" ng-class="{'kinerja-overview-focus': row.attention}">
          <div class="kinerja-overview-name"><span class="kinerja-risk-dot" ng-class="overviewRiskClass(row.risk)"></span><strong>{{row.name}}</strong><small ng-if="row.attention">Prioritas analisa</small></div>
          <div>{{row.nett | currency:"Rp."}}</div>
          <div>{{row.raw | currency:"Rp."}} <small>{{row.rawPercent | number:2}}%</small></div>
          <div>{{row.operational | currency:"Rp."}} <small>{{row.operationalPercent | number:2}}%</small></div>
          <div><strong>{{row.totalPercent | number:2}}%</strong></div>
          <div><span class="kinerja-status-pill" ng-class="overviewRiskClass(row.risk)">{{overviewRiskLabel(row.risk)}}</span> <button class="btn btn-link btn-xs" ng-click="overviewAction(row)">Lihat</button></div>
        </div>
        <div class="text-center text-muted" style="padding:18px;" ng-if="overviewLoading && !outletOverview.length">Menyiapkan perbandingan outlet...</div>
      </div>

      <div class="kinerja-section" ng-if="viewMode === 'detail'" style="margin-bottom:20px;">
        <div class="kinerja-section-title"><i class="glyphicon glyphicon-search"></i> Detail Outlet <span class="kinerja-section-subtitle">gunakan filter Outlet Detail untuk berpindah outlet</span><span class="kinerja-section-subtitle" ng-if="model.exclude_recent_purchases">· exclude pembelian 5 hari terakhir</span><button class="btn btn-link btn-xs pull-right" ng-click="setViewMode('compare')"><i class="glyphicon glyphicon-arrow-left"></i> Kembali ke perbandingan</button></div>
      </div>
      <div class="text-center text-muted" style="padding:30px;" ng-if="viewMode === 'detail' && loading">Memuat kinerja outlet...</div>
      <div ng-if="viewMode === 'detail' && !loading && summary">
        <div class="row">
          <div class="col-md-3 col-sm-6"><div class="kinerja-kpi"><div class="kpi-label"><i class="glyphicon glyphicon-stats"></i> Nett Omzet</div><div class="kpi-value">{{summary.nett_omzet | currency:"Rp."}}</div><div class="kpi-foot">Omzet setelah diskon, PB1, service charge, dan fee</div></div></div>
          <div class="col-md-3 col-sm-6"><div class="kinerja-kpi kpi-orange"><div class="kpi-label"><i class="glyphicon glyphicon-cutlery"></i> Bahan Baku</div><div class="kpi-value">{{bahanBaku() | currency:"Rp."}}</div><div class="kpi-foot">{{bahanBakuPercent() | number:2}}% dari nett omzet</div></div></div>
          <div class="col-md-3 col-sm-6"><div class="kinerja-kpi kpi-teal"><div class="kpi-label"><i class="glyphicon glyphicon-cog"></i> Operasional</div><div class="kpi-value">{{operasional() | currency:"Rp."}}</div><div class="kpi-foot">{{operasionalPercent() | number:2}}% dari nett omzet</div></div></div>
          <div class="col-md-3 col-sm-6"><div class="kinerja-kpi kpi-purple"><div class="kpi-label"><i class="glyphicon glyphicon-eye-open"></i> Total Terpantau</div><div class="kpi-value">{{totalTracked() | currency:"Rp."}}</div><div class="kpi-foot">{{totalTrackedPercent() | number:2}}% dari nett omzet</div></div></div>
        </div>

        <div class="kinerja-status" ng-class="{attention: hasAttention()}" style="margin-top:20px;">
          <strong>{{hasAttention() ? 'Perlu perhatian' : 'Dalam batas pantauan'}}</strong>
          <span ng-if="hasAttention()"> - mulai dari komponen dengan persentase tertinggi, lalu cocokkan dengan SO-FHR, nota, dan stok.</span>
          <span ng-if="!hasAttention()"> - belum ada indikator penggunaan yang melewati batas pantauan manager.</span>
        </div>

        <div class="row">
          <div class="col-md-8">
            <div class="kinerja-section">
              <div class="kinerja-section-title">Komposisi Penggunaan <span class="kinerja-section-subtitle">bandingkan sumber biaya dalam sekali lihat</span></div>
              <div class="kinerja-metric" ng-repeat="item in dashboardItems">
                <div class="row">
                  <div class="col-xs-7"><span class="kinerja-metric-name">{{item.label}}</span><span class="kinerja-metric-source">{{item.source}}</span></div>
                  <div class="col-xs-3 kinerja-metric-amount">{{item.amount | currency:"Rp."}}</div>
                  <div class="col-xs-2 kinerja-percent">{{item.percent_nett_omzet | number:2}}%</div>
                </div>
                <div class="kinerja-bar-track"><div class="kinerja-bar-fill" ng-class="riskClass(item.risk)" ng-style="{width: item.barWidth + '%'}"></div></div>
              </div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="kinerja-section">
              <div class="kinerja-section-title">Perlu Dicek <span class="kinerja-section-subtitle">urut terbesar</span></div>
              <div class="kinerja-risk" ng-repeat="item in riskItems">
                <div><span class="kinerja-risk-dot" ng-class="riskClass(item.risk)"></span><strong>{{item.label}}</strong><span class="pull-right" ng-class="riskClass(item.risk)">{{riskLabel(item.risk)}}</span></div>
                <div class="kinerja-risk-action">{{item.action}} · {{item.percent_nett_omzet | number:2}}% nett omzet</div>
              </div>
            </div>
          </div>
        </div>

        <div class="kinerja-actions">
          <button class="btn btn-default" ng-click="goToStockUsage()"><i class="glyphicon glyphicon-list-alt"></i> Buka Detail Penggunaan</button>
          <button class="btn btn-primary" ng-click="goToPerformanceReport()"><i class="glyphicon glyphicon-stats"></i> Buka Performance Report</button>
        </div>
      </div>
    </div>
  </div>
</div>
