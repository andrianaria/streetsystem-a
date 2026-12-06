<?php
include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>
<div style="height:100%;margin: 0px 0px 0px 5px;">
<?php
    echo_err();
    echo_res();
?>
<style>
  .stock-usage-filters {
    display:grid;
    grid-template-columns:minmax(260px, .8fr) minmax(420px, 1.2fr);
    gap:16px;
    align-items:end;
    padding:16px;
    margin-bottom:14px;
    border:1px solid #dfe6ef;
    border-radius:10px;
    background:#f7f9fc;
  }
  .stock-usage-filter-field > label {
    display:block;
    color:#697586;
    font-size:11px;
    font-weight:700;
    letter-spacing:.04em;
    margin-bottom:6px;
    text-transform:uppercase;
  }
  .stock-usage-filter-field .form-control { height:38px; }
  .stock-usage-summary-row { display:flex; flex-wrap:wrap; margin:0 -6px; }
  .stock-usage-summary-row > [class*="col-"] { display:flex; padding:6px; }
  .stock-usage-summary-card {
    width:100%;
    min-height:128px !important;
    height:100%;
    display:flex;
    flex-direction:column;
    justify-content:space-between;
    border:1px solid #dfe6ef !important;
    border-radius:10px !important;
    background:#fff !important;
    padding:14px !important;
  }
  .stock-usage-summary-card .stock-usage-summary-value {
    color:#1f2937;
    font-size:21px !important;
    line-height:1.2;
    margin-top:7px !important;
  }
  .stock-usage-download {
    display:flex;
    justify-content:flex-end;
    margin:18px 0 14px;
  }
  .stock-usage-detail-table { margin-top:0; }
  @media (max-width:800px) {
    .stock-usage-filters { grid-template-columns:1fr; }
  }
