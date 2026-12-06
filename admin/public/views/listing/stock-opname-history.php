<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%;margin: 0px 0px 0px 5px;">
    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">History Stock Opname</h1>
        </div>
        <div class="panel-body">
            <div class="row m-b-md">
                <div class="col-sm-3">
                    Outlet:
                    <select class="form-control" ng-change="changeFilter()" ng-model="model.outlet">
                        <option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
                    </select>
                </div>
                <div class="col-sm-3">
                    Tanggal Awal:
                    <p class="input-group">
                        <input type="text"
                               class="form-control"
                               datepicker-popup="yyyy-MM-dd"
                               ng-model="model.date_start"
                               is-open="datepicker.openedStart"
                               datepicker-options="{{dateOptions}}"
                               close-text="Close"
                               show-button-bar="false"
                               ng-change="changeFilter()">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" ng-click="openStartDate($event)">
                                <i class="glyphicon glyphicon-calendar"></i>
                            </button>
                        </span>
                    </p>
                </div>
                <div class="col-sm-3">
                    Tanggal Akhir:
                    <p class="input-group">
                        <input type="text"
                               class="form-control"
                               datepicker-popup="yyyy-MM-dd"
                               ng-model="model.date_end"
                               is-open="datepicker.openedEnd"
                               datepicker-options="{{dateOptions}}"
                               close-text="Close"
                               show-button-bar="false"
                               ng-change="changeFilter()">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" ng-click="openEndDate($event)">
                                <i class="glyphicon glyphicon-calendar"></i>
                            </button>
                        </span>
                    </p>
                </div>
                <div class="col-sm-2">
                    Rows:
                    <select class="form-control" ng-model="model.pageSize" ng-options="x for x in pageSizeList" ng-change="changeFilter()"></select>
                </div>
                <div class="col-sm-1" style="padding-top:20px;">
                    <button type="button" class="btn btn-primary" ng-click="loadHistory(1)">Cari</button>
                </div>
            </div>

            <div class="alert alert-danger" ng-if="error">{{error}}</div>
            <div class="text-muted" ng-if="loading">Memuat history...</div>

            <div class="table-responsive" ng-if="!loading">
                <table class="table table-striped table-bordered custom-table">
                    <thead>
                    <tr>
                        <th>No</th>
                        <th>Tanggal Opname</th>
                        <th>Status</th>
                        <th>Type</th>
                        <th>Dibuat Oleh</th>
                        <th>Dibuat Tanggal</th>
                        <th>Diubah Oleh</th>
                        <th>Item Terisi</th>
                        <th>Total Value</th>
                        <th>Activity</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="row in history">
                        <td>{{((model.page - 1) * model.pageSize) + $index + 1}}</td>
                        <td>{{row.date_of_stock_taking | date:'dd MMM yyyy'}} {{row.time_of_stock_taking}}</td>
                        <td>{{row.status || '-'}}</td>
                        <td>{{row.type || '-'}}</td>
                        <td>{{row.created_by_name || row.created_by || '-'}}</td>
                        <td>{{row.created_date | date:'dd MMM yyyy'}}</td>
                        <td>{{row.last_modified_by_name || row.last_modified_by || '-'}}</td>
                        <td>{{row.filled_item_count || 0}} / {{row.item_count || 0}}</td>
                        <td>{{row.total_value | currency:"Rp."}}</td>
                        <td>
                            <button type="button" class="btn btn-primary btn-xs" ng-click="openDetail(row)">
                                <i class="glyphicon glyphicon-search"></i> Lihat detail
                            </button>
                        </td>
                    </tr>
                    <tr ng-if="!history.length">
                        <td colspan="10" class="text-center text-muted">Tidak ada history stock opname pada filter ini.</td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="row" ng-if="!loading">
                <div class="col-sm-6 text-muted">
                    Total {{model.total || 0}} data, halaman {{model.page}} / {{model.totalPages}}
                </div>
                <div class="col-sm-6 text-right">
                    <button type="button" class="btn btn-default btn-sm" ng-click="prevPage()" ng-disabled="model.page <= 1">Prev</button>
                    <button type="button" class="btn btn-default btn-sm" ng-click="nextPage()" ng-disabled="model.page >= model.totalPages">Next</button>
                </div>
            </div>
        </div>
    </div>
</div>
