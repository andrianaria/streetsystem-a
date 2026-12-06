<?php

include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>
<style>
  .input-daily-page { padding:20px; }
  .input-daily-heading { background:#f7f9fc !important; padding:18px 20px !important; }
  .input-daily-title { margin:0 0 12px; color:#1f2937; font-size:19px; font-weight:800; }
  .input-daily-subtitle { color:#697586; font-size:12px; margin:0 0 14px; }
  .input-daily-navigation { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
  .input-daily-navigation .btn { border-radius:8px; font-weight:700; }
  .input-daily-date { max-width:360px; margin:0; }
  .input-daily-date label, .input-daily-field label { display:block; color:#697586; font-size:11px; font-weight:700; letter-spacing:.04em; margin-bottom:6px; text-transform:uppercase; }
  .input-daily-date .input-group, .input-daily-field .input-group { margin:0; }
  .input-daily-date .form-control, .input-daily-field select { height:38px; }
  .input-daily-field select { width:100%; }
  .input-daily-filter { display:grid; grid-template-columns:minmax(220px,1fr) minmax(220px,1fr); gap:16px; align-items:end; padding:16px; margin-bottom:16px; border:1px solid #dfe6ef; border-radius:10px; background:#f7f9fc; }
  .input-daily-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
  .input-daily-actions .btn { border-radius:8px; font-weight:700; }
  .input-daily-status { min-height:20px; margin-bottom:14px; font-weight:700; }
  .input-daily-content-title { color:#243247; font-size:14px; font-weight:800; margin:0 0 12px; }
  .input-daily-expand { display:flex; align-items:center; flex-wrap:wrap; gap:12px; margin:12px 0 4px; padding:10px 12px; border:1px solid #dfe6ef; border-radius:8px; background:#f7f9fc; color:#697586; font-size:12px; }
  .input-daily-expand .btn { border-radius:7px; font-weight:700; }
  @media(max-width:700px){.input-daily-filter{grid-template-columns:1fr;}.input-daily-page{padding:14px;}}
</style>


<div class="input-daily-page" style="height:100%;margin:0 0 0 5px;">

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading input-daily-heading">
            <h1 class="input-daily-title">Input Laporan Harian</h1>
            <p class="input-daily-subtitle">Kelola laporan outlet untuk tanggal yang dipilih.</p>
            <div class="input-daily-navigation">
                <button type="button" class="btn btn-default" aria-label="Tanggal sebelumnya" ng-click="prev()" ng-disabled="!model.outlet || reportSaving"><i class="glyphicon glyphicon-chevron-left"></i></button>
                <span>Laporan tanggal: <strong>{{(model.period | date:'dd MMM yyyy') || '—'}}</strong></span>
                <button type="button" class="btn btn-default" aria-label="Tanggal berikutnya" ng-click="next()" ng-disabled="!model.outlet || reportSaving"><i class="glyphicon glyphicon-chevron-right"></i></button>
            </div>
        </div>
        <div class="panel-body">
            <div class="input-daily-filter">
                <div class="input-daily-field">
                    <label for="outlet">Outlet</label>
                    <select ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet"
                            ng-options="outlet.id as outlet.name for outlet in outletList" ng-disabled="!outletList.length || reportSaving">
                        <option value="">Pilih outlet</option>
                    </select>
                </div>
                <div class="input-daily-field input-daily-date">
                    <label for="daily-report-date">Pilih Tanggal</label>
                    <p class="input-group">
                        <input type="text" id="daily-report-date" class="form-control" datepicker-popup="dd-MM-yyyy" daily-report-date-input ng-model="model.period" is-open="datepicker.openedModel" datepicker-options="{{dateOptions}}" ng-required="true" close-text="Close" show-button-bar="false" required="" ng-change="changeDate()" ng-disabled="reportSaving">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" aria-label="Buka kalender" ng-click="openModelStartDate($event)" ng-disabled="reportSaving"><i class="glyphicon glyphicon-calendar"></i></button>
                        </span>
                    </p>
                </div>
            </div>
            <div class="input-daily-actions" ng-show="reportReady">
                <button class="btn btn-default" ng-click="createLaporan(0)">Isi Laporan Harian</button>
                <button class="btn btn-default" ng-click="createLaporan(1)">Isi Pengeluaran</button>
                <button class="btn btn-default" ng-click="createLaporan(2)">Isi Hitungan Kas</button>
                <button class="btn btn-default" ng-click="createLaporan(3)">Isi Spoil</button>
                <button class="btn btn-default" ng-click="createLaporan(4)">Isi Stock</button>
                <button class="btn btn-default" ng-click="createLaporan(5)">Laporan</button>
                <button class="btn btn-primary" ng-click="saveData()" ng-hide="disableForm || reportMode == 'adjusted'"
                        ng-disabled="reportSaving || salesLoading || refreshMonthLoading">{{reportSaving ? 'Menyimpan...' : 'Simpan'}}</button>
            </div>

            <div class="input-daily-status">
                <span class="text-muted" ng-if="reportLoading">Memuat laporan...</span>
                <span class="text-danger" ng-if="reportLoadError">{{reportLoadError}}</span>
                <span style="color:red;font-weight: bold;" ng-if="reportReady && somechanges && reportMode == 'original'">
                    Ada perubahan pada laporan ini, klik simpan agar data tidak hilang.
                </span>
                <span style="color:blue;font-weight: bold;" ng-if="reportReady && !somechanges && reportMode == 'original'">
                    Data tersimpan!
                </span>
            </div>


            <div ng-show="reportReady">
            <div class="col-sm-12 m-b-md">
                <p class="input-daily-content-title" ng-if="fillLaporan == 0">Isi Laporan Harian</p>
                <button ng-if="fillLaporan == 0 && !disableForm" class="btn btn-primary" ng-click="getSalesData()"
                        ng-disabled="salesLoading || reportSaving || refreshMonthLoading">Tarik Data</button>
                <button type="button"
                        ng-if="fillLaporan == 0 && reportMode == 'adjusted' && isSuperAdmin()"
                        class="btn btn-success btn-sm"
                        ng-click="addAdjustedIncome()">
                    Tambah income adjusted
                </button>
                <button ng-if="fillLaporan == 0 && user.role_id == '1'"
                        class="btn btn-warning"
                        ng-click="refreshOutletMonth()"
                        ng-disabled="refreshMonthLoading || reportSaving || salesLoading"
                        title="Tarik ulang omzet POS dan fee otomatis untuk seluruh tanggal dalam bulan terpilih">
                    <i class="glyphicon glyphicon-refresh"></i>
                    {{refreshMonthLoading ? 'Sedang refresh...' : 'Refresh Semua Laporan Bulan Ini'}}
                </button>
                <small class="text-muted" ng-if="fillLaporan == 0 && user.role_id == '1'" style="display:block; margin-top:7px;">
                    Khusus admin: refresh omzet POS dan fee otomatis seluruh tanggal pada bulan yang dipilih tanpa menghapus pengeluaran atau data manual lainnya.
                </small>
                <p ng-if="fillLaporan == 1">Isi Pengeluaran</p>
                <button type="button"
                        ng-if="fillLaporan == 1 && reportMode == 'adjusted' && isSuperAdmin()"
                        class="btn btn-primary btn-sm"
                        ng-click="addAdjustedExpense()">
                    Tambah expense adjusted
                </button>
                <p ng-if="fillLaporan == 2">Isi Hitungan Kas</p>
                <p ng-if="fillLaporan == 3">Daftar Spoil</p>
                <p ng-if="fillLaporan == 4">Isi Stok Harian</p>
                <p ng-if="fillLaporan == 5">Laporan</p>
            </div>

            <div class="col-sm-12" ng-if="fillLaporan == 0">
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">No Nota (HARUS DIISI)</th>
                            <th st-skip-natural="true">Pembayaran Dengan</th>
                            <th st-skip-natural="true">Total Bill</th>
                            <th st-skip-natural="true">Keterangan</th>
                            <th st-skip-natural="true" ng-if="reportMode == 'adjusted'">Adjusted</th>
                        </tr>

                    </thead>
                    <tbody>
                        <tr ng-repeat="row in report | limitTo:reportVisibleCount">

                            <td>{{row.no}}
                            </td>
                            <td class="m-w-200"><input type="text" ng-model="row.ref_no" ng-blur="checkChange(row, row.ref_no)" class="form-control" ng-disabled="disableForm && reportMode == 'original'">
                            </td>

                            <td class="m-w-200">
                                <select class="form-control" ng-model="row.payment_id" name="payment_id" id="payment_id" ng-change="checkChange(row, row.payment_id)" ng-disabled="disableForm && reportMode == 'original'">
                                    <option ng-selected="row.payment_id == x.id" ng-repeat="x in paymentList " ng-disabled="disableForm && reportMode == 'original'" ng-value="x.id">{{x.name}}</option>
                                </select>
                            </td>

                            <td class="m-w-200">
                                <input type="number" ng-model="row.amount" class="form-control" min="0" only-digits ng-blur="checkChange(row, row.amount)" ng-disabled="disableForm && reportMode == 'original'">
                            </td>

                            <td class="m-w-200">
                                <input type="text" ng-model="row.remarks" class="form-control" ng-blur="checkChange(row, row.remarks)" ng-disabled="disableForm && reportMode == 'original'">
                            </td>
                            <td class="m-w-200" ng-if="reportMode == 'adjusted'">
                                <div style="margin-bottom:6px;">
                                    <span class="label"
                                          ng-class="row.exclude_from_cashflow_profit == 1 ? 'label-default' : 'label-success'">
                                        {{row.exclude_from_cashflow_profit == 1 ? 'Keluar adjusted' : 'Masuk adjusted'}}
                                    </span>
                                </div>
                                <button type="button"
                                        ng-if="isSuperAdmin()"
                                        class="btn btn-xs btn-primary"
                                        ng-click="saveAdjustedRow(row)"
                                        ng-disabled="row._adjustedSaving">
                                    {{row._adjustedSaving ? 'Menyimpan...' : 'Simpan adjusted'}}
                                </button>
                                <button type="button"
                                        class="btn btn-xs btn-warning"
                                        ng-if="isSuperAdmin() && row.exclude_from_cashflow_profit != 1"
                                        ng-click="setAdjustedRowExcluded(row, 1)"
                                        ng-disabled="row._adjustedSaving">
                                    Keluarkan
                                </button>
                                <button type="button"
                                        class="btn btn-xs btn-default"
                                        ng-if="isSuperAdmin() && row.exclude_from_cashflow_profit == 1"
                                        ng-click="setAdjustedRowExcluded(row, 0)"
                                        ng-disabled="row._adjustedSaving">
                                    Masukkan
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="input-daily-expand" ng-if="report.length > reportVisibleCount">
                    <span>Menampilkan {{reportVisibleCount}} dari {{report.length}} baris</span>
                    <button type="button" class="btn btn-default btn-sm" ng-click="expandReportRows()">
                        Tampilkan 50 berikutnya
                    </button>
                </div>

            </div>

            <div class="col-sm-12" ng-if="fillLaporan == 1">
                <div class="table-responsive">
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">Belanja (HARUS DIISI)</th>
                            <th st-skip-natural="true">Harga</th>
                            <th st-skip-natural="true">Jenis</th>
                            <th st-skip-natural="true">Keterangan</th>
                            <th st-skip-natural="true">Bukti</th>
                            <th st-skip-natural="true" ng-if="reportMode == 'adjusted'">Adjusted</th>
                            <th class="text-right" scope="col" st-skip-natural="true" ng-if="!disableForm && reportMode == 'original'">
                                <span class="sr-only">Hapus</span>
                            </th>
                        </tr>

                    </thead>
                    <tbody>
                        <tr ng-repeat="row in expense | limitTo:expenseVisibleCount">

                            <td>{{row.no}}
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.ref_no" ng-blur="checkChange(row, row.ref_no)" class="form-control" ng-disabled="disableForm && reportMode == 'original'">
                            </td>
                            <td class="m-w-200">
                                <input type="number" ng-model="row.amount" class="form-control" min="0" only-digits ng-blur="checkChange(row, row.amount)" ng-disabled="disableForm && reportMode == 'original'">
                            </td>
                            <td class="m-w-200">
                                <select ng-disabled="disableForm && reportMode == 'original'" class="form-control" ng-model="row.category_id" name="category_id" id="category_id" ng-change="checkChange(row, row.category_id)">
                                    <option ng-selected="row.category_id == x.id" ng-repeat="x in categoryList " ng-value="x.id">{{x.name}}</option>
                                </select>
                            </td>

                            <td class="m-w-200">
                                <input type="text" ng-model="row.remarks" class="form-control" ng-blur="checkChange(row, row.remarks)" ng-disabled="disableForm && reportMode == 'original'">
                            </td>
                            <td class="m-w-200">
                                <div ng-if="row.proof_url" style="margin-bottom:6px;">
                                    <a ng-href="{{row.proof_url}}" target="_blank">
                                        {{row.proof_original_name || 'Lihat bukti'}}
                                    </a>
                                </div>
                                <div ng-if="!disableForm && reportMode == 'original'">
                                    <input type="file"
                                           file-model="row._proofFile"
                                           file-change="expenseProofSelected(row, $file)"
                                           accept=".pdf,.png,.jpg,.jpeg"
                                           style="max-width:220px;">
                                    <div class="text-muted" style="font-size:11px; margin-top:4px;" ng-if="row._proofFile && !row._proofProcessing">
                                        Akan diupload saat klik Simpan: {{row._proofFile.name}}
                                    </div>
                                    <button type="button"
                                            class="btn btn-xs btn-link"
                                            ng-if="row.proof_url || row._proofFile"
                                            ng-click="clearExpenseProof(row)">
                                        Hapus bukti
                                    </button>
                                </div>
                                <div class="text-muted" style="font-size:11px;" ng-if="reportMode == 'adjusted'">
                                    Bukti mengikuti laporan asli.
                                </div>
                            </td>
                            <td class="m-w-200" ng-if="reportMode == 'adjusted'">
                                <div style="margin-bottom:6px;">
                                    <span class="label"
                                          ng-class="row.exclude_from_cashflow_profit == 1 ? 'label-default' : 'label-success'">
                                        {{row.exclude_from_cashflow_profit == 1 ? 'Keluar adjusted' : 'Masuk adjusted'}}
                                    </span>
                                </div>
                                <button type="button"
                                        ng-if="isSuperAdmin()"
                                        class="btn btn-xs btn-primary"
                                        ng-click="saveAdjustedRow(row)"
                                        ng-disabled="row._adjustedSaving">
                                    {{row._adjustedSaving ? 'Menyimpan...' : 'Simpan adjusted'}}
                                </button>
                                <button type="button"
                                        class="btn btn-xs btn-warning"
                                        ng-if="isSuperAdmin() && row.exclude_from_cashflow_profit != 1"
                                        ng-click="setAdjustedRowExcluded(row, 1)"
                                        ng-disabled="row._adjustedSaving">
                                    Keluarkan
                                </button>
                                <button type="button"
                                        class="btn btn-xs btn-default"
                                        ng-if="isSuperAdmin() && row.exclude_from_cashflow_profit == 1"
                                        ng-click="setAdjustedRowExcluded(row, 0)"
                                        ng-disabled="row._adjustedSaving">
                                    Masukkan
                                </button>
                            </td>
                            <td class="text-right" ng-if="!disableForm && reportMode == 'original'">
                                <button type="button" class="btn btn-sm btn-default text-danger"
                                        ng-if="row.cash_id || row.ref_no || row.amount || row.proof_url || row._proofFile"
                                        ng-click="removeExpenseRow(row)" ng-disabled="reportSaving || refreshMonthLoading"
                                        title="Hapus pengeluaran" aria-label="Hapus pengeluaran baris {{row.no}}">
                                    <i class="glyphicon glyphicon-trash" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
                <div class="input-daily-expand" ng-if="expense.length > expenseVisibleCount || (!disableForm && reportMode == 'original')">
                    <span ng-if="expense.length > expenseVisibleCount">
                        Menampilkan {{expenseVisibleCount}} dari {{expense.length}} baris expense
                    </span>
                    <span ng-if="expense.length <= expenseVisibleCount">
                        {{expense.length}} baris expense tersedia
                    </span>
                    <button type="button" class="btn btn-default btn-sm" ng-if="expense.length > expenseVisibleCount" ng-click="showAllExpenseRows()">
                        Tampilkan semua
                    </button>
                    <button type="button" class="btn btn-default btn-sm" ng-if="!disableForm && reportMode == 'original'"
                            ng-click="expandExpenseRows()" ng-disabled="reportSaving">
                        Tambah 10 baris
                    </button>
                </div>

            </div>
            <div class="col-sm-12" ng-if="fillLaporan == 2">
                <div class="form-group">
                    <table>
                        <tr>
                            <td>Kas diambil:</td>
                            <td>
                                <input type="number" ng-model="model.cash_taken" class="form-control" ng-change="accumulate(); checkChange(model, model.cash_taken)" ng-blur="accumulate(); checkChange(model, model.cash_taken)" ng-disabled="disableForm">
                            </td>
                        </tr>
                        <tr>
                            <td>Diambil oleh:</td>
                            <td>
                                <input type="text" ng-model="model.taken_by" class="form-control" ng-change="checkChange(model, model.taken_by)" ng-blur="checkChange(model, model.taken_by)" ng-disabled="disableForm">
                            </td>
                        </tr>
                        <tr>
                            <td>Kas ditambah:</td>
                            <td>
                                <input type="number" ng-model="model.cash_put" class="form-control" ng-change="accumulate(); checkChange(model, model.cash_put)" ng-blur="accumulate(); checkChange(model, model.cash_put)" ng-disabled="disableForm">
                            </td>
                        </tr>
                        <tr>
                            <td>Ditambah oleh:</td>
                            <td>
                                <input type="text" ng-model="model.put_by" class="form-control" ng-change="checkChange(model, model.put_by)" ng-blur="checkChange(model, model.put_by)" ng-disabled="disableForm">
                            </td>
                        </tr>
                    </table>
                    <br>
                    <br>
                    <table st-table="cashcount" st-safe-src="cashcount_st" class="table table-striped custom-table md-padding" width="100%" border="1">
                        <tr>
                            <td>100.000</td>
                            <td><input type="number" ng-model="cashcount.hundredthousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>50.000</td>
                            <td><input type="number" ng-model="cashcount.fiftythousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>20.000</td>
                            <td><input type="number" ng-model="cashcount.twentythousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>10.000</td>
                            <td><input type="number" ng-model="cashcount.tenthousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>5000</td>
                            <td><input type="number" ng-model="cashcount.fivethousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>2000</td>
                            <td><input type="number" ng-model="cashcount.twothousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>1000</td>
                            <td><input type="number" ng-model="cashcount.onethousand" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>500</td>
                            <td><input type="number" ng-model="cashcount.fivehundred" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>200</td>
                            <td><input type="number" ng-model="cashcount.twohundred" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>
                        <tr>
                            <td>100</td>
                            <td><input type="number" ng-model="cashcount.onehundred" class="form-control" ng-blur="count()" ng-disabled="disableForm"></td>
                        </tr>

                    </table>

                    Kas seharusnya : {{total_cash | currency:"Rp."}} <br>
                    Perhitungan Kas Aktual : {{total_cashcount | currency:"Rp."}}<br>
                    Selisih : {{total_cashcount - total_cash | currency:"Rp." }}<br>

                </div>
            </div>
            <div class="col-sm-12" ng-if="fillLaporan == 3">
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">Nama Produk</th>
                            <th st-skip-natural="true">Berat (Gram)</th>
                            <th st-skip-natural="true">Keterangan</th>
                            <th st-skip-natural="true">Cost</th>
                        </tr>

                    </thead>
                    <tbody>
                        <tr ng-repeat="row in spoilToday">

                            <td>{{row.no}}
                            </td>
                            <td class="m-w-200">
                                <input type="text"
                                       class="form-control"
                                       ng-disabled="disableForm"
                                       ng-model="row._spoil_item"
                                       placeholder="Cari bahan baku..."
                                       uib-typeahead="x as x.ingredient_name for x in spoilList | filter:{ingredient_name:$viewValue} | limitTo:12"
                                       typeahead-append-to-body="true"
                                       typeahead-on-select="row.ingredient_id = $item.ingredient_id; checkChange(row, row.ingredient_id)"
                                       typeahead-editable="false">
                            </td>
                            <td class="m-w-200">
                                <input type="number" ng-model="row.measurement" class="form-control" min="0" only-digits ng-blur="checkSpoil(row, $index)" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.remarks" class="form-control" ng-blur="checkChange(row, row.remarks)" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.spoil_cost" class="form-control" ng-disabled="true">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-12" ng-if="fillLaporan == 4">
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">Nama Produk</th>
                            <th class="m-w-100">Unit</th>
                            <th st-skip-natural="true">Berat</th>
                            <th st-skip-natural="true">Keterangan</th>
                            <th st-skip-natural="true">Cost</th>
                        </tr>

                    </thead>
                    <tbody>
                        <tr ng-repeat="row in lastStock">

                            <td>{{$index+1}}
                            </td>
                            <td class="m-w-200">
                                <select ng-disabled="true" class="form-control" ng-model="row.ingredient_id" name="ingredient_id" id="ingredient_id" ng-change="checkChange(row, row.ingredient_id)">
                                    <option ng-selected="row.ingredient_id == x.ingredient_id" ng-repeat="x in lastStock " ng-value="x.ingredient_id">{{x.ingredient_name}}</option>
                                </select>
                            </td>
                            <td class="m-w-200">
                                {{row.unit}}
                            </td>
                            <td class="m-w-200">
                                <input type="number" ng-model="row.measurement" class="form-control" min="0" only-digits ng-change="checkStock(row)" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.remarks" class="form-control" ng-change="markStockChanged(row)" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.stock_cost" class="form-control" ng-disabled="true">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-12" ng-if="fillLaporan == 5">
                <table class="table table-striped custom-table md-padding" width="100%" border="1">
                    <tr class="bold">
                        <td> Kas Awal : </td>
                        <td> {{cash_begin | currency:"Rp."}} </td>
                    </tr>
                    <tr class="bold">
                        <td> Kas Diambil : </td>
                        <td> {{model.cash_taken | currency:"Rp."}} </td>
                    </tr>

                    <tr ng-repeat="x in paymentList" ng-if="summary[x.id] > 0">
                        <td style="text-align: right">{{x.name}}</td>
                        <td>{{summary[x.id] | currency:"Rp."}}</td>

                    </tr>
                    <tr class="bold">
                        <td> Total Omzet : </td>
                        <td> {{gross_omzet | currency:"Rp."}}</td>
                    </tr>
                    <tr class="bold">
                        <td> Total Diskon : </td>
                        <td> -{{discount | currency:"Rp."}}</td>
                    </tr>

                    <tr ng-repeat="x in categoryList" ng-if="sumExpense[x.id] > 0">
                        <td style="text-align: right">{{x.name}}</td>
                        <td>{{sumExpense[x.id] | currency:"Rp."}}</td>
                    </tr>
                    <tr class="bold">
                        <td> Total Belanja : </td>
                        <td> {{cash_expense | currency:"Rp."}} </td>
                    </tr>

                    <tr ng-repeat="x in feeList" ng-if="summaryFee[x.category_id] > 0">
                        <td style="text-align: right">{{x.name}}</td>
                        <td>{{summaryFee[x.category_id] | currency:"Rp."}}</td>
                    </tr>
                    <tr class="bold">
                        <td> Total Fee : </td>
                        <td> {{fee_total | currency:"Rp."}} </td>
                    </tr>
                    <tr class="bold">
                        <td> Total PB1 (10%) : </td>
                        <td> {{tax | currency:"Rp."}} </td>
                    </tr>
                    <tr class="bold">
                        <td> Total Service Charge : </td>
                        <td> {{sc | currency:"Rp."}} </td>
                    </tr>
                    <tr class="bold">
                        <td> Nett Omzet : </td>
                        <td> {{nett_omset | currency:"Rp."}} </td>
                    </tr>
                    <tr class="bold">
                        <td> Total Profit : </td>
                        <td> {{profit_today | currency:"Rp."}}</td>
                    </tr>
                </table>

                Kas seharusnya : {{total_cash | currency:"Rp."}} <br>
                Perhitungan Kas Aktual : {{total_cashcount | currency:"Rp."}}<br>
                Selisih : {{total_cashcount - total_cash | currency:"Rp." }}<br>

            </div>
            </div>

        </div>
    </div>