</style>
    <div class="panel panel-default">
    <div class="panel-heading">
      <h1 class="panel-title"> Penggunaan Bahan Baku </h1>
    </div>
    <div class="panel-body">
      <div class="col-xs-12 m-b-sm stock-usage-filters">
        <div class="stock-usage-filter-field"> <label>Outlet</label> <p class="input-group" style="max-width:250px; margin-bottom:0;">
            <select class="form-control" style="width:100%;" ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet">
              <option value="">Pilih outlet</option>
              <option ng-repeat="x in outletList" value="{{x.id}}">{{x.name}}</option>
            </select>
          </p>
        </div>
        <div class="stock-usage-filter-field">
          <label>Tanggal</label>
          <div class="form-inline" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <p class="input-group" style="max-width:250px; margin-bottom:0;">
              <input type="text" class="form-control" datepicker-popup="yyyy-MM-dd" ng-model="model.date_start" is-open="datepicker.openedStart" datepicker-options="{{dateOptions}}" ng-required="true" close-text="Close" show-button-bar="false" required="" ng-change="changeOutlet()" ng-blur="changeOutlet()">
              <span class="input-group-btn">
                <button type="button" class="btn btn-default" ng-click="openStartDate($event)">
                  <i class="glyphicon glyphicon-calendar"></i>
                </button>
              </span>
            </p>
            <span style="white-space:nowrap;">s/d</span>
            <p class="input-group" style="max-width:250px; margin-bottom:0;">
              <input type="text" class="form-control" datepicker-popup="yyyy-MM-dd" ng-model="model.date_end" is-open="datepicker.openedEnd" datepicker-options="{{dateOptions}}" ng-required="true" close-text="Close" show-button-bar="false" required="" ng-change="changeOutlet()" ng-blur="changeOutlet()">
              <span class="input-group-btn">
                <button type="button" class="btn btn-default" ng-click="openEndDate($event)">
                  <i class="glyphicon glyphicon-calendar"></i>
                </button>
              </span>
            </p>
          </div>
        </div>
      </div>
      <div class="col-sm-12">
        <ul class="nav nav-tabs">
          <li ng-class="{active: activeTab === 'summary'}"><a href="" ng-click="setTab('summary')">Ringkasan</a></li>
          <li ng-class="{active: activeTab === 'detail'}"><a href="" ng-click="setTab('detail')">Detail stok</a></li>
          <li ng-class="{active: activeTab === 'menu'}"><a href="" ng-click="setTab('menu')">Menu Sold</a></li>
          <li ng-class="{active: activeTab === 'purchase'}"><a href="" ng-click="setTab('purchase')">Pembelian & Pengeluaran</a></li>
        </ul>

        <div class="tab-content" style="padding-top:10px;">
          <div class="tab-pane" ng-class="{active: activeTab === 'summary'}">
            <table st-table="stock_usage" st-safe-src="stock_usage_st" class="table table-striped custom-table md-padding">
              <thead>
                <tr>
                  <th st-skip-natural="true">No</th>
                  <th st-skip-natural="true" st-sort="starting_date">Tanggal stok awal</th>
                  <th st-skip-natural="true" st-sort="end_date">Tanggal stok akhir</th>
                  <th st-skip-natural="true" st-sort="starting_stock">Stock awal</th>
              <th st-skip-natural="true" st-sort="end_stock">Stock akhir</th>
              <th st-skip-natural="true" st-sort="end_stock">Stock spoil</th>
              <th st-skip-natural="true" st-sort="pembelian_stock">Pembelian Stock</th>
              <th st-skip-natural="true" st-sort="pembelian_stock_di_outlet">Pembelian Stock di Outlet</th>
              <th st-skip-natural="true" st-sort="pembelian_operasional_lainnya">Pembelian Operasional lainnya</th>
              <th st-skip-natural="true" st-sort="gross_omzet">Gross omzet (omzet - fee)</th>
              <th st-skip-natural="true" st-sort="nett_omzet">Nett omzet (setelah diskon, PB1, SC, fee)</th>
              <th st-skip-natural="true" st-sort="spoil">Spoil (%)</th>
              <th st-skip-natural="true" st-sort="stock_usage_gross">Penggunaan vs Gross (%)</th>
              <th st-skip-natural="true" st-sort="stock_usage_nett">Penggunaan vs Nett (%)</th>
                </tr>
              </thead>
              <tbody>
                <tr ng-repeat="row in stockUsage">
                    <td>{{$index+1}}</td>
                  <td class="m-w-200">
                    {{row.starting_date | date:'dd MMM yyyy'}}
                  </td>
                  <td>
                    {{row.end_date | date:'dd MMM yyyy'}}
                  </td>
                  <td>
                    {{row.starting_stock | currency:"Rp."}}
                  </td>
                  <td>
                    {{row.end_stock | currency:"Rp."}}
                  </td>
              <td>
                {{row.spoil | currency:"Rp."}}
              </td>
              <td>
                {{row.pembelian_stock | currency:"Rp."}}
              </td>
              <td>
                {{row.pembelian_stock_di_outlet | currency:"Rp."}}
              </td>
              <td>
                {{row.pembelian_operasional_lainnya | currency:"Rp."}}
              </td>
              <td>
                {{row.gross_omzet | currency:"Rp."}}
              </td>
                  <td>
                    {{row.nett_omzet | currency:"Rp."}}
                  </td>
                  <td>
                    {{row.spoil_cost | number:2 }}%
                  </td>
                  <td>
                    {{row.stock_usage_gross | number:2 }}%
                  </td>
                  <td>
                    {{row.stock_usage_nett | number:2 }}%
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="tab-pane" ng-class="{active: activeTab === 'detail'}">
            <div class="text-muted text-center" style="padding:24px;" ng-if="stockDetailLoading">Memuat detail stok...</div>
            <div class="m-b-sm" ng-if="detailStockStartDate || detailStockEndDate">
              <strong>Periode stok:</strong>
              <span ng-if="detailStockStartDate">{{detailStockStartDate | date:'dd MMM yyyy'}}</span>
              <span ng-if="detailStockEndDate"> s/d {{detailStockEndDate | date:'dd MMM yyyy'}}</span>
            </div>
            <div class="m-b-sm" ng-if="stockDetailMeta && stockDetailExtra && stockDetailExtra.totals">
              <div class="row stock-usage-summary-row" style="margin:0 -10px;">
                <div class="col-xs-12 col-sm-6 col-md-3" style="padding:10px;">
                  <div class="stock-usage-summary-card" style="background:#ffffff; color:#111827; border:1px solid #e5e7eb; border-radius:8px; padding:14px; min-height:110px;">
                    <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#6b7280;">Gross Omset (Omset - Fee)</div>
                    <div class="stock-usage-summary-value" style="font-size:22px; font-weight:700; margin-top:8px; color:#111827;">{{stockDetailMeta.gross_omzet | currency:"Rp."}}</div>
                    <div style="font-size:11px; color:#6b7280; margin-top:6px;">Per periode stok</div>
                  </div>
                </div>

                <div class="col-xs-12 col-sm-6 col-md-3" style="padding:10px;">
                  <div class="stock-usage-summary-card" style="background:#ffffff; color:#111827; border:1px solid #e5e7eb; border-radius:8px; padding:14px; min-height:110px;">
                    <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#6b7280;">Nett Omset (Omset - Fee - PB1 - SC)</div>
                    <div class="stock-usage-summary-value" style="font-size:22px; font-weight:700; margin-top:8px; color:#111827;">{{stockDetailMeta.nett_omzet | currency:"Rp."}}</div>
                    <div style="font-size:11px; color:#6b7280; margin-top:6px;">Per periode stok</div>
                  </div>
                </div>

                <div class="col-xs-12 col-sm-6 col-md-3" style="padding:10px;">
                  <div class="stock-usage-summary-card" style="background:#ffffff; color:#111827; border:1px solid #e5e7eb; border-radius:8px; padding:14px; min-height:110px;">
                    <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#6b7280;">Total Penggunaan Stock</div>
                    <div class="stock-usage-summary-value" style="font-size:22px; font-weight:700; margin-top:8px; color:#111827;">
                      {{(stockDetailTotals.penggunaan_value + stockDetailExtra.totals.shipping_charges_total + (stockDetailExtra.totals.supplier_all_varian_value || 0) + (stockDetailExtra.totals.pembelian_stock_di_outlet || 0)) | currency:"Rp."}}
                      <span class="text-muted" ng-if="stockDetailMeta.nett_omzet > 0" style="font-size:18px; font-weight:600;">
                        ({{(((stockDetailTotals.penggunaan_value + stockDetailExtra.totals.shipping_charges_total + (stockDetailExtra.totals.supplier_all_varian_value || 0) + (stockDetailExtra.totals.pembelian_stock_di_outlet || 0)) / stockDetailMeta.nett_omzet) * 100) | number:2}}%)
                      </span>
                    </div>
                    <div style="font-size:11px; color:#6b7280; margin-top:6px;">
                      Total Penggunaan sesuai tabel + Shipping + SUPPLIER All Varian Sayuran / Pcs + Pembelian Stock di Outlet
                    </div>
                  </div>
                </div>

                <div class="col-xs-12 col-sm-6 col-md-3" style="padding:10px;">
                  <div class="stock-usage-summary-card" style="background:#ffffff; color:#111827; border:1px solid #e5e7eb; border-radius:8px; padding:14px; min-height:110px;">
                    <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#6b7280;">Stock Operasional Lainnya</div>
                    <div class="stock-usage-summary-value" style="font-size:22px; font-weight:700; margin-top:8px; color:#111827;">
                      {{(stockDetailExtra.totals.purchases_value_outside_excl_supplier) | currency:"Rp."}}
                      <span class="text-muted" ng-if="stockDetailMeta.nett_omzet > 0" style="font-size:18px; font-weight:600;">
                        ({{(((stockDetailExtra.totals.purchases_value_outside_excl_supplier) / stockDetailMeta.nett_omzet) * 100) | number:2}}%)
                      </span>
                    </div>
                    <div style="font-size:11px; color:#6b7280; margin-top:6px;">
                      Total items di luar ingredients tabel - SUPPLIER All Varian Sayuran / Pcs
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="stock-usage-download">
              <button class="btn btn-primary download-btn" ng-click="downloadDetailStokXls()"><i class="glyphicon glyphicon-download-alt"></i> Download Detail Stok XLSX</button>
            </div>
            <table st-table="stock_detail" st-safe-src="stock_detail_st" class="table table-striped custom-table md-padding stock-usage-detail-table">
              <thead>
                <tr>
                  <th st-skip-natural="true">No.</th>
                  <th st-skip-natural="true" st-sort="ingredient_name">Nama Bahan Baku</th>
                  <th st-skip-natural="true" st-sort="stok_awal">Stok Awal</th>
                  <th st-skip-natural="true" st-sort="qty_pembelian">Qty Pembelian</th>
                  <th st-skip-natural="true" st-sort="stok_akhir">Stok Akhir</th>
                  <th st-skip-natural="true">Penggunaan Stok</th>
                  <th st-skip-natural="true">Value Penggunaan</th>
                  <th st-skip-natural="true">Aktual Stok Berdasar Resep</th>
                  <th st-skip-natural="true">Value Aktual</th>
                  <th st-skip-natural="true">Selisih</th>
                  <th st-skip-natural="true">Value Selisih</th>
                </tr>
              </thead>
              <tbody>
                <tr ng-repeat="row in stockDetail">
                  <td>{{$index+1}}</td>
                  <td>{{row.ingredient_name}}</td>
                  <td>{{row.stok_awal}}</td>
                  <td>{{row.qty_pembelian}}</td>
                  <td>{{row.stok_akhir}}</td>
                  <td>{{row.penggunaan_qty}}</td>
                  <td>{{row.penggunaan_value | currency:"Rp."}}</td>
                  <td>{{row.aktual_resep}}</td>
                  <td>{{row.aktual_value | currency:"Rp."}}</td>
                  <td>{{row.selisih_qty}}</td>
                  <td>{{row.selisih_value | currency:"Rp."}}</td>
                </tr>
              </tbody>
              <tfoot ng-if="stockDetail && stockDetail.length > 0">
                <tr>
                  <td colspan="5"><strong>TOTAL</strong></td>
                  <td><strong>{{stockDetailTotals.penggunaan_qty}}</strong></td>
                  <td><strong>{{stockDetailTotals.penggunaan_value | currency:"Rp."}}</strong></td>
                  <td><strong>{{stockDetailTotals.aktual_qty}}</strong></td>
                  <td><strong>{{stockDetailTotals.aktual_value | currency:"Rp."}}</strong></td>
                  <td><strong>{{stockDetailTotals.selisih_qty}}</strong></td>
                  <td><strong>{{stockDetailTotals.selisih_value | currency:"Rp."}}</strong></td>
                </tr>
              </tfoot>
            </table>

            <div class="m-t-lg" ng-if="stockDetailExtra && stockDetailExtra.totals">
              <h4>Ringkasan Sales Order (Pembelian)</h4>
              <div class="text-muted" style="font-size:12px;" ng-if="stockDetailExtra.window">
                Periode: {{stockDetailExtra.window.start_datetime}} s/d {{stockDetailExtra.window.end_datetime}}
                <span ng-if="stockDetailExtra.window.mode === 'filter_range'">(menggunakan full date range filter)</span>
              </div>
              <div>
                <strong>Total Penggunaan sesuai tabel:</strong>
                {{stockDetailTotals.penggunaan_value | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(stockDetailTotals.penggunaan_value / stockDetailMeta.nett_omzet * 100) | number:2}}%)
                </span>
              </div>
              <div>
                <strong>Total ingredients (ada di tabel):</strong>
                {{stockDetailExtra.totals.purchases_value_in_table | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(stockDetailExtra.totals.purchases_value_in_table / stockDetailMeta.nett_omzet * 100) | number:2}}%)
                </span>
              </div>
              <div>
                <strong>Total items di luar ingredients tabel:</strong>
                {{stockDetailExtra.totals.purchases_value_outside_table | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(stockDetailExtra.totals.purchases_value_outside_table / stockDetailMeta.nett_omzet * 100) | number:2}}%)
                </span>
              </div>
              <div>
                <strong>Total shipping charges:</strong>
                {{stockDetailExtra.totals.shipping_charges_total | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(stockDetailExtra.totals.shipping_charges_total / stockDetailMeta.nett_omzet * 100) | number:2}}%)
                </span>
              </div>
              <div>
                <strong>{{stockDetailExtra.totals.supplier_all_varian_name || 'SUPPLIER All Varian Sayuran / Pcs'}}:</strong>
                {{(stockDetailExtra.totals.supplier_all_varian_value || 0) | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(((stockDetailExtra.totals.supplier_all_varian_value || 0) / stockDetailMeta.nett_omzet) * 100) | number:2}}%)
                </span>
              </div>

              <div class="m-t-sm">
                <strong>Total items di luar ingredients tabel - SUPPLIER All Varian Sayuran / Pcs:</strong>
                {{(stockDetailExtra.totals.purchases_value_outside_excl_supplier) | currency:"Rp."}}
                <span class="text-muted" ng-if="stockDetailMeta && stockDetailMeta.nett_omzet > 0">
                  ({{(((stockDetailExtra.totals.purchases_value_outside_excl_supplier) / stockDetailMeta.nett_omzet) * 100) | number:2}}%)
                </span>
              </div>
            </div>

            <div class="m-t-lg" ng-if="stockDetailExtra && stockDetailExtra.missing_purchases && stockDetailExtra.missing_purchases.length > 0">
              <h4>Items di Sales Order tapi tidak ada di tabel Detail Stok</h4>
              <table class="table table-striped custom-table md-padding">
                <thead>
                  <tr>
                    <th>No.</th>
                    <th>Ingredient</th>
                    <th>Qty Pembelian</th>
                    <th>Value Pembelian</th>
                  </tr>
                </thead>
                <tbody>
                  <tr ng-repeat="r in stockDetailExtra.missing_purchases">
                    <td>{{$index+1}}</td>
                    <td>{{r.ingredient_name || ('ID ' + r.ingredient_id)}}</td>
                    <td>{{r.qty_pembelian}}</td>
                    <td>{{r.value_pembelian | currency:"Rp."}}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="m-t-lg" ng-if="berasBreakdown && berasBreakdown.length > 0">
              <h4>Analisa Beras Jepang Lokal (gram)</h4>
              <table class="table table-striped custom-table md-padding">
                <thead>
                  <tr>
                    <th>No.</th>
                    <th>Menu</th>
                    <th>Qty Terjual</th>
                    <th>Beras per Menu (gr)</th>
                    <th>Total Beras (gr)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr ng-repeat="row in berasBreakdown">
                    <td>{{$index+1}}</td>
                    <td>{{row.menu_name}}</td>
                    <td>{{row.menu_qty}}</td>
                    <td>{{row.qty_per_menu}}</td>
                    <td>{{row.total_used}}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="tab-pane" ng-class="{active: activeTab === 'menu'}">
            <div class="text-muted text-center" style="padding:24px;" ng-if="menuIngredientLoading">Memuat data menu...</div>
            <div class="m-b-sm" ng-if="detailStockStartDate || detailStockEndDate">
              <strong>Periode stok:</strong>
              <span ng-if="detailStockStartDate">{{detailStockStartDate | date:'dd MMM yyyy'}}</span>
              <span ng-if="detailStockEndDate"> s/d {{detailStockEndDate | date:'dd MMM yyyy'}}</span>
            </div>

            <table class="table table-striped custom-table md-padding">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Menu Name</th>
                  <th>Qty Sold</th>
                </tr>
              </thead>
              <tbody>
                <tr ng-repeat-start="m in menuIngredientUsage">
                  <td>{{$index+1}}</td>
                  <td>
                    <a href="" ng-click="m._open = !m._open">
                      {{m.menu_name || ('Menu #' + m.menu_item_id)}}
                    </a>
                    <span class="text-danger" ng-if="m.missing_reason"> (NO RECIPE)</span>
                  </td>
                  <td>{{m.qty_sold}}</td>
                </tr>
                <tr ng-repeat-end ng-if="m._open">
                  <td></td>
                  <td colspan="2">
                    <div style="padding:8px 0;">
                      <strong>List of Ingredients used</strong>
                      <div class="text-danger" ng-if="m.missing_reason" style="margin-top:6px;">
                        Missing: {{m.missing_reason}}
                      </div>
                      <table class="table table-condensed table-bordered" style="margin-top:8px;">
                        <thead>
                          <tr>
                            <th>Ingredient name</th>
                            <th>QTY used</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr ng-repeat="ing in m.ingredients" ng-if="m.ingredients && m.ingredients.length > 0">
                            <td>{{ing.ingredient_name || ('ID ' + ing.ingredient_id)}}</td>
                            <td>{{ing.qty_used}}</td>
                          </tr>
                          <tr ng-if="!m.ingredients || m.ingredients.length === 0">
                            <td colspan="2" class="text-muted">No ingredients derived</td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="tab-pane" ng-class="{active: activeTab === 'purchase'}">
            <div class="alert alert-info" ng-if="purchaseSummary.data">
              <label style="font-weight:400; margin-bottom:8px;"><input type="checkbox" ng-model="model.exclude_recent_purchases" ng-change="changeOutlet()"> Keluarkan pembelian bahan baku 5 hari terakhir</label>
              <br>
              <span class="text-muted">Pembelian baru tidak dihitung dulu sebagai penggunaan agar analisa lebih akurat.</span>
              <br>
              Nett omzet periode ini:
              <strong>{{purchaseSummary.data.nett_omzet | currency:"Rp."}}</strong>
              <span class="text-muted">(setelah diskon, PB1, service charge, dan fee)</span>
              <br>
              Total penggunaan bahan baku:
              <strong>{{getPurchaseBahanBakuTotal() | currency:"Rp."}}</strong>
              <strong>({{getPurchaseBahanBakuPercent() | number:2}}% nett omzet)</strong>
              <span class="text-muted" ng-if="getPurchaseBahanBakuExcludedTotal() > 0"> | Dikecualikan: {{getPurchaseBahanBakuExcludedTotal() | currency:"Rp."}}</span>
              <br>
              Total penggunaan operasional:
              <strong>{{getPurchaseOperationalTotal() | currency:"Rp."}}</strong>
              <strong>({{getPurchaseOperationalPercent() | number:2}}% nett omzet)</strong>
            </div>
            <div class="text-muted text-center" style="padding:24px;" ng-if="purchaseSummary.loading">Memuat pembelian dan pengeluaran...</div>
            <table class="table table-striped custom-table" ng-if="!purchaseSummary.loading && purchaseSummary.data">
              <thead>
                <tr>
                  <th>Komponen</th>
                  <th class="text-right">Nominal</th>
                  <th class="text-right">% Nett Omzet</th>
                </tr>
              </thead>
              <tbody ng-repeat="item in purchaseSummary.data.items">
                <tr>
                  <td>
                    <button class="btn btn-link btn-xs" ng-if="item.key === 'central_kitchen_bahan_baku' && purchaseSummary.data.central_kitchen_bahan_baku_orders.length" ng-click="togglePurchaseSummary('central_kitchen_bahan_baku')" title="Lihat daftar SO-FHR">
                      <i class="glyphicon" ng-class="purchaseSummary.expanded.central_kitchen_bahan_baku ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                    </button>
                    <button class="btn btn-link btn-xs" ng-if="item.key === 'central_kitchen_operasional' && purchaseSummary.data.central_kitchen_operasional_orders.length" ng-click="togglePurchaseSummary('central_kitchen_operasional')" title="Lihat daftar SO-FHR operasional">
                      <i class="glyphicon" ng-class="purchaseSummary.expanded.central_kitchen_operasional ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                    </button>
                    <button class="btn btn-link btn-xs" ng-if="item.key === 'cash_bahan_baku' && purchaseSummary.data.cash_bahan_baku_transactions.length" ng-click="togglePurchaseSummary('cash_bahan_baku')" title="Lihat transaksi bahan baku dari kas">
                      <i class="glyphicon" ng-class="purchaseSummary.expanded.cash_bahan_baku ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                    </button>
                    <button class="btn btn-link btn-xs" ng-if="item.key === 'cash_other' && item.expandable" ng-click="togglePurchaseSummary('cash_other')" title="Lihat per kategori">
                      <i class="glyphicon" ng-class="purchaseSummary.expanded.cash_other ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                    </button>
                    <span ng-if="!item.expandable && item.key !== 'central_kitchen_bahan_baku' && item.key !== 'central_kitchen_operasional' && item.key !== 'cash_bahan_baku' && item.key !== 'cash_other'" style="display:inline-block; width:23px;"></span>
                    {{item.label}}
                  </td>
                  <td class="text-right">
                    <span ng-if="item.key === 'central_kitchen_bahan_baku'">{{getPurchaseCentralBahanBakuTotal() | currency:"Rp."}}</span>
                    <span ng-if="item.key !== 'central_kitchen_bahan_baku'">{{item.amount | currency:"Rp."}}</span>
                  </td>
                  <td class="text-right">
                    <span ng-if="item.key === 'central_kitchen_bahan_baku'">{{(getPurchaseCentralBahanBakuTotal() / purchaseSummary.data.nett_omzet * 100) | number:2}}%</span>
                    <span ng-if="item.key !== 'central_kitchen_bahan_baku'">{{item.percent_nett_omzet | number:2}}%</span>
                  </td>
                </tr>
                <tr ng-if="item.key === 'cash_bahan_baku' && purchaseSummary.expanded.cash_bahan_baku" ng-repeat="detail in purchaseSummary.data.cash_bahan_baku_transactions">
                  <td colspan="3" style="padding:8px 12px 8px 42px; background:#f8fafc;">
                    <span>{{detail.date | date:'dd MMM yyyy'}}</span>
                    <span style="margin-left:16px;">{{detail.description}}</span>
                    <strong class="pull-right">{{detail.amount | currency:"Rp."}}</strong>
                  </td>
                </tr>
                <tr ng-if="item.key === 'central_kitchen_bahan_baku' && purchaseSummary.expanded.central_kitchen_bahan_baku" ng-repeat="order in purchaseSummary.data.central_kitchen_bahan_baku_orders">
                  <td colspan="3" style="padding:0 12px 10px 42px; background:#f8fafc;">
                    <label style="font-weight:600; padding:8px 0 5px; display:block;">
                      <input type="checkbox" ng-model="order.excluded" ng-change="togglePurchaseOrderExclude(order)">
                      {{order.so_no}} <span class="text-muted">| {{order.date | date:'dd MMM yyyy'}}</span>
                      <span class="pull-right">{{order.total | currency:"Rp."}}</span>
                    </label>
                    <div class="text-muted" style="font-size:12px;">Centang jika SO baru dibeli dan belum ingin dihitung dalam penggunaan bahan baku.</div>
                  </td>
                </tr>
                <tr ng-if="item.key === 'central_kitchen_operasional' && purchaseSummary.expanded.central_kitchen_operasional" ng-repeat="order in purchaseSummary.data.central_kitchen_operasional_orders">
                  <td colspan="3" style="padding:0 12px 10px 42px; background:#f8fafc;">
                    <div style="font-weight:600; padding:8px 0 5px; display:block;">
                      {{order.so_no}} <span class="text-muted">| {{order.date | date:'dd MMM yyyy'}}</span>
                      <span class="pull-right">{{order.total | currency:"Rp."}}</span>
                    </div>
                    <div class="text-muted" style="font-size:12px;">SO-FHR operasional (Other tools), dipisahkan dari bahan baku.</div>
                  </td>
                </tr>
                <tr ng-if="item.key === 'cash_other' && purchaseSummary.expanded.cash_other" ng-repeat="detail in purchaseSummary.data.cash_other_by_category">
                  <td style="padding-left:46px;">
                    <button class="btn btn-link btn-xs" ng-if="detail.transactions.length" ng-click="togglePurchaseSummary('cash_other_' + detail.category_id)" title="Lihat transaksi kategori">
                      <i class="glyphicon" ng-class="purchaseSummary.expanded['cash_other_' + detail.category_id] ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                    </button>
                    {{detail.category_name}} <span class="text-muted">({{detail.transaction_count}} transaksi)</span>
                    <div ng-if="purchaseSummary.expanded['cash_other_' + detail.category_id]" ng-repeat="transaction in detail.transactions" style="padding:7px 0 3px 24px; font-size:12px;">
                      <span>{{transaction.date | date:'dd MMM yyyy'}}</span>
                      <span style="margin-left:16px;">{{transaction.description}}</span>
                      <strong class="pull-right">{{transaction.amount | currency:"Rp."}}</strong>
                    </div>
                  </td>
                  <td class="text-right">{{detail.total | currency:"Rp."}}</td>
                  <td class="text-right">{{(detail.total / purchaseSummary.data.nett_omzet * 100) | number:2}}%</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
