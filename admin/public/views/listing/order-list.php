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
            <h1 class="panel-title"> Daftar Order  </h1>
        </div>
        <div class="panel-body">
            <div class="col-sm-12 m-b-sm" ng-if="user.role_id == '1' || user.role_id == '4'">
                Outlet:
                <select  ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet">
                    <option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
                </select>
            </div>
            <div class="col-sm-12 m-b-md" >
                <h4>PERHATIAN!</h4>
                <ul>
                    <li>Perubahan order melalui pusat dialihkan menggunakan KORA</li>
                    <li>Detail login dan cara menggunakan dikirimkan ke masing-masing email outlet</li>
                    <li>Akses monitor mitra: <span>Mitra KORA — integrasi belum dikonfigurasi</span></li>
                    <li>Harap order minimal H-2 agar mengantisipasi ketersediaan bahan baik di KORA maupun di outlet</li>
                    <li>Hari Minggu tidak ada pengiriman</li>
                </ul>
            </div>
            <div class="col-sm-12 m-b-md" >
                <button class="btn btn-default" ui-sref="app.createorder" ng-if="model.outlet == 1">Order Barang</button>
                <span><button class="btn btn-default">Order via KORA</button> — integrasi belum dikonfigurasi</span>
            </div>
            <div class="col-xs-12 col-sm-12 m-b-md">
                <input style="width:300px;" type="text" ng-model="qcksearch.query" class="form-control pull-left m-r-xs"
                           placeholder="Quick search" >
                    <span class="btn-label text-lg text-muted text-u-c pull-right bold m-l-xs ">
                        Displaying {{(orders|filter:searchOrder).length}} of {{orders.length}} row(s)
                    </span>
            </div>
            <div class="col-sm-12" >
              <table st-table="orders" st-safe-src="orders_st"
                       class="table table-striped custom-table md-padding">
                    <thead>
                        <tr>
                            <th st-skip-natural="true" st-sort="number">Status</th>
                            <th st-skip-natural="true" st-sort="number">No. Order</th>
                            <th st-skip-natural="true" st-sort="supplier_id">Supplier</th>
                            <th st-skip-natural="true" st-sort="created_date">Tanggal</th>
                            <th st-skip-natural="true" st-sort="created_by">Dibuat Oleh</th>
                            <th st-skip-natural="true" st-sort="subtotal">Total Estimasi</th>
                            <th st-skip-natural="true" st-sort="total">Total Setelah Pengiriman</th>
                            <th st-skip-natural="true" st-sort="is_delivered">Status Terima</th>
                            <th st-skip-natural="true" st-sort="is_paid">Status Pembayaran</th>
                            <th st-skip-natural="true"">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="order in orders | filter:searchOrder">
                            <td ng-class="{'red-status' : order.status == 'void'}">{{order.status}}</td>
                            <td class="m-w-200"><a  ui-sref="app.vieworder({id:{{order.order_id}}})"> {{order.number}}</a></td>
                            <td class="m-w-200">{{order.supplier_name}}</td>
                            <td>{{order.order_date}}</td>
                            <td>{{order.name}}</td>
                            <td>{{order.subtotal | currency : 'Rp'}}</td>
                            <td>{{order.delivery_total | currency : 'Rp'}}</td>
                            <td>{{order.is_delivered ? 'Diterima' : 'Belum Diterima'}}</td>
                            <td>{{order.is_paid ? 'Lunas' : 'Belum dibayar'}} </td>
                            <td>
                                <button class="btn" ng-if="order.status != 'void' && !order.is_delivered && !order.is_paid" ng-click="void(order.order_id)">
                                    <i class="fa fa-ban m-r-md icon_action" aria-hidden="true" ></i> Batal
                                </button>
                                <button class="btn" ng-if="!order.is_delivered && order.status == 'sent'" ng-click="saveData('true', 'is_delivered', order.order_id)">
                                    <i class="fa fa-check-circle icon_action" aria-hidden="true" ></i>Diterima
                                </button>
                                <span ng-if="user.role_id == '1' || user.role_id == '4'">
                                <button class="btn" ng-if="!order.is_paid && order.status == 'sent'" ng-click="saveData('true', 'is_paid', order.order_id)">
                                    <i class="fa fa-money m-r-md icon_action" aria-hidden="true" ></i>Dibayar
                                </button>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
