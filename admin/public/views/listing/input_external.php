<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>

<style>
    /* Keep the bottom-row datepicker usable instead of clipping it at the panel edge. */
    .input-external-page .panel {
        overflow: visible;
    }

    .input-external-page .panel-body {
        position: relative;
    }

    .input-external-page .dropdown-menu {
        z-index: 1060;
    }
</style>

<div class="input-external-page" style="height:100%;margin: 0px 0px 0px 5px;">

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> {{bankOnly ? 'Rekonsiliasi Bank' : 'Input Income / Expense'}}  </h1>

        </div>

        <div class="panel-body">
            <div class="col-sm-12 m-b-sm">
                Outlet:
                <select class="form-control" style="max-width:520px;display:inline-block;"
                        ng-change="changeOutlet()" ng-model="model.outlet" ng-options="x.id as x.name for x in outletList" name="outlet" id="outlet"
                        >
                    <option value="">Pilih outlet</option>
                </select>
                <br>
                Periode bulan:
                <p class="input-group" style="max-width:250px">

                    <input  type="text"
                            class="form-control"
                            datepicker-popup="yyyy-MM"
                            ng-model="model.period"
                            is-open="datepicker.openedModel"
                            datepicker-options="{{dateOptions1}}"
                            ng-required="true"
                            close-text="Close"
                            show-button-bar="false"
                            required=""
                            datepicker-mode="'month'"
                            ng-change="changeOutlet()"
                    >
                    <span class="input-group-btn">
                      <button type="button" class="btn btn-default" ng-click="openModelStartDate($event)"><i class="glyphicon glyphicon-calendar"></i></button>
                      </span>
                </p>
                <div ng-if="canUseAdjustedReport() && !bankOnly" style="margin-top:8px;">
                    Versi laporan:
                    <div class="btn-group" style="margin-left:8px;">
                        <button type="button"
                                class="btn btn-sm"
                                ng-class="model.reportMode == 'original' ? 'btn-primary' : 'btn-default'"
                                ng-click="changeReportMode('original')">
                            Laporan Asli
                        </button>
                        <button type="button"
                                class="btn btn-sm"
                                ng-class="model.reportMode == 'adjusted' ? 'btn-primary' : 'btn-default'"
                                ng-click="changeReportMode('adjusted')">
                            Laporan Adjusted
                        </button>
                    </div>
                    <small class="text-muted" style="display:block; margin-top:6px;" ng-if="model.reportMode == 'adjusted'">
                        Mode adjusted mengubah copy laporan saja. Laporan asli tetap aman.
                    </small>
                </div>

                </div>

                <div class="col-sm-12 m-b-sm">


            </div>

		            <div class="col-sm-12 m-b-md" >
                        <button class="btn btn-primary" ng-click="saveData()" ng-if="!bankOnly && tab !== 2"
                                ng-disabled="externalSaving || (tab === 0 && (externalLoading || externalError))">
                            {{externalSaving ? 'Menyimpan...' : 'Simpan'}}
                        </button>
                        <button type="button" class="btn btn-default"
                                ng-if="!bankOnly && tab === 0 && model.reportMode === 'adjusted'"
                                ng-click="addExternalRows(1)" ng-disabled="!canAddExternalRows()">
                            <i class="glyphicon glyphicon-plus" aria-hidden="true"></i> Tambah Baris
                        </button>
                        <button class="btn" ng-click="openTab(0)" ng-if="!bankOnly" ng-class="tab === 0 ? 'btn-primary' : 'btn-default'">External Expense</button>
                        <button class="btn" ng-click="openTab(1)" ng-if="!bankOnly" ng-class="tab === 1 ? 'btn-primary' : 'btn-default'">SO-FHR</button>
		            </div>

                    <div class="col-sm-12 m-b-md" ng-if="(bankOnly || (!bankOnly && tab === 0)) && model.reportMode == 'original'">
                        <div style="border:1px solid #dce3ec; background:#f8fafc; border-radius:8px; padding:14px; max-width:900px;">
                            <strong style="display:block; margin-bottom:8px;">Import Mutasi Rekening BCA</strong>
                            <div ng-if="statementClose.closed || (!bankOnly && canManageBcaStatementClosing())" style="margin-bottom:10px;">
                                <button type="button" class="btn btn-sm" ng-if="!bankOnly && canManageBcaStatementClosing()" ng-class="statementClose.closed ? 'btn-warning' : 'btn-default'" ng-click="toggleBcaStatementClosing()" ng-disabled="statementClose.loading || bcaImport.uploading">
                                    {{statementClose.closed ? 'Buka Kembali Periode Mutasi' : 'Mark as Closed'}}
                                </button>
                                <span ng-if="statementClose.closed" class="text-danger" style="margin-left:8px;">Periode ini sudah ditutup; upload statement dinonaktifkan.</span>
                            </div>
                            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <input type="file" file-model="bcaImport.file" file-change="bcaFileSelected($file)" accept=".csv,.pdf,text/csv,application/pdf">
                                <button type="button" class="btn btn-primary" ng-click="uploadBcaCsv()" ng-disabled="bcaImport.uploading || !bcaImport.file || statementClose.loading || statementClose.closed">
                                    {{bcaImport.uploading ? 'Memproses...' : 'Upload CSV/PDF BCA'}}
                                </button>
                            </div>
                            <div class="text-muted" style="font-size:12px; margin-top:8px;">
                                <span ng-if="bankOnly">Expense baru otomatis masuk ke Income/Expense. Jika kategori tidak terdeteksi, DB masuk ke OPERASIONAL. Uang masuk/CR dipakai untuk Rekonsiliasi Bank.</span>
                                <span ng-if="!bankOnly">Tinjau expense baru dari CSV/PDF sebelum disimpan. Transaksi yang sudah tercatat tetap dipertahankan.</span>
                            </div>
                            <div ng-if="bcaImport.summary" style="margin-top:10px;">
                                <strong>{{bcaImport.summary.total_rows}}</strong> transaksi dibaca &middot;
                                <strong>{{bcaImport.summary.debit_rows}}</strong> DB &middot;
                                <strong>{{bcaImport.summary.credit_rows}}</strong> CR &middot;
                                <strong>{{bcaImport.summary.so_fhr_skipped || 0}}</strong> SO-FHR direkonsiliasi &middot;
                                <strong>{{bcaImport.summary.category_unmatched}}</strong> kategori perlu dipilih manual
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-12 m-b-md" ng-if="!bankOnly && tab === 0 && model.reportMode == 'original' && canManageManagementFee()">
                        <div style="border:1px solid #dbeafe; border-radius:8px; padding:14px; background:#f8fbff; max-width:900px;">
                            <strong style="display:block; margin-bottom:4px;">Management Fee Bulanan</strong>
                            <small class="text-muted" style="display:block; margin-bottom:10px;">Buat atau update management fee untuk periode bulan yang dipilih.</small>
                            <div style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
                                <div style="min-width:160px;">
                                    <label>Management Fee (%)</label>
                                    <input type="number"
                                           class="form-control input-sm"
                                           min="0"
                                           step="0.01"
                                           ng-model="managementFee.percentage"
                                           ng-change="calculateManagementFee()"
                                           ng-blur="calculateManagementFee()">
                                </div>
                                <div style="min-width:190px;">
                                    <label>Basis nett omzet</label>
                                    <div class="form-control input-sm" style="background:#fff;">
                                        <span ng-if="!managementFee.loading">{{managementFee.basis | currency:"Rp."}}</span>
                                        <span ng-if="managementFee.loading">Menghitung...</span>
                                    </div>
                                </div>
                                <div style="min-width:190px;">
                                    <label>Expense management fee</label>
                                    <div class="form-control input-sm" style="background:#fff;">
                                        {{managementFee.amount | currency:"Rp."}}
                                    </div>
                                </div>
                                <button type="button"
                                        class="btn btn-success btn-sm"
                                        ng-click="applyManagementFeeOriginal()"
                                        ng-disabled="managementFee.saving || managementFee.loading || !managementFee.amount">
                                    {{managementFee.saving ? 'Menyimpan...' : 'Buat / Update Management Fee'}}
                                </button>
                            </div>
                            <small class="text-muted" style="display:block; margin-top:8px;">
                                Formula: persentase x (omzet - diskon - PB1 - service charge - semua fee). Tersimpan ke laporan asli dan otomatis dibuat juga di adjusted.
                            </small>
                        </div>
                    </div>

                    <div class="col-sm-12 m-b-md" ng-if="tab === 2 || bankOnly">
                        <div style="border:1px solid #dce3ec; background:#fff; border-radius:10px; padding:18px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                                <div>
                                    <strong style="display:block; font-size:16px;">Rekonsiliasi Pendapatan Bank</strong>
                                    <span class="text-muted" style="font-size:12px;" ng-if="bankRevenue.data">
                                        Penjualan {{bankRevenue.data.period.sales_start}} s/d {{bankRevenue.data.period.sales_end}} dibanding transfer H+1 {{bankRevenue.data.period.bank_start}} s/d {{bankRevenue.data.period.bank_end}}.
                                    </span>
                                </div>
                                <button type="button" class="btn btn-primary" ng-click="refreshBankRevenue()" ng-disabled="bankRevenue.loading">
                                    <i class="glyphicon glyphicon-refresh"></i>
                                    {{bankRevenue.loading ? 'Memuat...' : 'Refresh'}}
                                </button>
                            </div>

                            <div ng-if="bankRevenue.error" class="alert alert-danger" style="margin-bottom:12px;">{{bankRevenue.error}}</div>
                            <div ng-if="bankRevenue.loading" class="text-muted" style="padding:24px 0; text-align:center;">Menghitung penjualan, fee, dan transfer bank...</div>

                            <div ng-if="bankRevenue.data && !bankRevenue.loading">
                                <div class="alert alert-warning" ng-if="!bankRevenue.data.bank_import.period_complete" style="margin-bottom:14px;">
                                    Data bank belum lengkap sampai {{bankRevenue.data.period.bank_end}}.
                                    <span ng-if="bankRevenue.data.bank_import.max_date">Data terakhir yang sudah diimport: {{bankRevenue.data.bank_import.max_date}}.</span>
                                    Upload juga CSV bulan berikutnya yang memuat tanggal 1 agar penjualan hari terakhir ikut dibandingkan.
                                </div>
                                <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
                                    <div style="border:1px solid #e2e8f0; border-radius:8px; padding:12px 16px; min-width:220px;">
                                        <div class="text-muted" style="font-size:11px; text-transform:uppercase;">Penjualan Cash</div>
                                        <strong style="font-size:18px;">{{bankRevenue.data.cash_sales | currency:'Rp.'}}</strong>
                                    </div>
                                    <div style="border:1px solid #e2e8f0; border-radius:8px; padding:12px 16px; min-width:220px;">
                                        <div class="text-muted" style="font-size:11px; text-transform:uppercase;">Total Transfer Diterima</div>
                                        <strong style="font-size:18px;">{{bankRevenue.data.totals.bank_transfer | currency:'Rp.'}}</strong>
                                    </div>
                                    <div ng-if="!bankRevenue.data.bank_import.bank_end_date_uploaded" style="border:1px solid #e2e8f0; border-radius:8px; padding:12px 16px; min-width:220px;">
                                        <div class="text-muted" style="font-size:11px; text-transform:uppercase;">Dana Belum Diterima {{bankRevenue.data.period.bank_end}}</div>
                                        <input type="number"
                                               class="form-control"
                                               min="0"
                                               step="1"
                                               ng-model="bankRevenue.pendingDayOne"
                                               ng-change="savePendingDayOne()"
                                               placeholder="0"
                                               style="font-size:17px; font-weight:700; margin-top:5px;">
                                    </div>
                                    <div ng-if="bankRevenue.data.bank_import.bank_end_date_uploaded" style="border:1px solid #dcfce7; background:#f0fdf4; border-radius:8px; padding:12px 16px; min-width:220px;">
                                        <div class="text-muted" style="font-size:11px; text-transform:uppercase;">Mutasi {{bankRevenue.data.period.bank_end}}</div>
                                        <strong style="font-size:18px; color:#15803d;">Sudah terupload</strong>
                                        <small class="text-muted" style="display:block; margin-top:4px;">Input dana belum diterima tidak diperlukan.</small>
                                    </div>
                                    <div style="border:1px solid #e2e8f0; border-radius:8px; padding:12px 16px; min-width:250px;">
                                        <div class="text-muted" style="font-size:11px; text-transform:uppercase;">Selisih Setelah Penyesuaian</div>
                                        <strong style="font-size:18px;" ng-style="{'color': bankRevenueStatusColor(adjustedBankDifference() > -1 && adjustedBankDifference() < 1 ? 'MATCHED' : 'MISMATCH')}">
                                            {{adjustedBankDifference() | currency:'Rp.'}}
                                        </strong>
                                        <small class="text-muted" style="display:block; margin-top:4px;">Transfer diterima + dana belum diterima − seharusnya ditransfer</small>
                                    </div>
                                </div>

                                <div style="overflow-x:auto;">
                                    <table class="table table-striped table-bordered" style="margin-bottom:8px; min-width:950px;">
                                        <thead>
                                        <tr>
                                            <th>Platform</th>
                                            <th>Sumber Transfer Bank</th>
                                            <th class="text-right">Sales Sistem</th>
                                            <th class="text-right">Fee Sistem</th>
                                            <th class="text-right">Seharusnya Ditransfer</th>
                                            <th class="text-right">Transfer Bank</th>
                                            <th class="text-right">Selisih</th>
                                            <th>Status</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <tr ng-repeat-start="item in bankRevenue.data.platforms">
                                            <td>
                                                <button type="button"
                                                        class="btn btn-xs btn-default"
                                                        ng-click="item._open = !item._open"
                                                        style="margin-right:6px;">
                                                    <i class="glyphicon" ng-class="item._open ? 'glyphicon-chevron-down' : 'glyphicon-chevron-right'"></i>
                                                </button>
                                                <strong>{{item.name}}</strong>
                                            </td>
                                            <td>{{item.bank_source}} <span class="text-muted">({{item.bank_transactions}} transaksi)</span></td>
                                            <td class="text-right">{{item.sales | currency:'Rp.'}}</td>
                                            <td class="text-right">{{item.fee | currency:'Rp.'}}</td>
                                            <td class="text-right">{{item.expected_transfer | currency:'Rp.'}}</td>
                                            <td class="text-right">{{item.bank_transfer | currency:'Rp.'}}</td>
                                            <td class="text-right">{{item.difference | currency:'Rp.'}}</td>
                                            <td ng-style="{'color': bankRevenueStatusColor(item.status), 'font-weight':'600'}">{{bankRevenueStatusLabel(item.status)}}</td>
                                        </tr>
                                        <tr ng-repeat-end ng-if="item._open">
                                            <td colspan="8" style="background:#fff;">
                                                <div style="display:flex; gap:16px; flex-wrap:wrap;">
                                                    <div style="flex:1 1 520px; min-width:360px;">
                                                        <strong style="display:block; margin-bottom:8px;">Detail Sales/Fee Sistem</strong>
                                                        <div style="overflow-x:auto;">
                                                            <table class="table table-condensed table-bordered" style="margin-bottom:0; min-width:780px;">
                                                                <thead>
                                                                <tr>
                                                                    <th style="width:115px;">Tanggal Sales</th>
                                                                    <th style="width:70px;">Tipe</th>
                                                                    <th style="width:150px;">Payment</th>
                                                                    <th style="width:150px;">Kategori</th>
                                                                    <th>Referensi / Keterangan</th>
                                                                    <th class="text-right" style="width:150px;">Jumlah</th>
                                                                </tr>
                                                                </thead>
                                                                <tbody>
                                                                <tr ng-repeat="transaction in item.system_transactions">
                                                                    <td>{{transaction.cash_date}}</td>
                                                                    <td>{{transaction.type}}</td>
                                                                    <td>{{transaction.payment_name}}</td>
                                                                    <td>{{transaction.category_name}}</td>
                                                                    <td>
                                                                        <span>{{transaction.ref_no || '-'}}</span>
                                                                        <small class="text-muted" ng-if="transaction.remarks" style="display:block;">{{transaction.remarks}}</small>
                                                                    </td>
                                                                    <td class="text-right">{{transaction.amount | currency:'Rp.'}}</td>
                                                                </tr>
                                                                <tr ng-if="!item.system_transactions.length">
                                                                    <td colspan="6" class="text-center text-muted">Tidak ada transaksi sistem untuk platform ini.</td>
                                                                </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                    <div style="flex:1 1 420px; min-width:340px;">
                                                        <strong style="display:block; margin-bottom:8px;">Detail Transfer Bank</strong>
                                                        <div style="overflow-x:auto;">
                                                            <table class="table table-condensed table-bordered" style="margin-bottom:0; min-width:650px;">
                                                                <thead>
                                                                <tr>
                                                                    <th style="width:115px;">Tanggal Bank</th>
                                                                    <th>Deskripsi</th>
                                                                    <th class="text-right" style="width:150px;">Jumlah</th>
                                                                </tr>
                                                                </thead>
                                                                <tbody>
                                                                <tr ng-repeat="transaction in item.bank_transaction_details" ng-style="transaction.is_cash_deposit && {'opacity':'0.62'}">
                                                                    <td>{{transaction.transaction_date}}</td>
                                                                    <td>
                                                                        {{transaction.description}}
                                                                        <small class="text-muted" ng-if="transaction.is_cash_deposit" style="display:block;">Dikecualikan sebagai Setoran Cash</small>
                                                                    </td>
                                                                    <td class="text-right">{{transaction.amount | currency:'Rp.'}}</td>
                                                                </tr>
                                                                <tr ng-if="!item.bank_transaction_details.length">
                                                                    <td colspan="3" class="text-center text-muted">Tidak ada transfer bank untuk platform ini.</td>
                                                                </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                        </tbody>
                                        <tfoot>
                                        <tr style="font-weight:700; background:#f8fafc;">
                                            <td colspan="2">TOTAL REKONSILIASI</td>
                                            <td class="text-right">{{bankRevenue.data.totals.sales | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.fee | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.expected_transfer | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.bank_transfer | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.difference | currency:'Rp.'}}</td>
                                            <td></td>
                                        </tr>
                                        <tr style="font-weight:700; background:#eff6ff;">
                                            <td colspan="2">TOTAL SETELAH DANA BELUM DITERIMA</td>
                                            <td class="text-right">{{bankRevenue.data.totals.sales | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.fee | currency:'Rp.'}}</td>
                                            <td class="text-right">{{bankRevenue.data.totals.expected_transfer | currency:'Rp.'}}</td>
                                            <td class="text-right">{{adjustedBankTransfer() | currency:'Rp.'}}</td>
                                            <td class="text-right">{{adjustedBankDifference() | currency:'Rp.'}}</td>
                                            <td ng-style="{'color': bankRevenueStatusColor(adjustedBankDifference() > -1 && adjustedBankDifference() < 1 ? 'MATCHED' : 'MISMATCH')}">
                                                {{bankRevenueStatusLabel(adjustedBankDifference() > -1 && adjustedBankDifference() < 1 ? 'MATCHED' : 'MISMATCH')}}
                                            </td>
                                        </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <div ng-if="bankRevenue.data.other_system_sales.length || bankRevenue.data.other_transactions.length" style="margin-top:18px;">
                                    <strong style="display:block; margin-bottom:4px;">Detail Pendapatan Lain-lain</strong>
                                    <div ng-if="bankRevenue.data.other_system_sales.length" style="margin-bottom:14px;">
                                        <small class="text-muted" style="display:block; margin-bottom:8px;">Sales sistem yang masuk Pendapatan Lain-lain, termasuk Topup Investment dan Refund dari mutasi bank yang sudah ditandai.</small>
                                        <div style="overflow-x:auto;">
                                            <table class="table table-striped table-bordered" style="min-width:980px;">
                                                <thead>
                                                <tr>
                                                    <th style="width:130px;">Tanggal Sales</th>
                                                    <th style="width:180px;">Metode Pembayaran</th>
                                                    <th style="width:170px;">Kategori</th>
                                                    <th style="width:180px;">Referensi</th>
                                                    <th>Keterangan</th>
                                                    <th class="text-right" style="width:180px;">Jumlah Sistem</th>
                                                </tr>
                                                </thead>
                                                <tbody>
                                                <tr ng-repeat="transaction in bankRevenue.data.other_system_sales">
                                                    <td>{{transaction.cash_date}}</td>
                                                    <td>{{transaction.payment_name}}</td>
                                                    <td>{{transaction.category_name || '-'}}</td>
                                                    <td>{{transaction.ref_no || '-'}}</td>
                                                    <td>{{transaction.remarks || '-'}}</td>
                                                    <td class="text-right">{{transaction.amount | currency:'Rp.'}}</td>
                                                </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                    <div ng-if="bankRevenue.data.other_transactions.length">
                                    <small class="text-muted" style="display:block; margin-bottom:8px;">Centang Dikecualikan untuk mengeluarkan transaksi dari total rekonsiliasi. Topup Investment akan dibuat sebagai INCOME - INVESTMENT, sedangkan Refund dibuat sebagai EXPENSE minus sesuai kategori yang dipilih.</small>
                                    <div style="overflow-x:auto;">
                                        <table class="table table-striped table-bordered" style="min-width:1180px;">
                                            <thead>
                                            <tr>
                                                <th style="width:130px;">Tanggal</th>
                                                <th>Deskripsi Transaksi Bank</th>
                                                <th class="text-right" style="width:180px;">Jumlah</th>
                                                <th style="width:210px;">Refund Kategori</th>
                                                <th class="text-center" style="width:150px;">Dikecualikan</th>
                                                <th style="width:260px;">Aksi Cash Flow</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            <tr ng-repeat="transaction in bankRevenue.data.other_transactions" ng-style="transaction.is_cash_deposit && {'opacity':'0.62'}">
                                                <td>{{transaction.transaction_date}}</td>
                                                <td>
                                                    {{transaction.description}}
                                                    <small class="text-muted" ng-if="bankRevenueActionLabel(transaction)" style="display:block;">
                                                        Sudah dibuat: {{bankRevenueActionLabel(transaction)}} <span ng-if="transaction.cash_id">#{{transaction.cash_id}}</span>
                                                    </small>
                                                </td>
                                                <td class="text-right">{{transaction.amount | currency:'Rp.'}}</td>
                                                <td>
                                                    <select class="form-control input-sm"
                                                            ng-model="transaction.refund_category_id"
                                                            ng-options="cat.category_id as cat.category_name for cat in expenseCategories"
                                                            ng-disabled="transaction._saving">
                                                        <option value="">Pilih kategori</option>
                                                    </select>
                                                </td>
                                                <td class="text-center">
                                                    <input type="checkbox" ng-model="transaction.is_cash_deposit" ng-change="setCashDeposit(transaction)" ng-disabled="transaction._saving">
                                                    <small ng-if="transaction._saving" class="text-muted">Menyimpan...</small>
                                                </td>
                                                <td>
                                                    <button type="button"
                                                            class="btn btn-xs btn-default"
                                                            ng-click="markBankRevenueCashDeposit(transaction)"
                                                            ng-disabled="transaction._saving">
                                                        Setoran Kas
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-xs btn-success"
                                                            ng-click="markBankRevenueTopupInvestment(transaction)"
                                                            ng-disabled="transaction._saving">
                                                        Topup Investment
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-xs btn-warning"
                                                            ng-click="markBankRevenueRefund(transaction)"
                                                            ng-disabled="transaction._saving || !transaction.refund_category_id">
                                                        Refund (-Expense)
                                                    </button>
                                                </td>
                                            </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    </div>
                                </div>
                                <div ng-if="bankRevenue.data.cash_deposits.transactions" style="margin:8px 0; font-weight:600;">
                                    Transaksi dikecualikan dari rekonsiliasi: {{bankRevenue.data.cash_deposits.amount | currency:'Rp.'}} ({{bankRevenue.data.cash_deposits.transactions}} transaksi)
                                </div>
                                <small class="text-muted">Transfer bank menghitung transaksi CR hasil import CSV. Visionet Internasi dipetakan ke Grab, Dompet Anak Bangsa ke GoFood, Airpay ke ShopeeFood, UFood ke UFood, transaksi yang secara eksplisit memuat TikTok ke Refund TikTok, QPON Indonesia ke QPON, serta transfer merchant bank dan Kartu Kredit ke Bank Merchant. Transfer Roll&Rock tanpa keterangan TikTok, transaksi yang ditandai sebagai setoran cash, dan transaksi yang mengandung SO-FHR tidak dihitung sebagai pendapatan rekonsiliasi.</small>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-12 m-b-md" ng-if="bankOnly">
                        <div style="border:1px solid #dce3ec; background:#fff; border-radius:10px; padding:18px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                                <div>
                                    <strong style="display:block; font-size:16px;">Detail Mutasi Belanja Belum Masuk Expense</strong>
                                    <span class="text-muted" style="font-size:12px;">Konfirmasi hanya untuk mutasi yang sudah dicatat di Income/Expense laporan asli.</span>
                                </div>
                                <button type="button" class="btn btn-default btn-sm" ng-click="refreshUnrecordedBankMutations()" ng-disabled="unrecordedBankMutations.loading">
                                    <i class="glyphicon glyphicon-refresh"></i> {{unrecordedBankMutations.loading ? 'Memuat...' : 'Refresh'}}
                                </button>
                            </div>
                            <div class="alert alert-danger" ng-if="unrecordedBankMutations.error">{{unrecordedBankMutations.error}}</div>
                            <div class="text-muted" ng-if="!unrecordedBankMutations.loading && !unrecordedBankMutations.error && !unrecordedBankMutations.records.length" style="padding:10px 0;">
                                Tidak ada mutasi belanja yang belum masuk expense.
                            </div>
                            <div ng-if="unrecordedBankMutations.records.length" style="overflow-x:auto;">
                                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:8px;">
                                    <button type="button" class="btn btn-success btn-sm" ng-click="confirmSelectedUnrecordedBankMutations()" ng-disabled="unrecordedBankMutations.confirming || selectedUnrecordedBankMutationCount() === 0">
                                        {{unrecordedBankMutations.confirming ? 'Memproses...' : 'Konfirmasi Terpilih'}}
                                    </button>
                                    <span class="text-muted" style="font-size:12px;">{{selectedUnrecordedBankMutationCount()}} dipilih</span>
                                </div>
                                <table class="table table-striped table-bordered" style="min-width:900px; margin-bottom:0;">
                                    <thead><tr>
                                        <th class="text-center" style="width:42px;"><input type="checkbox" ng-model="unrecordedBankMutations.selectedAll" ng-change="toggleAllUnrecordedBankMutations()"></th>
                                        <th>No</th><th>Tanggal</th><th>Deskripsi Mutasi</th><th>Cabang</th><th class="text-right">Amount</th><th class="text-right">Saldo Mutasi</th><th>Action</th>
                                    </tr></thead>
                                    <tbody><tr ng-repeat="row in unrecordedBankMutations.records">
                                        <td class="text-center"><input type="checkbox" ng-model="row._selected" ng-disabled="row.confirming || !row.id"></td>
                                        <td>{{$index + 1}}</td><td>{{row.transaction_date}}</td><td>{{row.description}}</td><td>{{row.branch_code || '-'}}</td>
                                        <td class="text-right">{{row.amount | currency:'Rp.'}}</td><td class="text-right">{{row.balance | currency:'Rp.'}}</td>
                                        <td><button type="button" class="btn btn-success btn-xs" ng-click="confirmUnrecordedBankMutation(row)" ng-disabled="row.confirming || !row.id">{{row.confirming ? 'Memproses...' : 'Sudah tercatat'}}</button></td>
                                    </tr></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

            <div class="col-sm-12 m-b-md" ng-if="tab !== 2 || (bankOnly && bcaImport.expensesReady)">
            <span class="text-muted" ng-if="tab === 0 && externalLoading">
                Memuat data income/expense...
            </span>
            <span style="color:red;font-weight: bold;" ng-if="tab === 0 && externalError">
                {{externalError}}
            </span>
            <span style="color:red;font-weight: bold;" ng-if="somechanges">
                Ada perubahan pada laporan ini, klik simpan agar data tidak hilang.
            </span>
                <span style="color:blue;font-weight: bold;" ng-if="!somechanges && model.reportMode == 'original' && !externalLoading && !externalError">
                Data tersimpan!
            </span>
            <span style="color:blue;font-weight: bold;" ng-if="model.reportMode == 'adjusted'">
                Mode adjusted: perubahan di halaman ini hanya mempengaruhi laporan adjusted.
            </span>
                <button type="button"
                        class="btn btn-default btn-sm pull-right"
                        ng-if="tab === 0 && !bankOnly && !externalLoading && model.reportMode === 'original'"
                        ng-disabled="!canAddExternalRows()"
                        ng-click="addExternalRows(blankRowBatch)">
                    Tambah {{blankRowBatch}} baris
                </button>
            </div>

                <p class="col-sm-12 text-muted" ng-if="!bankOnly && tab === 0 && model.reportMode === 'adjusted' && canAddExternalRows() && !input.length">
                    Belum ada transaksi adjusted untuk periode ini.
                </p>

	            <div class="col-sm-12" ng-if="(tab === 0 || bankOnly) && !externalLoading && (!bankOnly || bcaImport.expensesReady)">
	                <table st-table="laporan" st-safe-src="laporan_st"
	                       class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                    <tr>
                        <th st-skip-natural="true">No</th>
                        <th st-skip-natural="true" >Jenis</th>
                        <th st-skip-natural="true" >Tanggal</th>
                        <th st-skip-natural="true" >Keterangan (HARUS DIISI)</th>
                        <th st-skip-natural="true"> Kategori</th>
                        <th st-skip-natural="true" >Jumlah</th>
                        <th st-skip-natural="true" >Catatan</th>
                        <th st-skip-natural="true" >Status</th>
                        <th st-skip-natural="true" ng-if="model.reportMode == 'adjusted'">Adjusted</th>
                    </tr>

                    </thead>
                    <tbody>
                    <tr ng-repeat="row in input">
                        <td>{{row.no}}
                        </td>
                        <td width="160px">
                            <select class="form-control"  ng-model="row.type" name="type" id="type"
                                    ng-change="changeType(row)">
                                <option ng-selected="row.type == x"  ng-repeat="x in typeList "
                                        >{{x}}</option>
                            </select>
                        </td>
                        <td width="190px">
                            <p class="input-group" style="max-width:450px">
                                <input  type="text"
                                        class="form-control"
                                        datepicker-popup="yyyy-MM-dd"
                                        ng-model="row.cash_date"
                                        is-open="row.openedUpload"
                                        datepicker-options="{{dateOptions}}"
                                        ng-required="true"
                                        close-text="Close"
                                        show-button-bar="false"
                                        required="">
                                <span class="input-group-btn">
                      <button type="button" class="btn btn-default" ng-click="openUploadStartDate($event, row)"><i class="glyphicon glyphicon-calendar"></i></button>
                      </span>
                            </p>

                        </td>
                        <td class="m-w-200"><input
                                type="text"
                                id="external-description-{{row.no}}"
                                ng-model="row.ref_no"
                                class="form-control"
                                ng-blur="checkChange(row, row.ref_no)"
                            >
                        </td>

	                        <td width="180px">
	                            <select class="form-control" ng-model="row.category_id" ng-options="x.id as x.name for x in row.categoryList" name="category_id">
	                                <option value="">Pilih kategori</option>
                            </select>
                            <small ng-if="row._bcaImported && !row._categoryMatched && !row.category_id" style="color:#b54708; display:block; margin-top:4px;">
                                Tag kategori belum ditemukan
                            </small>
                        </td>

                        <td class="m-w-200">
                            <input type="text"
                                   ng-if="model.reportMode === 'adjusted' && row.type === 'EXPENSE'"
                                   ng-model="row.amount"
                                   class="form-control">
                            <input
                                type="text"
                                ng-if="model.reportMode !== 'adjusted' || row.type !== 'EXPENSE'"
                                ng-model="row.amount"
                                class="form-control"
                                min="0" only-digits
                                >
                        </td>

                        <td class="m-w-200">
                            <input
                                type="text"
                                ng-model="row.remarks"
                                class="form-control"
                            >
                        </td>
                        <td width="160px">
                            <select class="form-control"  ng-model="row.unpaid" name="unpaid" id="unpaid">
                                <option ng-selected="row.unpaid == x.id"  ng-repeat="x in unpaidList "
                                        ng-value="x.id">{{x.name}}</option>
                            </select>
                        </td>
                        <td width="170px" ng-if="model.reportMode == 'adjusted'">
                            <label style="font-weight:400; margin-bottom:6px;">
                                <input type="checkbox" ng-model="row.include_adjusted">
                                Masuk adjusted
                            </label>
                            <span class="label"
                                  ng-class="row.include_adjusted ? 'label-success' : 'label-default'"
                                  style="display:block; width:max-content;">
                                {{row.include_adjusted ? 'Masuk laporan' : 'Dikeluarkan'}}
                            </span>
                        </td>
                    </tr>
	                    </tbody>
	                </table>
	            </div>

	            <div class="col-sm-12" ng-if="tab === 1 || bankOnly">
                    <div style="border:1px solid #dce3ec; background:#fff; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
                            <div>
                                <strong style="display:block;">Rekonsiliasi SO-FHR dari Bank</strong>
                                <small class="text-muted">Pembelian dan refund SO-FHR dari CSV tidak dimasukkan sebagai transaksi baru. Pembelian dibandingkan dengan Ingredients, Shipping, dan Other tools; refund dibandingkan dengan REFUND - SO-FHR di sistem.</small>
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="btn btn-default btn-sm" ng-click="refreshBcaSoReconciliation()" ng-disabled="bcaSoReconciliation.loading">
                                    <i class="glyphicon glyphicon-refresh"></i> {{bcaSoReconciliation.loading ? 'Memuat...' : 'Refresh'}}
                                </button>
                                <button type="button" class="btn btn-success btn-sm download-btn" ng-click="downloadBcaSoReconciliation()" ng-disabled="bcaSoReconciliation.loading || !bcaSoReconciliation.records.length">
                                    <i class="glyphicon glyphicon-download-alt"></i> Download CSV
                                </button>
                            </div>
                        </div>
                        <div class="alert alert-danger" ng-if="bcaSoReconciliation.error">{{bcaSoReconciliation.error}}</div>
                        <div class="text-muted" ng-if="!bcaSoReconciliation.loading && !bcaSoReconciliation.error && !bcaSoReconciliation.records.length" style="padding:8px 0;">
                            Belum ada transaksi SO-FHR dari CSV bank pada periode ini.
                        </div>
                        <div style="overflow-x:auto;" ng-if="bcaSoReconciliation.records.length">
                            <table class="table table-condensed table-bordered" style="background:#fff; margin-bottom:0; min-width:700px;">
                                <thead>
                                <tr>
                                    <th>Nomor SO-FHR</th>
                                    <th>Jenis</th>
                                    <th class="text-right">Nilai Bank</th>
                                    <th class="text-right">Nilai Sistem</th>
                                    <th class="text-right">Selisih</th>
                                    <th>Status</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr ng-repeat="item in bcaSoReconciliation.records">
                                    <td>{{item.so_fhr_ref || '-'}}</td>
                                    <td>{{item.transaction_label}}</td>
                                    <td class="text-right">{{item.bank_amount | currency:'Rp.'}}</td>
                                    <td class="text-right">{{item.system_amount | currency:'Rp.'}}</td>
                                    <td class="text-right">{{item.difference | currency:'Rp.'}}</td>
                                    <td ng-style="{'color': bcaReconciliationColor(item.status), 'font-weight':'600'}">{{bcaReconciliationLabel(item.status)}}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
	                <table st-table="laporanFhr" st-safe-src="laporanFhr_st" ng-if="!bankOnly"
	                       class="table table-striped custom-table md-padding" width="100%">
	                    <thead>
	                    <tr>
	                        <th st-skip-natural="true">No</th>
	                        <th st-skip-natural="true" >Jenis</th>
	                        <th st-skip-natural="true" >Tanggal</th>
	                        <th st-skip-natural="true" >Keterangan</th>
	                        <th st-skip-natural="true"> Kategori</th>
	                        <th st-skip-natural="true" >Jumlah</th>
	                        <th st-skip-natural="true" >Catatan</th>
	                        <th st-skip-natural="true" >Status</th>
	                    </tr>
	                    </thead>
	                    <tbody>
	                    <tr ng-repeat-start="row in inputFhr">
	                        <td>
                                <button class="btn btn-xs btn-default" style="margin-right:6px"
                                        ng-click="toggleFhrDetails(row)"
                                        ng-if="row.ref_no && (row.ref_no.indexOf('SO-FHR') === 0 || row.ref_no.indexOf('REFUND') === 0)">
                                    <span ng-if="!row._expanded">+</span>
                                    <span ng-if="row._expanded">-</span>
                                </button>
                                {{row.no}}
                            </td>
	                        <td width="160px">
	                            <select class="form-control" ng-model="row.type" name="typefhr" id="typefhr"
	                                    ng-change="changeType(row)">
	                                <option ng-selected="row.type == x" ng-repeat="x in typeList ">{{x}}</option>
	                            </select>
	                        </td>
	                        <td width="190px">
	                            <p class="input-group" style="max-width:450px">
	                                <input type="text"
	                                       class="form-control"
	                                       datepicker-popup="yyyy-MM-dd"
	                                       ng-model="row.cash_date"
	                                       is-open="row.openedUpload"
	                                       datepicker-options="{{dateOptions}}"
	                                       ng-required="true"
	                                       close-text="Close"
	                                       show-button-bar="false"
	                                       required="">
	                                <span class="input-group-btn">
	                                    <button type="button" class="btn btn-default" ng-click="openUploadStartDate($event, row)"><i class="glyphicon glyphicon-calendar"></i></button>
	                                </span>
	                            </p>
	                        </td>
	                        <td class="m-w-200">
	                            {{row.ref_no}}
	                        </td>
	                        <td width="180px">
	                            <select class="form-control" ng-model="row.category_id" name="category_idfhr" id="category_idfhr"
	                                    ng-change="checkChange(row, row.category_id)">
	                                <option ng-selected="row.category_id == x.id" ng-repeat="x in row.categoryList " ng-value="x.id">{{x.name}}</option>
	                            </select>
	                        </td>
	                        <td class="m-w-200">
	                            <input type="text"
                                       ng-model="row.amount"
                                       class="form-control"
                                       min="0"
                                       only-digits
                                       ng-disabled="!isSuperAdmin()"
                                       ng-blur="checkChange(row, row.amount)">
	                        </td>
	                        <td class="m-w-200">
	                            <input type="text" ng-model="row.remarks" class="form-control" ng-disabled="true">
	                        </td>
	                        <td width="160px">
	                            <select class="form-control" ng-model="row.unpaid" name="unpaidfhr" id="unpaidfhr" ng-disabled="true">
	                                <option ng-selected="row.unpaid == x.id" ng-repeat="x in unpaidList " ng-value="x.id">{{x.name}}</option>
	                            </select>
	                        </td>
	                    </tr>
                        <tr ng-repeat-end ng-if="row._expanded">
                            <td colspan="8" style="background:#fafafa">
                                <div ng-if="row._breakdownLoading">Loading detail...</div>
                                <div class="text-danger" ng-if="row._breakdownError">{{row._breakdownError}}</div>

                                <div ng-if="row._breakdown && row._breakdown.success === 1">
                                    <div style="margin-bottom:6px">
                                        <strong>Detail: {{row._breakdown.bucket}}</strong>
                                        <span ng-if="row._breakdown.base_code">({{row._breakdown.base_code}})</span>
                                    </div>

                                    <div ng-if="row._breakdown.bucket === 'shipping'">
                                        Shipping charges: Rp. {{row._breakdown.shipping_charges | number:2}}
                                    </div>

                                    <div ng-if="row._breakdown.items && row._breakdown.items.length">
                                        <table class="table table-condensed table-bordered" style="margin-bottom:0">
                                            <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Item</th>
                                                <th style="width:120px">Qty</th>
                                                <th style="width:140px">Unit Nett</th>
                                                <th style="width:160px">Total</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            <tr ng-repeat="it in row._breakdown.items">
                                                <td>{{$index + 1}}</td>
                                                <td>{{it.item_name}}</td>
                                                <td>{{it.qty}}</td>
                                                <td>Rp. {{it.unit_nett | number:2}}</td>
                                                <td>Rp. {{it.total | number:2}}</td>
                                            </tr>
                                            </tbody>
                                            <tfoot>
                                            <tr>
                                                <th colspan="4" style="text-align:right">Total</th>
                                                <th>Rp. {{row._breakdown.total | number:2}}</th>
                                            </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </td>
                        </tr>
	                    </tbody>
	                </table>
	            </div>
	        </div>
	    </div>
