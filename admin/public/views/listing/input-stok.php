<?php
include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>

<div class="input-stock-page">
<?php
    echo_err();
    echo_res();
?>
<style>
  .input-stock-page { padding:20px; }
  .input-stock-toolbar {
    display:grid;
    grid-template-columns:minmax(0,1fr) minmax(0,1fr);
    grid-template-areas:"outlet date" "time action";
    gap:16px;
    align-items:end;
    padding:16px;
    margin:0 0 18px;
    border:1px solid #dfe6ef;
    border-radius:10px;
    background:#f7f9fc;
  }
  .input-stock-outlet { grid-area:outlet; min-width:0; }
  .input-stock-date-field { grid-area:date; min-width:0; }
  .input-stock-time-field { grid-area:time; min-width:0; }
  .input-stock-action { grid-area:action; white-space:nowrap; }
  .input-stock-label { display:block; color:#697586; font-size:11px; font-weight:700; letter-spacing:.04em; margin-bottom:6px; text-transform:uppercase; }
  .input-stock-outlet select { width:100%; height:38px; }
  .input-stock-datetime-fields { display:grid; grid-template-columns:minmax(250px,1fr) minmax(180px,.75fr); gap:16px; }
  .input-stock-time-selects { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
  .input-stock-date-field .input-group { max-width:none !important; margin:0; }
  .input-stock-date-field .form-control, .input-stock-time-field select { height:38px; }
  .input-stock-save { margin-top:10px; }
  .input-stock-action .btn { height:38px; border-radius:8px; font-weight:700; }
  .input-stock-action .text-muted { display:block; max-width:220px; white-space:normal; margin-top:7px; font-size:11px; }
  .input-stock-content { padding:0; }
  .input-stock-instructions { padding:12px 14px; margin-bottom:14px; border:1px solid #dbeafe; border-radius:8px; background:#f8fbff; color:#536176; font-size:12px; line-height:1.55; }
  .input-stock-list-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin:0 0 12px; }
  .input-stock-search { width:300px; max-width:100%; height:38px; }
  .input-stock-summary { color:#697586; font-size:12px; }
  .input-stock-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0 0 14px; }
  .input-stock-actions .btn { border-radius:8px; font-weight:700; }
  @media(max-width:900px) {
    .input-stock-toolbar { grid-template-columns:1fr 1fr; }
  }
  @media(max-width:600px) {
    .input-stock-page { padding:14px; }
    .input-stock-toolbar { display:grid; grid-template-columns:1fr; grid-template-areas:"outlet" "date" "time" "action"; }
    .input-stock-outlet, .input-stock-date-field, .input-stock-time-field, .input-stock-action { min-width:0; width:100%; }
    .input-stock-datetime-fields { grid-template-columns:1fr; gap:10px; }
  }
</style>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Input Stock </h1>
        </div>

        <div class="panel-body">
	        <div class="input-stock-toolbar">
	            <div class="input-stock-outlet">
	                <label class="input-stock-label">Outlet</label>
	                <select ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet"
	                        ng-options="x.id as x.name for x in outletList track by x.id"></select>
	            </div>

	            <div class="input-stock-date-field">
	                        <label class="input-stock-label">Tanggal stock taking</label>
	                        <p class="input-group" style="max-width:250px">
	                            <input type="text"
	                                   class="form-control"
	                                   datepicker-popup="yyyy-MM-dd"
	                                   ng-model="model.stockTakingDate"
	                                   is-open="datepicker.openedStockTakingDate"
	                                   ng-disabled="stockStatus == 'PUBLISHED'"
	                                   ng-required="true"
	                                   close-text="Close"
	                                   show-button-bar="false"
	                                   required="">
	                            <span class="input-group-btn">
	                                <button type="button" class="btn btn-default" ng-click="openStockTakingDate($event)"><i class="glyphicon glyphicon-calendar"></i></button>
	                            </span>
	                        </p>
	            </div>

	            <div class="input-stock-time-field">
	                        <label class="input-stock-label">Waktu stock taking (24h)</label>
	                        <div class="input-stock-time-selects">
	                            <div>
	                                <select class="form-control" ng-model="model.stockTakingHour" ng-options="h for h in hours" ng-change="onStockTakingTimeChange()" ng-disabled="stockStatus == 'PUBLISHED'"></select>
	                            </div>
	                            <div>
	                                <select class="form-control" ng-model="model.stockTakingMinute" ng-options="m for m in minutes" ng-change="onStockTakingTimeChange()" ng-disabled="stockStatus == 'PUBLISHED'"></select>
	                            </div>
	                        </div>

	                <div class="input-stock-save">
	                    <button class="btn btn-primary" ng-if="fillStock && stockStatus == 'DRAFT'" ng-click="saveStockTakingDateTime()">Simpan</button>
	                </div>
	            </div>

	            <div class="input-stock-action">
	                <button class="btn btn-primary" ng-if="!(fillStock && stockStatus == 'DRAFT')" ng-click="createStock(true)"><i class="glyphicon glyphicon-plus"></i> Isi stok</button>
	                <div ng-if="fillStock && stockStatus == 'DRAFT'" class="text-muted">
	                    Publish / Kirim dahulu stok untuk membuat data stok baru.
	                </div>
	                <!--<button class="btn btn-default" ng-click="createStock(true)">Isi Stok Akhir Bulan</button>-->
	            </div>
	        </div>
	        <div class="col-sm-12 input-stock-content" ng-if="fillStock">
	            <div class="input-stock-instructions"><strong>Instruksi</strong><br>
	            1.Hanya masukkan angka di Stok ( Misal : 1, 0.5, 0.1 - Gunakan titik untuk koma).<br>
	            2.Kirim dahulu data stok saat ini, untuk mengisi stok kembali. Tombol kirim akan mengirim data
	              stok ke owner.<br>
	            </div>
            <div class="input-stock-list-toolbar">
            <input type="text" ng-model="qcksearch.query" class="form-control input-stock-search"
                   placeholder="Quick search" >
            <span class="input-stock-summary">
                Displaying {{(ingredients|filter:searchIngredient).length}} of {{ingredients.length}} row(s)
            </span>
            </div>
        </div>
        <br/>
		        <div class="col-sm-12" ng-if="fillStock && ingredients.length > 0">
		            <h2>Inventory Value:  {{totalValue | currency:"Rp." }} </h2>
		            <span ng-if="stockStatus == 'DRAFT'">Status: DRAFT</span>
		            <span ng-if="stockStatus == 'PUBLISHED'">Status: PUBLISHED</span>
		        </div>
		        <div class="col-sm-12 input-stock-actions" ng-if="fillStock && ingredients.length > 0">
		            <button class="btn btn-default" ng-click="emailOwner()">Kirim</button>
		            <button class="btn btn-primary" ng-if="stockStatus == 'DRAFT'" ng-click="publishStock()">Publish</button>
		            <button class="btn btn-danger" ng-if="stockStatus == 'DRAFT'" ng-click="deleteDraft()">Delete Draft</button>
		            <button class="btn btn-default" ng-click="viewRecommendation()">Lihat Rekomendasi</button>
		        </div>
		        <div class="col-sm-12" ng-if="fillStock && ingredients.length > 0">
		          <table st-table="ingredients" st-safe-src="ingredients_st"
		                   class="table table-striped custom-table md-padding">
	                <thead>
	                <tr>
	                    <th st-skip-natural="true" st-sort="product">Produk</th>
	                    <th st-skip-natural="true" st-sort="stock">Stok</th>
	                    <th st-skip-natural="true" st-sort="unit">Unit</th>
	                    <!--<th st-skip-natural="true" st-sort="notes">Catatan</th>-->
                    <th st-skip-natural="true" st-sort="remarks">Keterangan</th>
                    <th st-skip-natural="true" st-sort="harga">Harga</th>
                    <th st-skip-natural="true" st-sort="value">Value</th>
	                </tr>
	                </thead>
	                <tbody>
	                <tr ng-repeat="ingredient in ingredients | filter:searchIngredient">
	                    <td>{{ingredient.product}}</td>
	                    <td class="m-w-200">
	                       <input
	                           type="number"
	                           ng-model="ingredient.stock"
	                           ng-blur="saveStock(ingredient)"
	                           ng-disabled="stockStatus == 'PUBLISHED'"
	                           class="form-control"
	                           style="width:80px;" min="0" only-digits>
	                    </td>
                    <td>{{ingredient.unit}}</td>
                    <!--<td>{{ingredient.remarks}}</td>-->
	                    <td class="m-w-200">
	                        <input
	                            type="text"
	                            ng-model="ingredient.catatan"
	                            ng-blur="saveRemarks(ingredient)"
	                            ng-disabled="stockStatus == 'PUBLISHED'"
	                            class="form-control"
	                            >
	                    </td>
                    <td>{{ingredient.price | currency:"Rp." }}</td>
                    <td>{{ ingredient.value | currency:"Rp." }}</td>
                </tr>
                </tbody>
	            </table>
	            </div>
        </div>
    </div>
</div>
