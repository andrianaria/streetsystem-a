<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php"); ?>
<style>
  .purchasing-budget-page{color:#253247;margin:0 0 0 5px}
  .purchasing-budget-page .panel-heading{padding:17px 18px}
  .purchasing-budget-page .panel-title{font-size:18px}
  .purchasing-budget-subtitle{display:block;color:#7c8798;font-size:12px;margin-top:5px}
  .purchasing-budget-toolbar{background:#f7faff;border:1px solid #dfe8f5;padding:16px;margin-bottom:18px}
  .purchasing-budget-field label{display:block;color:#697586;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.25px;margin-bottom:6px}
  .purchasing-budget-field .form-control{height:35px}
  .purchasing-budget-actions{display:flex;align-items:flex-end;gap:8px;height:61px}
  .purchasing-budget-actions .btn{white-space:nowrap}
  .purchasing-budget-note{font-size:12px;color:#64748b;margin:8px 0 18px}
  .purchasing-budget-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:18px}
  .purchasing-budget-kpi{border:1px solid #dfe5ee;border-top:3px solid #2563eb;background:#fff;padding:13px 15px;min-height:86px}
  .purchasing-budget-kpi:nth-child(2){border-top-color:#d97706}.purchasing-budget-kpi:nth-child(3){border-top-color:#159570}
  .purchasing-budget-kpi-label{color:#697586;font-size:11px;text-transform:uppercase;letter-spacing:.2px}
  .purchasing-budget-kpi-value{font-size:20px;font-weight:700;margin-top:8px;white-space:nowrap}
  .purchasing-budget-table-wrap{border:1px solid #dfe5ee;overflow-x:auto;background:#fff}
  .purchasing-budget-table{min-width:1500px;margin:0}
  .purchasing-budget-table th{font-size:10px;text-transform:uppercase;letter-spacing:.2px;white-space:normal;vertical-align:middle;background:#f7f9fc}
  .purchasing-budget-table th .th-line{display:block;line-height:1.35}
  .purchasing-budget-table td{font-size:12px;vertical-align:middle}
  .purchasing-budget-table .po-group-start{border-left:2px solid #cbd5e1!important}
  .purchasing-budget-table tr.purchasing-budget-current td{background:#ecfdf3!important;border-top:2px solid #22a06b;border-bottom:2px solid #22a06b}
  .purchasing-budget-table tr.purchasing-budget-current td:first-child{border-left:4px solid #16a34a}
  .purchasing-budget-table .money{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
  .purchasing-budget-table .week-cell{font-weight:700;white-space:nowrap}
  .purchasing-budget-table .sub{display:block;color:#8a96a8;font-size:10px;margin-top:3px}
  .purchasing-budget-table .muted-cell{color:#9aa5b5;text-align:center}
  .purchasing-budget-status{display:inline-block;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;white-space:nowrap}
  .purchasing-budget-status.done{background:#e9f8f0;color:#16734a}.purchasing-budget-status.open{background:#fff4df;color:#a16207}
  .purchasing-budget-total td{background:#eef4ff!important;border-top:2px solid #2563eb;font-weight:700}
  .purchasing-budget-total .sub{font-weight:400}
  .purchasing-budget-over{color:#b91c1c;font-weight:700}.purchasing-budget-under{color:#16734a;font-weight:700}
  .purchasing-budget-remaining{margin:0 0 18px;padding:12px 15px;border:1px solid #b8e5cb;border-left:4px solid #16a34a;background:#ecfdf3;color:#166534;font-size:12px}
  .purchasing-budget-remaining.over{border-color:#fecaca;border-left-color:#dc2626;background:#fef2f2;color:#b91c1c}
  .purchasing-budget-remaining-title{display:block;font-weight:700;margin-bottom:5px}.purchasing-budget-remaining-line{display:inline-block;margin-right:22px}
  .purchasing-budget-remaining-line strong{font-variant-numeric:tabular-nums}
  .purchasing-budget-loading{padding:28px;text-align:center;color:#697586}
  @media(max-width:900px){.purchasing-budget-summary{grid-template-columns:1fr 1fr}.purchasing-budget-actions{height:auto;margin-top:10px}}
  @media(max-width:520px){.purchasing-budget-summary{grid-template-columns:1fr}}
</style>

<div class="purchasing-budget-page">
  <?php echo_err(); echo_res(); ?>
  <div class="panel panel-default">
    <div class="panel-heading">
      <h1 class="panel-title">Purchasing Budget</h1>
      <span class="purchasing-budget-subtitle">Atur batas pembelian berdasarkan omzet Sales Order dan pantau PO per minggu.</span>
    </div>
    <div class="panel-body">
      <div class="purchasing-budget-toolbar">
        <div class="row">
          <div class="col-sm-4 purchasing-budget-field">
            <label for="purchasing-budget-month">Bulan analisa</label>
            <div class="input-group">
              <input id="purchasing-budget-month" type="text" class="form-control" datepicker-popup="MM-yyyy" datepicker-mode="month" min-mode="month" ng-model="model.month" is-open="monthPickerOpen" close-text="Tutup" show-button-bar="false" ng-change="changeMonth()">
              <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openMonth($event)" aria-label="Pilih bulan"><i class="glyphicon glyphicon-calendar"></i></button></span>
            </div>
          </div>
          <div class="col-sm-3 purchasing-budget-field">
            <label for="purchasing-budget-percent">Budget dari pembanding</label>
            <div class="input-group">
              <input id="purchasing-budget-percent" type="number" min="0" max="300" step="0.01" class="form-control" ng-model="model.budgetPercent">
              <span class="input-group-addon">%</span>
            </div>
          </div>
          <div class="col-sm-5 purchasing-budget-actions">
            <button type="button" class="btn btn-primary" ng-click="saveBudget()" ng-disabled="saving"><i class="glyphicon glyphicon-floppy-disk"></i> {{saving ? 'Menyimpan...' : 'Simpan Persentase'}}</button>
            <button type="button" class="btn btn-default" ng-click="load()" ng-disabled="loading"><i class="glyphicon glyphicon-refresh"></i> Muat Ulang</button>
          </div>
        </div>
      </div>

      <div class="purchasing-budget-note">
        Analisa untuk <strong>{{monthLabel}}</strong>. Omzet SO menggunakan <strong>subtotal nett tanpa shipping</strong>; nilai PO menggunakan total PO. Budget dihitung sebesar <strong>{{budgetPercent | number:2}}%</strong> dari pembanding.
      </div>

      <div class="purchasing-budget-summary" ng-if="!loading">
        <div class="purchasing-budget-kpi"><div class="purchasing-budget-kpi-label">Pembanding bulan lalu</div><div class="purchasing-budget-kpi-value">{{previousMonthLabel}}</div></div>
        <div class="purchasing-budget-kpi"><div class="purchasing-budget-kpi-label">Minggu aktif</div><div class="purchasing-budget-kpi-value">{{currentWeek ? 'Minggu ' + currentWeek : 'Tidak ada'}}</div></div>
        <div class="purchasing-budget-kpi"><div class="purchasing-budget-kpi-label">Persentase budget</div><div class="purchasing-budget-kpi-value">{{budgetPercent | number:2}}%</div></div>
      </div>

      <div class="purchasing-budget-remaining" ng-if="!loading && currentBudget && (currentBudget.remaining_budget_last_month !== null || currentBudget.remaining_budget_previous_week !== null)" ng-class="{'over': (currentBudget.remaining_budget_last_month !== null && currentBudget.remaining_budget_last_month < 0) || (currentBudget.remaining_budget_previous_week !== null && currentBudget.remaining_budget_previous_week < 0)}">
        <span class="purchasing-budget-remaining-title">Sisa budget belanja minggu ini · Minggu {{currentBudget.week}}</span>
        <span class="purchasing-budget-remaining-line" ng-if="currentBudget.remaining_budget_last_month !== null">vs bulan lalu: <strong>{{currentBudget.remaining_budget_last_month | currency:'Rp.'}}</strong></span>
        <span class="purchasing-budget-remaining-line" ng-if="currentBudget.remaining_budget_previous_week !== null">vs minggu lalu: <strong>{{currentBudget.remaining_budget_previous_week | currency:'Rp.'}}</strong></span>
      </div>

      <div class="purchasing-budget-loading" ng-if="loading"><i class="glyphicon glyphicon-refresh"></i> Memuat analisa Purchasing Budget...</div>
      <div class="purchasing-budget-table-wrap" ng-if="!loading">
        <table class="table table-striped table-hover purchasing-budget-table">
          <thead>
            <tr>
              <th rowspan="2">Minggu</th>
              <th rowspan="2">Minggu Lalu</th>
              <th rowspan="2">Bulan Lalu</th>
              <th rowspan="2">SO Minggu Ini</th>
              <th colspan="2" class="text-center">Budget Target</th>
              <th colspan="3" class="text-center po-group-start">PO Minggu Ini</th>
              <th rowspan="2">Status</th>
            </tr>
            <tr>
              <th><span class="th-line">{{budgetPercent | number:2}}%</span><span class="th-line">dari bulan lalu</span></th><th><span class="th-line">{{budgetPercent | number:2}}%</span><span class="th-line">dari minggu lalu</span></th><th class="po-group-start"><span class="th-line">Total PO</span></th><th><span class="th-line">% vs budget</span><span class="th-line">bulan lalu</span></th><th><span class="th-line">% vs budget</span><span class="th-line">minggu lalu</span></th>
            </tr>
          </thead>
          <tbody>
            <tr class="purchasing-budget-total" ng-if="total">
              <td class="week-cell">TOTAL<span class="sub">Akumulasi seluruh minggu</span></td>
              <td class="money">{{total.previous_week_sales | currency:'Rp.'}}<span class="sub">Total pembanding minggu lalu</span></td>
              <td class="money">{{total.last_month_sales | currency:'Rp.'}}<span class="sub">Total pembanding bulan lalu</span></td>
              <td class="money" ng-class="{'muted-cell': total.current_sales === null}"><span ng-if="total.current_sales === null">-</span><span ng-if="total.current_sales !== null">{{total.current_sales | currency:'Rp.'}}</span><span class="sub" ng-if="total.current_sales !== null">{{total.current_order_count}} SO</span></td>
              <td class="money">{{total.budget_last_month | currency:'Rp.'}}<span class="sub">Total budget bulan lalu</span></td>
              <td class="money">{{total.budget_previous_week | currency:'Rp.'}}<span class="sub">Total budget minggu lalu</span></td>
              <td class="money po-group-start" ng-class="{'muted-cell': total.current_po === null}"><span ng-if="total.current_po === null">-</span><span ng-if="total.current_po !== null">{{total.current_po | currency:'Rp.'}}</span><span class="sub" ng-if="total.current_po !== null">{{total.current_po_count}} PO</span></td>
              <td class="money" ng-class="{'purchasing-budget-over': total.current_po_percent_last_month_budget > 100, 'purchasing-budget-under': total.current_po_percent_last_month_budget !== null && total.current_po_percent_last_month_budget <= 100}">{{total.current_po_percent_last_month_budget === null ? '-' : (total.current_po_percent_last_month_budget | number:1) + '%'}}</td>
              <td class="money" ng-class="{'purchasing-budget-over': total.current_po_percent_previous_week_budget > 100, 'purchasing-budget-under': total.current_po_percent_previous_week_budget !== null && total.current_po_percent_previous_week_budget <= 100}">{{total.current_po_percent_previous_week_budget === null ? '-' : (total.current_po_percent_previous_week_budget | number:1) + '%'}}</td>
              <td><span class="purchasing-budget-status" ng-class="{'done': total.budget_status.indexOf('Dalam budget') === 0, 'open': total.budget_status.indexOf('Melebihi') === 0 || total.budget_status.indexOf('Belum') === 0}">{{total.budget_status}}</span></td>
            </tr>
            <tr ng-repeat="row in rows" ng-class="{'purchasing-budget-current': row.is_current}">
              <td class="week-cell">Minggu {{row.week}}</td>
              <td class="money">{{row.previous_week_sales | currency:'Rp.'}}<span class="sub">{{row.previous_period}}</span><span class="sub">{{row.previous_week_order_count}} SO</span></td>
              <td class="money">{{row.last_month_sales | currency:'Rp.'}}<span class="sub">{{row.last_month_period}}</span><span class="sub">{{row.last_month_order_count}} SO</span></td>
              <td class="money" ng-class="{'muted-cell': row.current_sales === null}"><span ng-if="row.current_sales === null">-</span><span ng-if="row.current_sales !== null">{{row.current_sales | currency:'Rp.'}}</span><span class="sub">{{row.current_sales_period || row.period}}</span><span class="sub" ng-if="row.current_sales !== null">{{row.current_order_count}} SO</span></td>
              <td class="money">{{row.budget_last_month | currency:'Rp.'}}</td>
              <td class="money">{{row.budget_previous_week | currency:'Rp.'}}</td>
              <td class="money po-group-start" ng-class="{'muted-cell': row.current_po === null}">{{row.current_po === null ? '-' : (row.current_po | currency:'Rp.')}}<span class="sub" ng-if="row.current_po !== null">{{row.current_po_count}} PO</span></td>
              <td class="money" ng-class="{'purchasing-budget-over': row.current_po_percent_last_month_budget > 100, 'purchasing-budget-under': row.current_po_percent_last_month_budget !== null && row.current_po_percent_last_month_budget <= 100}">{{row.current_po_percent_last_month_budget === null ? '-' : (row.current_po_percent_last_month_budget | number:1) + '%'}}</td>
              <td class="money" ng-class="{'purchasing-budget-over': row.current_po_percent_previous_week_budget > 100, 'purchasing-budget-under': row.current_po_percent_previous_week_budget !== null && row.current_po_percent_previous_week_budget <= 100}">{{row.current_po_percent_previous_week_budget === null ? '-' : (row.current_po_percent_previous_week_budget | number:1) + '%'}}</td>
              <td><span class="purchasing-budget-status" ng-class="{'done': row.is_complete, 'open': !row.is_complete}">{{row.status}}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
