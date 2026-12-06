<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php"); ?>
<style>
  .warehouse-page{color:#253247}
  .warehouse-page .panel-heading{padding:17px 18px}
  .warehouse-page .panel-heading .panel-title{font-size:18px}
  .warehouse-subtitle{display:block;color:#7c8798;font-size:12px;margin-top:4px}
  .warehouse-toolbar{background:#f7faff;border:1px solid #e2eaf5;padding:15px;margin-bottom:18px}
  .warehouse-field label,.warehouse-download-title{display:block;color:#697586;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.25px;margin-bottom:6px}
  .warehouse-field .form-control,.warehouse-field select{width:100%;height:35px}
  .warehouse-actions{display:flex;gap:8px;align-items:end;height:61px;flex-wrap:wrap}
  .warehouse-actions .btn{white-space:nowrap}
  .warehouse-download{border-top:1px solid #e3eaf4;margin-top:15px;padding-top:13px}
  .warehouse-download .btn{margin-right:6px}
  .warehouse-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:18px}
  .warehouse-kpi{border:1px solid #dfe5ee;border-top:3px solid #2563eb;background:#fff;padding:13px 15px;min-height:88px}
  .warehouse-kpi:nth-child(2){border-top-color:#d97706}.warehouse-kpi:nth-child(3){border-top-color:#159570}.warehouse-kpi:nth-child(4){border-top-color:#7657c8}
  .warehouse-kpi-label{color:#697586;font-size:11px;text-transform:uppercase;letter-spacing:.25px}
  .warehouse-kpi-value{font-size:22px;font-weight:600;color:#1c2738;margin-top:8px;white-space:nowrap;font-variant-numeric:tabular-nums}
  .warehouse-table-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
  .warehouse-table-title{font-size:14px;font-weight:600}.warehouse-table-meta{font-size:12px;color:#7c8798}
  .warehouse-search{max-width:300px}
  .warehouse-table-wrap{border:1px solid #dfe5ee;overflow-x:auto;background:#fff}
  .warehouse-table{min-width:1050px;margin:0}
  .warehouse-table th{font-size:11px;text-transform:uppercase;letter-spacing:.2px;white-space:nowrap}
  .warehouse-table td{font-size:12px}
  .warehouse-table .product{min-width:220px;font-weight:600}
  .warehouse-table .number{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
  .warehouse-loading{padding:22px;text-align:center;color:#697586}
  @media(max-width:900px){.warehouse-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.warehouse-actions{height:auto;margin-top:10px}.warehouse-table-head{align-items:stretch;flex-direction:column}.warehouse-search{max-width:none}}
  @media(max-width:520px){.warehouse-kpis{grid-template-columns:1fr}}
</style>

<div class="warehouse-page" style="height:100%;margin:0 0 0 5px;">
  <?php echo_err(); echo_res(); ?>
  <div class="panel panel-default">
    <div class="panel-heading">
      <h1 class="panel-title">Data Pembelian Bahan Baku</h1>
      <span class="warehouse-subtitle">Pantau penjualan, modal, profit, dan kewajiban supplier berdasarkan periode.</span>
    </div>
    <div class="panel-body">
      <div class="warehouse-toolbar">
        <div class="row">
          <div class="col-sm-4 warehouse-field">
            <label for="warehouse-outlet">Outlet</label>
            <select id="warehouse-outlet" class="form-control" ng-change="changeOutlet()" ng-model="model.outlet" ng-options="x.id as x.name for x in outletList"></select>
          </div>
          <div class="col-sm-2 warehouse-field">
            <label for="warehouse-start">Mulai</label>
            <div class="input-group">
              <input id="warehouse-start" type="text" class="form-control" datepicker-popup="dd-MM-yyyy" ng-model="model.first" is-open="datepicker.openedModel" datepicker-options="dateOptions1" close-text="Tutup" show-button-bar="false" ng-disabled="isNotAdmin()">
              <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openModelStartDate($event)" aria-label="Buka kalender mulai"><i class="glyphicon glyphicon-calendar"></i></button></span>
            </div>
          </div>
          <div class="col-sm-2 warehouse-field">
            <label for="warehouse-end">Sampai</label>
            <div class="input-group">
              <input id="warehouse-end" type="text" class="form-control" datepicker-popup="dd-MM-yyyy" ng-model="model.end" is-open="datepicker.openedEndModel" datepicker-options="dateOptions1" close-text="Tutup" show-button-bar="false" ng-disabled="isNotAdmin()">
              <span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openModelEndDate($event)" aria-label="Buka kalender sampai"><i class="glyphicon glyphicon-calendar"></i></button></span>
            </div>
          </div>
          <div class="col-sm-4 warehouse-actions">
            <button type="button" class="btn btn-primary" ng-click="changeOutlet()"><i class="glyphicon glyphicon-refresh"></i> Update</button>
            <button type="button" class="btn btn-default download-btn" ng-click="downloadReport()"><i class="glyphicon glyphicon-download-alt"></i> Download CSV</button>
          </div>
        </div>
        <div class="warehouse-download">
          <span class="warehouse-download-title">Download laporan stok</span>
          <button type="button" class="btn btn-default btn-sm download-btn" ng-click="downloadStockMovement()"><i class="glyphicon glyphicon-download-alt"></i> Stock Keluar CSV</button>
          <button type="button" class="btn btn-default btn-sm download-btn" ng-click="downloadStockMovementIn()"><i class="glyphicon glyphicon-download-alt"></i> Stock Masuk CSV</button>
        </div>
      </div>

      <div class="warehouse-kpis">
        <div class="warehouse-kpi"><div class="warehouse-kpi-label">Total Penjualan</div><div class="warehouse-kpi-value">{{total_sales | currency:"Rp."}}</div></div>
        <div class="warehouse-kpi"><div class="warehouse-kpi-label">Total Modal</div><div class="warehouse-kpi-value">{{total_base | currency:"Rp."}}</div></div>
        <div class="warehouse-kpi"><div class="warehouse-kpi-label">Total Profit</div><div class="warehouse-kpi-value">{{total_profit | currency:"Rp."}}</div></div>
        <div class="warehouse-kpi"><div class="warehouse-kpi-label">Unpaid Supplier</div><div class="warehouse-kpi-value">{{total_unpaid | currency:"Rp."}}</div></div>
      </div>

      <div class="warehouse-table-head">
        <input type="search" ng-model="qcksearch.query" class="form-control warehouse-search" placeholder="Cari nama produk..." aria-label="Cari produk">
        <div class="warehouse-table-summary"><span class="warehouse-table-title">Ringkasan penjualan bahan baku</span> <span class="warehouse-table-meta" ng-if="!loading">{{(list | filter:searchStock).length}} produk</span><span class="warehouse-table-meta" ng-if="loading">Memuat data...</span></div>
      </div>
      <div class="warehouse-loading" ng-if="loading"><i class="glyphicon glyphicon-refresh"></i> Memuat data pembelian...</div>
      <div class="warehouse-table-wrap" ng-if="!loading">
        <table class="table table-striped table-hover warehouse-table">
          <thead><tr><th>No</th><th>Produk</th><th class="text-right">Qty</th><th class="text-right">Qty Return</th><th class="text-right">Total Qty</th><th class="text-right">Harga Jual</th><th class="text-right">Harga Modal</th><th class="text-right">Total Jual</th><th class="text-right">Total Modal</th><th class="text-right">Total Profit</th></tr></thead>
          <tbody>
            <tr ng-repeat="row in list | filter:searchStock track by $index">
              <td>{{$index + 1}}</td><td class="product">{{row.name}}</td><td class="number">{{row.qty}}</td><td class="number">{{row.return_qty}}</td><td class="number">{{row.total_qty}}</td><td class="number">{{row.unit_price | currency:"Rp."}}</td><td class="number">{{row.base_price | currency:"Rp."}}</td><td class="number">{{row.total_sales | currency:"Rp."}}</td><td class="number">{{row.total_base | currency:"Rp."}}</td><td class="number">{{row.total_profit | currency:"Rp."}}</td>
            </tr>
            <tr ng-if="!list.length"><td colspan="10" class="text-center text-muted">Tidak ada data pada periode ini.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
