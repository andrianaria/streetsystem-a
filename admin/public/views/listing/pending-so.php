<?php
include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>
<style>
    .pending-so-page .panel-body{padding:18px 20px 24px}
    .pending-so-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:16px}
    .pending-so-search{width:320px;max-width:100%}
    .pending-so-meta{color:#7c8798;font-size:12px}
    .pending-so-table-wrap{border:1px solid #dfe5ee;overflow-x:auto}
    .pending-so-table{min-width:1180px;margin:0}
    .pending-so-table th{white-space:nowrap;font-size:11px;text-transform:uppercase;letter-spacing:.2px}
    .pending-so-table td{font-size:12px;vertical-align:middle}
    .pending-so-table .number{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
    .pending-so-table select,.pending-so-table input{min-width:110px;height:30px;padding:5px 8px}
    .pending-so-status{display:inline-flex;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;background:#fff7df;color:#9a6700}
    @media(max-width:700px){.pending-so-toolbar{align-items:stretch;flex-direction:column}.pending-so-search{width:100%}}
</style>
<div class="pending-so-page" style="height:100%;margin:0;">
    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Pending Sales Order </h1>
        </div>
        <div class="panel-body">

            <div class="pending-so-toolbar">
                <input type="search" ng-model="qcksearch.query" class="form-control pending-so-search" placeholder="Cari nomor SO atau outlet..." aria-label="Cari nomor SO atau outlet">
                <span class="pending-so-meta">{{(list | filter:searchStock).length}} SO pending</span>
            </div>
            <div class="pending-so-table-wrap">
                <table class="table table-striped custom-table md-padding pending-so-table">
                    <thead>
                    <tr>
                        <th st-skip-natural="true" >No</th>
                        <th st-skip-natural="true" >Id</th>
                        <th st-skip-natural="true" >Outlet</th>
                        <th st-skip-natural="true" >Code</th>
                        <th st-skip-natural="true" >Type</th>
                        <th st-skip-natural="true" >Status</th>
                        <th st-skip-natural="true" >Delivery</th>
                        <th st-skip-natural="true" >Payment</th>
                        <th st-skip-natural="true" >Tanggal Order</th>
                        <th st-skip-natural="true" >Subtotal</th>
                        <th st-skip-natural="true" >Shipping</th>
                        <th st-skip-natural="true" >Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="row in list | filter:searchStock">
                        <td>{{$index + 1}}</td>
                        <td width="160px">{{row.id}}</td>
                        <td width="190px">{{row.name}}</td>
                        <td class="m-w-200">{{row.code}}</td>
                        <td class="m-w-200">
                            <select class="form-control"  ng-model="row.type" name="type" id="type"
                                    ng-change="saveChanges(row)">
                                <option ng-selected="row.type == x"  ng-repeat="x in type "
                                >{{x}}</option>
                            </select></td>
                        <td class="m-w-200">
                            <select class="form-control"  ng-model="row.order_status" name="status" id="status"
                                                    ng-change="saveChanges(row)">
                                <option ng-selected="row.order_status == x"  ng-repeat="x in status "
                                >{{x}}</option>
                            </select></td>
                        <td><span class="pending-so-status">{{row.delivery_status}}</span></td>
                        <td><span class="pending-so-status">{{row.payment_status}}</span></td>
                        <td class="m-w-200">{{row.ordered_at}}</td>
                        <td class="number">{{row.subtotal_nett | currency:"Rp."}}</td>
                        <td><input
                                type="text"
                                ng-model="row.shipping_charges"
                                class="form-control"
                                ng-blur="saveChanges(row)"
                            ></td>
                        <td class="number">{{row.total_bill | currency:"Rp."}}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
