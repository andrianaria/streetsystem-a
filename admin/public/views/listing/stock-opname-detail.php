<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php"); ?>
<style>
  .stock-opname-detail .panel-body { padding:20px; }
  .stock-opname-detail-header { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
  .stock-opname-detail-title { color:#1f2937; font-size:18px; font-weight:800; margin:0 0 5px; }
  .stock-opname-detail-subtitle { color:#6b7280; font-size:12px; }
  .stock-opname-detail-filter { max-width:440px; }
  .stock-opname-detail-filter label { display:block; color:#697586; font-size:11px; font-weight:700; letter-spacing:.04em; margin-bottom:6px; text-transform:uppercase; }
  .stock-opname-detail-table-wrap { border:1px solid #dfe6ef; border-radius:8px; overflow-x:auto; }
  .stock-opname-detail-table { min-width:900px; margin:0; }
  .stock-opname-detail-table th { white-space:nowrap; font-size:11px; text-transform:uppercase; letter-spacing:.03em; }
  .stock-opname-detail-table td { vertical-align:middle; }
</style>
<div class="stock-opname-detail" style="height:100%;margin:0 0 0 5px;">
  <?php echo_err(); echo_res(); ?>
  <div class="panel panel-default">
    <div class="panel-heading"><h1 class="panel-title">Detail Stock Opname</h1></div>
    <div class="panel-body">
      <div class="stock-opname-detail-header">
        <div>
          <h2 class="stock-opname-detail-title">Stock Opname #{{stockId}}</h2>
          <div class="stock-opname-detail-subtitle">{{(stock.date_of_stock_taking || stock.stock_date) | date:'dd MMM yyyy'}} · {{stock.status || '-'}} · {{stock.type || '-'}}</div>
        </div>
        <div class="stock-opname-detail-filter">
          <label>Cari produk</label>
          <input type="search" class="form-control" ng-model="query" placeholder="Nama produk, supplier, atau keterangan...">
        </div>
      </div>
      <div style="margin-bottom:12px;">
        <button type="button" class="btn btn-default" ng-click="back()"><i class="glyphicon glyphicon-arrow-left"></i> Kembali ke history</button>
        <span class="text-muted" style="margin-left:10px;" ng-if="loading">Memuat detail...</span>
        <span class="text-muted" style="margin-left:10px;" ng-if="!loading">{{filteredItems().length}} item ditemukan</span>
      </div>
      <div class="alert alert-danger" ng-if="error">{{error}}</div>
      <div class="row" ng-if="!loading && stock" style="margin:0 -6px 16px;">
        <div class="col-xs-12 col-sm-4" style="padding:6px;"><div style="height:100%; min-height:94px; border:1px solid #dbeafe; border-radius:10px; padding:14px; background:#f8fbff;"><div class="text-muted" style="font-size:11px; text-transform:uppercase;">Total Inventory</div><div style="font-size:22px; font-weight:800; margin-top:7px;">{{stock.total_value | currency:'Rp.'}}</div><div class="text-muted" style="font-size:11px;">Nilai stock opname</div></div></div>
        <div class="col-xs-12 col-sm-4" style="padding:6px;"><div style="height:100%; min-height:94px; border:1px solid #e2e8f0; border-radius:10px; padding:14px; background:#fff;"><div class="text-muted" style="font-size:11px; text-transform:uppercase;">Total Item</div><div style="font-size:22px; font-weight:800; margin-top:7px;">{{items.length}}</div><div class="text-muted" style="font-size:11px;">Item stock opname</div></div></div>
      </div>
      <h3 ng-if="!loading" style="font-size:15px; font-weight:800; margin:0 0 10px;">Detail Item Inventory</h3>
      <div class="stock-opname-detail-table-wrap" ng-if="!loading" style="margin-bottom:20px;">
        <table class="table table-striped custom-table stock-opname-detail-table">
          <thead><tr><th>No</th><th>Produk</th><th>Unit</th><th>Supplier</th><th>Stok</th><th class="text-right">Value</th><th>Keterangan</th></tr></thead>
          <tbody>
            <tr ng-repeat="item in filteredItems()"><td>{{$index + 1}}</td><td><strong>{{item.product || '-'}}</strong></td><td>{{item.unit || '-'}}</td><td>{{item.supplier || '-'}}</td><td>{{item.stock || 0}}</td><td class="text-right">{{item.value | currency:'Rp.'}}</td><td>{{item.remarks || '-'}}</td></tr>
            <tr ng-if="!filteredItems().length"><td colspan="7" class="text-center text-muted" style="padding:24px;">Item tidak ditemukan.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
