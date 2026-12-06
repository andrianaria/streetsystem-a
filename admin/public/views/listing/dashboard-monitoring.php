<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php"); ?>
<style>
  .dashboard-monitoring-page{color:#253247;margin:0 0 0 5px}
  .dashboard-monitoring-page .panel-heading{padding:17px 18px}
  .dashboard-monitoring-page .panel-title{font-size:18px}
  .dashboard-monitoring-subtitle{display:block;color:#7c8798;font-size:12px;margin-top:5px}
  .dashboard-monitoring-toolbar{background:#f7faff;border:1px solid #dfe8f5;padding:16px;margin-bottom:16px}
  .dashboard-monitoring-field label{display:block;color:#697586;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.25px;margin-bottom:6px}
  .dashboard-monitoring-field .form-control{height:35px}
  .dashboard-monitoring-actions{display:flex;align-items:flex-end;gap:8px;height:61px}
  .dashboard-monitoring-actions .btn{white-space:nowrap}
  .dashboard-monitoring-note{font-size:12px;color:#64748b;margin:8px 0 18px}
  .dashboard-monitoring-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:18px}
  .dashboard-monitoring-kpi{border:1px solid #dfe5ee;border-top:3px solid #2563eb;background:#fff;padding:13px 15px;min-height:86px}
  .dashboard-monitoring-kpi:nth-child(2){border-top-color:#d97706}.dashboard-monitoring-kpi:nth-child(3){border-top-color:#159570}
  .dashboard-monitoring-kpi-label{color:#697586;font-size:11px;text-transform:uppercase;letter-spacing:.2px}
  .dashboard-monitoring-kpi-value{font-size:20px;font-weight:700;margin-top:8px;white-space:nowrap}
  .dashboard-monitoring-table-wrap{border:1px solid #dfe5ee;overflow-x:auto;background:#fff}
  .dashboard-monitoring-table{min-width:1040px;margin:0}
  .dashboard-monitoring-table th{font-size:11px;text-transform:uppercase;letter-spacing:.2px;white-space:normal;vertical-align:middle;background:#0f5a67;color:#fff;border-color:#d8e1e8!important}
  .dashboard-monitoring-table th:not(:first-child),.dashboard-monitoring-table td.money,.dashboard-monitoring-table td.ratio,.dashboard-monitoring-table td:last-child{text-align:center}
  .dashboard-monitoring-table td{font-size:12px;vertical-align:middle;border-color:#d8e1e8!important}
  .dashboard-monitoring-table .money,.dashboard-monitoring-table .ratio{white-space:nowrap;font-variant-numeric:tabular-nums}
  .dashboard-monitoring-table .review-date{font-weight:700;white-space:nowrap}
  .dashboard-monitoring-table .sub{display:block;color:#8a96a8;font-size:10px;margin-top:4px}
  .dashboard-monitoring-detail-trigger{padding:0;border:0;background:transparent;color:#2563eb;font-weight:700}
  .dashboard-monitoring-detail-trigger:hover{text-decoration:underline}
  .dashboard-monitoring-detail-row td{background:#f8fafc!important;padding:12px 14px!important}
  .dashboard-monitoring-detail-table{margin:0;border:1px solid #dfe5ee;background:#fff}
  .dashboard-monitoring-detail-table th{background:#eef3f8;color:#526174;font-size:10px;text-transform:uppercase}
  .dashboard-monitoring-detail-table td{font-size:11px!important}
  .dashboard-monitoring-table tr.dashboard-monitoring-current td{background:#ecfdf3!important;border-top:2px solid #16a34a;border-bottom:2px solid #16a34a}
  .dashboard-monitoring-status{display:inline-block;border-radius:999px;padding:5px 9px;font-size:11px;font-weight:700;white-space:nowrap}
  .dashboard-monitoring-status.safe{background:#dcfce7;color:#166534}.dashboard-monitoring-status.risk{background:#fee2e2;color:#991b1b}.dashboard-monitoring-status.check{background:#fef3c7;color:#92400e}.dashboard-monitoring-status.empty{background:#eef2f7;color:#64748b}
  .dashboard-monitoring-sales-tabs{margin:4px 0 16px;border-bottom:1px solid #dfe5ee}
  .dashboard-monitoring-sales-tabs>li>a{font-size:12px;font-weight:700;color:#526174;cursor:pointer}
  .dashboard-monitoring-sales-tabs>li.active>a{color:#0f5a67;border-top:2px solid #0f5a67}
  .dashboard-monitoring-sales-table{min-width:1120px;margin:0}
  .dashboard-monitoring-sales-table th{font-size:11px;text-transform:uppercase;letter-spacing:.2px;white-space:normal;vertical-align:middle;background:#f1f5f9;color:#526174;border-color:#d8e1e8!important}
  .dashboard-monitoring-sales-table td{font-size:12px;vertical-align:middle;border-color:#d8e1e8!important}
  .dashboard-monitoring-sales-table .money,.dashboard-monitoring-sales-table .change{white-space:nowrap;text-align:right;font-variant-numeric:tabular-nums}
  .dashboard-monitoring-sales-table .week-label{font-weight:700;white-space:nowrap}
  .dashboard-monitoring-sales-table .sub{display:block;color:#8a96a8;font-size:10px;margin-top:4px}
  .dashboard-monitoring-sales-detail{padding:12px!important;background:#f8fafc!important}
  .dashboard-monitoring-sales-detail table{margin:0;background:#fff;border:1px solid #dfe5ee}
  .dashboard-monitoring-sales-detail th{background:#eef3f8;font-size:10px}
  .dashboard-monitoring-sales-detail td{font-size:11px!important}
  .dashboard-monitoring-change.up{color:#15803d;font-weight:700}.dashboard-monitoring-change.down{color:#dc2626;font-weight:700}.dashboard-monitoring-change.flat{color:#64748b;font-weight:700}
  .dashboard-monitoring-change .glyphicon{font-size:10px;margin-right:3px}
  .dashboard-monitoring-loading{padding:28px;text-align:center;color:#697586}
  @media(max-width:900px){.dashboard-monitoring-summary{grid-template-columns:1fr 1fr}.dashboard-monitoring-actions{height:auto;margin-top:10px}}
  @media(max-width:520px){.dashboard-monitoring-summary{grid-template-columns:1fr}}
</style>

<div class="dashboard-monitoring-page">
  <?php echo_err(); echo_res(); ?>
  <div class="panel panel-default">
    <div class="panel-heading">
      <h1 class="panel-title">Dashboard Monitoring</h1>
      <span class="dashboard-monitoring-subtitle">Snapshot kondisi inventory, utang supplier, dan risiko setiap akhir minggu.</span>
    </div>
    <div class="panel-body">
      <div class="dashboard-monitoring-toolbar">
        <div class="row">
          <div class="col-sm-4 dashboard-monitoring-field">
            <label for="dashboard-monitoring-month">Bulan snapshot</label>
            <div class="input-group">
              <input id="dashboard-monitoring-month" type="text" class="form-control" datepicker-popup="MM-yyyy" datepicker-mode="month" min-mode="month" ng-model="model.month" is-open="monthPickerOpen" close-text="Tutup" show-button-bar="false" ng-change="changeMonth()">
              <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openMonth($event)" aria-label="Pilih bulan"><i class="glyphicon glyphicon-calendar"></i></button></span>
            </div>
          </div>
          <div class="col-sm-3 dashboard-monitoring-field">
            <label for="dashboard-monitoring-target">Target rasio utang / inventory</label>
            <div class="input-group"><input id="dashboard-monitoring-target" type="number" min="0" max="1000" step="0.01" class="form-control" ng-model="model.targetPercent"><span class="input-group-addon">%</span></div>
          </div>
          <div class="col-sm-5 dashboard-monitoring-actions">
            <button type="button" class="btn btn-primary" ng-click="saveTarget()" ng-disabled="saving"><i class="glyphicon glyphicon-floppy-disk"></i> {{saving ? 'Menyimpan...' : 'Simpan Target'}}</button>
            <button type="button" class="btn btn-default" ng-click="load()" ng-disabled="loading"><i class="glyphicon glyphicon-refresh"></i> Muat Ulang</button>
          </div>
        </div>
      </div>

      <div class="dashboard-monitoring-note">Periode minggu menggunakan tanggal 1-7, 8-14, 15-21, dan 22 sampai akhir bulan. Snapshot tersimpan otomatis oleh cron setelah minggu berakhir. Inventory memakai stock opname <strong>Published</strong> terakhir. Overdue hanya menghitung PO receiving completed dan payment belum finished; tanggal jatuh tempo memakai receiving date, lalu fallback ke ETA untuk data lama yang receiving date-nya kosong, ditambah TOP supplier.</div>

      <ul class="nav nav-tabs dashboard-monitoring-sales-tabs">
        <li ng-class="{active: activeTab === 'snapshot'}"><a href="" ng-click="setTab('snapshot')">Snapshot Keuangan</a></li>
        <li ng-class="{active: activeTab === 'sales'}"><a href="" ng-click="setTab('sales')">Monitoring Omzet Mingguan</a></li>
      </ul>

      <div ng-if="activeTab === 'sales'" class="dashboard-monitoring-table-wrap">
        <table class="table table-striped table-hover dashboard-monitoring-sales-table">
          <thead><tr><th>Minggu</th><th>Omzet Minggu Ini</th><th>Bulan Lalu</th><th>Naik/Turun vs Bulan Lalu</th><th>Bulan Sama Tahun Lalu</th><th>Naik/Turun vs Tahun Lalu</th><th>Detail</th></tr></thead>
          <tbody>
            <tr ng-if="salesTotal" class="dashboard-monitoring-current">
              <td class="week-label">TOTAL<span class="sub">Akumulasi Minggu 1–4</span></td>
              <td class="money">{{salesTotal.current | currency:'Rp.'}}</td>
              <td class="money">{{salesTotal.previous_month | currency:'Rp.'}}</td>
              <td class="change"><span ng-if="salesTotal.mom_percent === null">-</span><span ng-if="salesTotal.mom_percent !== null" class="dashboard-monitoring-change" ng-class="salesTotal.mom_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': salesTotal.mom_direction === 'up', 'glyphicon-arrow-down': salesTotal.mom_direction === 'down', 'glyphicon-minus': salesTotal.mom_direction === 'flat'}"></i>{{salesTotal.mom_percent | number:2}}%</span></td>
              <td class="money">{{salesTotal.previous_year | currency:'Rp.'}}</td>
              <td class="change"><span ng-if="salesTotal.yoy_percent === null">-</span><span ng-if="salesTotal.yoy_percent !== null" class="dashboard-monitoring-change" ng-class="salesTotal.yoy_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': salesTotal.yoy_direction === 'up', 'glyphicon-arrow-down': salesTotal.yoy_direction === 'down', 'glyphicon-minus': salesTotal.yoy_direction === 'flat'}"></i>{{salesTotal.yoy_percent | number:2}}%</span></td>
              <td class="text-center"><button type="button" class="btn btn-link btn-xs" ng-click="toggleSalesDetails(salesTotal)"><i class="glyphicon" ng-class="salesTotal.expanded ? 'glyphicon-chevron-up' : 'glyphicon-chevron-down'"></i> {{salesTotal.expanded ? 'Sembunyikan' : 'Detail outlet'}}</button></td>
            </tr>
            <tr ng-if="salesTotal && salesTotal.expanded"><td colspan="7" class="dashboard-monitoring-sales-detail"><table class="table table-condensed"><thead><tr><th>Outlet</th><th>Omzet Minggu Ini</th><th>Bulan Lalu</th><th>Naik/Turun</th><th>Bulan Sama Tahun Lalu</th><th>Naik/Turun</th></tr></thead><tbody><tr ng-repeat="detail in salesTotal.details"><td>{{detail.outlet_name}}</td><td class="money"><span ng-if="detail.current === null">-</span><span ng-if="detail.current !== null">{{detail.current | currency:'Rp.'}}</span></td><td class="money">{{detail.previous_month | currency:'Rp.'}}</td><td class="change"><span ng-if="detail.mom_percent === null">-</span><span ng-if="detail.mom_percent !== null" class="dashboard-monitoring-change" ng-class="detail.mom_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': detail.mom_direction === 'up', 'glyphicon-arrow-down': detail.mom_direction === 'down', 'glyphicon-minus': detail.mom_direction === 'flat'}"></i>{{detail.mom_percent | number:2}}%</span></td><td class="money">{{detail.previous_year | currency:'Rp.'}}</td><td class="change"><span ng-if="detail.yoy_percent === null">-</span><span ng-if="detail.yoy_percent !== null" class="dashboard-monitoring-change" ng-class="detail.yoy_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': detail.yoy_direction === 'up', 'glyphicon-arrow-down': detail.yoy_direction === 'down', 'glyphicon-minus': detail.yoy_direction === 'flat'}"></i>{{detail.yoy_percent | number:2}}%</span></td></tr></tbody></table></td></tr>
            <tr ng-repeat-start="row in salesWeekly" ng-class="{'dashboard-monitoring-current': row.is_current}">
              <td class="week-label">Minggu {{row.week}}<span class="sub">{{row.period_start | date:'dd MMM'}} - {{row.period_end | date:'dd MMM yyyy'}}<span ng-if="row.is_current"> · Data s/d {{row.current_period_end | date:'dd MMM yyyy'}}</span></span></td>
              <td class="money"><span ng-if="row.current === null">-</span><span ng-if="row.current !== null">{{row.current | currency:'Rp.'}}</span></td>
              <td class="money">{{row.previous_month | currency:'Rp.'}}</td>
              <td class="change"><span ng-if="row.mom_percent === null">-</span><span ng-if="row.mom_percent !== null" class="dashboard-monitoring-change" ng-class="row.mom_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': row.mom_direction === 'up', 'glyphicon-arrow-down': row.mom_direction === 'down', 'glyphicon-minus': row.mom_direction === 'flat'}"></i>{{row.mom_percent | number:2}}%</span></td>
              <td class="money">{{row.previous_year | currency:'Rp.'}}</td>
              <td class="change"><span ng-if="row.yoy_percent === null">-</span><span ng-if="row.yoy_percent !== null" class="dashboard-monitoring-change" ng-class="row.yoy_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': row.yoy_direction === 'up', 'glyphicon-arrow-down': row.yoy_direction === 'down', 'glyphicon-minus': row.yoy_direction === 'flat'}"></i>{{row.yoy_percent | number:2}}%</span></td>
              <td class="text-center"><button type="button" class="btn btn-link btn-xs" ng-click="toggleSalesDetails(row)"><i class="glyphicon" ng-class="row.expanded ? 'glyphicon-chevron-up' : 'glyphicon-chevron-down'"></i> {{row.expanded ? 'Sembunyikan' : 'Detail outlet'}}</button></td>
            </tr>
            <tr ng-repeat-end ng-if="row.expanded"><td colspan="7" class="dashboard-monitoring-sales-detail"><table class="table table-condensed"><thead><tr><th>Outlet</th><th>Omzet Minggu Ini</th><th>Bulan Lalu</th><th>Naik/Turun</th><th>Bulan Sama Tahun Lalu</th><th>Naik/Turun</th></tr></thead><tbody><tr ng-repeat="detail in row.details"><td>{{detail.outlet_name}}</td><td class="money"><span ng-if="detail.current === null">-</span><span ng-if="detail.current !== null">{{detail.current | currency:'Rp.'}}</span></td><td class="money">{{detail.previous_month | currency:'Rp.'}}</td><td class="change"><span ng-if="detail.mom_percent === null">-</span><span ng-if="detail.mom_percent !== null" class="dashboard-monitoring-change" ng-class="detail.mom_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': detail.mom_direction === 'up', 'glyphicon-arrow-down': detail.mom_direction === 'down', 'glyphicon-minus': detail.mom_direction === 'flat'}"></i>{{detail.mom_percent | number:2}}%</span></td><td class="money">{{detail.previous_year | currency:'Rp.'}}</td><td class="change"><span ng-if="detail.yoy_percent === null">-</span><span ng-if="detail.yoy_percent !== null" class="dashboard-monitoring-change" ng-class="detail.yoy_direction"><i class="glyphicon" ng-class="{'glyphicon-arrow-up': detail.yoy_direction === 'up', 'glyphicon-arrow-down': detail.yoy_direction === 'down', 'glyphicon-minus': detail.yoy_direction === 'flat'}"></i>{{detail.yoy_percent | number:2}}%</span></td></tr></tbody></table></td></tr>
            <tr ng-if="salesWeekly.length === 0"><td colspan="7" class="text-center text-muted">Belum ada data omzet.</td></tr>
          </tbody>
        </table>
      </div>

      <div ng-if="activeTab === 'snapshot' && !loading" class="dashboard-monitoring-summary">
        <div class="dashboard-monitoring-kpi"><div class="dashboard-monitoring-kpi-label">Cakupan monitoring</div><div class="dashboard-monitoring-kpi-value">Semua Outlet</div></div>
        <div class="dashboard-monitoring-kpi"><div class="dashboard-monitoring-kpi-label">Minggu aktif</div><div class="dashboard-monitoring-kpi-value">{{currentWeek ? 'Minggu ' + currentWeek : 'Tidak ada'}}</div></div>
        <div class="dashboard-monitoring-kpi"><div class="dashboard-monitoring-kpi-label">Target rasio utang / inventory</div><div class="dashboard-monitoring-kpi-value">{{targetPercent | number:2}}%</div></div>
      </div>

      <div ng-if="activeTab === 'snapshot' && loading" class="dashboard-monitoring-loading"><i class="glyphicon glyphicon-refresh"></i> Memuat snapshot monitoring...</div>
      <div ng-if="activeTab === 'snapshot' && !loading" class="dashboard-monitoring-table-wrap">
        <table class="table table-striped table-hover dashboard-monitoring-table">
          <thead><tr><th>Tanggal Review</th><th>Inventory (Modal)</th><th>Utang Supplier</th><th>Overdue (Jatuh Tempo)</th><th>Rasio Overdue</th><th>Rasio Hutang terhadap Inventory</th><th>Status Risiko</th></tr></thead>
          <tbody>
            <tr ng-repeat-start="row in rows" ng-class="{'dashboard-monitoring-current': row.is_current}">
              <td class="review-date">{{row.review_label}}<span class="sub">Minggu {{row.week}} · {{row.period_start | date:'dd MMM'}} - {{row.period_end | date:'dd MMM yyyy'}}</span><span class="sub" ng-if="row.is_current">Data s/d {{row.data_as_of_label}}</span></td>
              <td class="money"><span ng-if="row.inventory_value === null">-</span><span ng-if="row.inventory_value !== null">{{row.inventory_value | currency:'Rp.'}}</span><span class="sub" ng-if="row.inventory_value !== null">{{row.inventory_snapshot_count}} snapshot · {{row.inventory_latest_snapshot | date:'dd MMM yyyy'}}</span><span class="sub" ng-if="row.snapshot_source">{{row.snapshot_source}}</span></td>
              <td class="money"><span ng-if="row.is_future">-</span><span ng-if="!row.is_future"><button type="button" class="dashboard-monitoring-detail-trigger" ng-click="toggleDetails(row, 'debt')">{{row.supplier_debt | currency:'Rp.'}}</button><span class="sub">{{row.po_count}} PO belum lunas</span></span></td>
              <td class="money"><span ng-if="row.is_future">-</span><span ng-if="!row.is_future"><button type="button" class="dashboard-monitoring-detail-trigger" ng-click="toggleDetails(row, 'overdue')">{{row.overdue_amount | currency:'Rp.'}}</button><span class="sub">{{row.overdue_po_count}} PO overdue</span></span></td>
              <td class="ratio">{{row.overdue_ratio === null ? '-' : (row.overdue_ratio | number:2) + '%'}}</td>
              <td class="ratio">{{row.debt_inventory_ratio === null ? '-' : (row.debt_inventory_ratio | number:2) + '%'}}</td>
              <td><span class="dashboard-monitoring-status" ng-class="{'safe': row.risk_status === 'Aman', 'risk': row.risk_status === 'Risiko Tinggi', 'check': row.risk_status === 'Perlu Cek', 'empty': !row.risk_status}">{{row.risk_status || 'Belum ada data'}}</span></td>
            </tr>
            <tr class="dashboard-monitoring-detail-row" ng-repeat-end ng-if="row.detailType">
              <td colspan="7">
                <div ng-if="row.detailLoading" class="text-muted"><i class="glyphicon glyphicon-refresh"></i> Memuat detail...</div>
                <div ng-if="!row.detailLoading && row.detailRows.length === 0" class="text-muted">Tidak ada transaksi untuk kategori ini.</div>
                <table class="table table-condensed dashboard-monitoring-detail-table" ng-if="!row.detailLoading && row.detailRows.length">
                  <thead><tr><th>PO</th><th>Supplier</th><th class="text-right">Nilai</th><th>Receiving / ETA</th><th>TOP</th><th>Jatuh Tempo</th><th>Status</th></tr></thead>
                  <tbody><tr ng-repeat="detail in row.detailRows"><td>{{detail.po_code}}</td><td>{{detail.supplier_name}}</td><td class="text-right">{{detail.amount | currency:'Rp.'}}</td><td>{{detail.receiving_date || '-'}}<span class="sub" ng-if="detail.eta_date">ETA {{detail.eta_date}}</span></td><td>{{detail.top_days ? detail.top_days + ' hari' : '-'}}</td><td>{{detail.due_date || '-'}}</td><td><span class="dashboard-monitoring-status" ng-class="{'risk': detail.is_overdue == 1, 'safe': detail.is_overdue != 1}">{{detail.is_overdue == 1 ? 'Overdue' : 'Belum jatuh tempo'}}</span></td></tr></tbody>
                </table>
              </td>
            </tr>
            <tr ng-if="rows.length === 0"><td colspan="7" class="text-center text-muted">Belum ada snapshot pada periode ini.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
