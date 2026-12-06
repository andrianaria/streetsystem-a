<?php
include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>
<div style="height:100%;margin: 0px 0px 0px 5px;">
    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Sync Data </h1>
        </div>
        <div class="panel-body">
            <div class="col-xs-12 m-b-sm">
                <div class="col-xs-12">
                    Outlet:
                    <p class="input-group" style="max-width:250px">
                        <select ng-change="changeAccount()" ng-model="model.account" name="account" id="account">
                            <option ng-selected="model.account == x.id" ng-repeat="x in accountList " ng-value="x.id">{{x.bank_name}} ({{x.account_no}}-{{x.account_name}})</option>
                        </select>
                    </p>
                </div>
                <div class="col-xs-12">
                    Bulan:
                    <p class="input-group" style="max-width:250px">
                        <input type="text" class="form-control" datepicker-popup="yyyy-MM" ng-model="model.period" is-open="datepicker.openedModel" datepicker-options="{{dateOptions1}}" ng-required="true" close-text="Close" show-button-bar="false" required="" datepicker-mode="'month'">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" ng-click="openModelStartDate($event)">
                                <i class="glyphicon glyphicon-calendar"></i>
                            </button>
                        </span>
                    </p>
                </div>
                <div class="col-xs-12">
                    <p>
                        <button class="btn btn-primary" ng-click="syncData()">Sync Data</button>
                        <button class="btn btn-primary download-btn" ng-click="downloadReport()"><i class="glyphicon glyphicon-download-alt"></i> Download Report</button>
                    </p>
                </div>
            </div>

            <div class="col-xs-12 col-sm-12 m-b-md" style="height:70px">
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Total Balance di Bank:</span> <br />
                    <span class="balance">{{ totalBank | currency:"Rp." }}</span>
                </div>
                <div class="col-xs-1"></div>
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Total Refund belum ditransfer: </span><br />
                    <span class="balance">{{ total_refund | currency:"Rp." }}</span>
                </div>
                <div class="col-xs-1"></div>
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Total Birthday belum ditransfer:</span> <br />
                    <span class="balance">{{ total_birthday | currency:"Rp." }}</span>
                </div>

            </div>

            <div class="col-xs-12 m-t-lg">
                <p>
                    <input style="width:300px;" type="text" ng-model="qcksearch.query" class="form-control m-r-xs m-l-sm m-t-lg" placeholder="Quick search">
                    <span class="btn-label text-lg text-muted text-u-c pull-right bold m-l-xs ">
                    </span>
                </p>
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding account-table">
                    <thead>
                        <tr>
                            <td colspan="2">LAST BALANCE</td>
                        </tr>
                    </thead>

                    <tbody>
                        <tr ng-repeat="row in balance | filter:searchStock">
                            <td>{{row.name}}
                            </td>
                            <td width="160px">
                                {{row.amount |currency:"Rp."}}
                            </td>
                        </tr>
                        <tr>
                            <td>TOTAL</td>
                            <td>{{totalBalance |currency :"Rp."}}</td>
                        </tr>
                        <tr>
                            <td></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding account-table">
                    <thead>
                        <tr>
                            <td colspan="2">CASH END BALANCE (Petty Cash)</td>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="row in cash | filter:searchStock">
                            <td>{{row.name}}
                            </td>
                            <td width="160px">
                                {{row.cash_end |currency:"Rp."}}
                            </td>
                        </tr>
                        <tr>
                            <td>TOTAL</td>
                            <td>{{totalCash |currency:"Rp."}}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
