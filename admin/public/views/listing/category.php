<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>

<div style="height:100%;margin: 0px 0px 0px 5px;" ng-controller="CategoryController">
    <?php
    echo_err();
    echo_res();
    ?>
    <style>
        .category-toolbar { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin-bottom:16px; }
        .category-toolbar .field { min-width:220px; }
        .row-inactive { opacity:0.65; background:#fafafa; }
        .category-switch-wrap { display:flex; align-items:center; justify-content:center; }
        .category-switch { position:relative; display:inline-block; width:46px; height:24px; margin:0; }
        .category-switch input { opacity:0; width:0; height:0; }
        .category-switch-slider { position:absolute; cursor:pointer; inset:0; background:#d0d5dd; transition:.2s ease; border-radius:999px; }
        .category-switch-slider:before { position:absolute; content:""; width:18px; height:18px; left:3px; top:3px; background:#fff; transition:.2s ease; border-radius:50%; box-shadow:0 1px 2px rgba(16,24,40,.25); }
        .category-switch input:checked + .category-switch-slider { background:#2563eb; }
        .category-switch input:focus + .category-switch-slider { box-shadow:0 0 0 3px rgba(37,99,235,.18); }
        .category-switch input:checked + .category-switch-slider:before { transform:translateX(22px); }
        .category-switch input:disabled + .category-switch-slider { cursor:not-allowed; opacity:.65; }
    </style>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Category Setup</h1>
        </div>

        <div class="panel-body">
            <div class="col-sm-12 m-b-md">
                <button class="btn btn-primary" ng-click="addRow()">Tambah Category</button>
                <button class="btn btn-default" ng-click="reload()">Refresh</button>
            </div>

            <div class="col-sm-12 m-b-md">
                <div class="category-toolbar">
                    <div class="field">
                        <label style="display:block; margin-bottom:6px;">Search Category</label>
                        <input type="text" class="form-control" ng-model="filters.search" placeholder="Cari nama / type / remarks">
                    </div>
                    <div class="field" style="min-width:160px;">
                        <label style="display:block; margin-bottom:10px;">Filter</label>
                        <label style="font-weight:normal;">
                            <input type="checkbox" ng-model="filters.showInactive">
                            Show inactive
                        </label>
                    </div>
                </div>
            </div>

            <div class="col-sm-12">
                <table class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                    <tr>
                        <th style="width:60px">ID</th>
                        <th style="min-width:240px">Nama</th>
                        <th style="width:140px">Type</th>
                        <th style="width:220px">Payment (default 0)</th>
                        <th style="width:120px">Is Fee</th>
                        <th style="width:120px">Active</th>
                        <th style="width:150px">Masuk Laporan Profit</th>
                        <th style="width:110px">Dipakai</th>
                        <th>Remarks</th>
                        <th style="width:210px">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="row in filteredRows()" ng-class="{'row-inactive': !row.is_active}">
                        <td>{{row.category_id || '-'}}</td>
                        <td>
                            <input type="text" class="form-control" ng-model="row.category_name" placeholder="Category name">
                        </td>
                        <td>
                            <select class="form-control" ng-model="row.type">
                                <option value="EXPENSE">EXPENSE</option>
                                <option value="INCOME">INCOME</option>
                            </select>
                        </td>
                        <td>
                            <select class="form-control" ng-model="row.payment_id">
                                <option value="0">0 - NONE</option>
                                <option ng-repeat="p in payments" ng-value="p.id">{{p.id}} - {{p.name}}</option>
                            </select>
                        </td>
                        <td style="text-align:center">
                            <div class="category-switch-wrap">
                                <label class="category-switch">
                                    <input type="checkbox" ng-model="row.is_fee" ng-change="toggleFee(row, !row.is_fee)" ng-disabled="row._saving">
                                    <span class="category-switch-slider"></span>
                                </label>
                            </div>
                        </td>
                        <td style="text-align:center">
                            <div class="category-switch-wrap">
                                <label class="category-switch">
                                    <input type="checkbox" ng-model="row.is_active" ng-change="toggleActive(row, !row.is_active)" ng-disabled="row._saving">
                                    <span class="category-switch-slider"></span>
                                </label>
                            </div>
                        </td>
                        <td style="text-align:center">
                            <div class="category-switch-wrap">
                                <label class="category-switch" title="Jika mati, transaksi tetap mengurangi cash flow tetapi tidak dihitung sebagai expense laporan profit.">
                                    <input type="checkbox" ng-model="row.include_in_profit" ng-change="toggleIncludeInProfit(row, !row.include_in_profit)" ng-disabled="row._saving">
                                    <span class="category-switch-slider"></span>
                                </label>
                            </div>
                        </td>
                        <td style="text-align:center">
                            <span ng-if="(row.usage_count + row.fee_usage_count) > 0">{{row.usage_count + row.fee_usage_count}}</span>
                            <span ng-if="(row.usage_count + row.fee_usage_count) == 0">0</span>
                        </td>
                        <td>
                            <input type="text" class="form-control" ng-model="row.remarks" placeholder="Remarks">
                        </td>
                        <td>
                            <button class="btn btn-success btn-sm" ng-click="saveRow(row)" ng-disabled="row._saving">Simpan</button>
                            <button class="btn btn-danger btn-sm" ng-click="deleteRow(row)" ng-disabled="!row.category_id || row._saving || (row.usage_count + row.fee_usage_count) > 0">Hapus</button>
                        </td>
                    </tr>
                    <tr ng-if="filteredRows().length == 0">
                        <td colspan="10" style="text-align:center; color:#777;">Tidak ada category yang cocok dengan filter.</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
