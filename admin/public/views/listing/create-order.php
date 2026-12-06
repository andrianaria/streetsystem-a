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
            <h1 class="panel-title"> Buat Order </h1>
        </div>

        <div class="col-sm-12 m-b-md">
            <button class="btn btn-default" ui-sref="app.order">Back</button>
        </div>
        <div class="panel-body">
            <div class="col-sm-12 m-b-sm">
                Outlet:
                <select ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet"
                        ng-options="x.id as x.name for x in outletList track by x.id"></select>

            </div>

            <div class="col-sm-12 m-b-md">
                <p>Instruksi:<br>
                    1. Hanya masukkan angka di Jumlah Misal : 1, 0.5, 0.1 - Gunakan titik untuk koma). <br>
                    2. Untuk barang yang tidak ingin dipesan biarkan jumlah 0 <br>
                    3. Cukup kirim sekali saja agar tidak double order <br>
                    <br>
                </p>
                <input style="width:300px;" type="text" ng-model="qcksearch.query" class="form-control pull-left m-r-xs" placeholder="Quick search">
                <span class="btn-label text-lg text-muted text-u-c pull-right bold m-l-xs ">
                    Displaying {{(ingredients|filter:searchIngredient).length}} of {{ingredients.length}} row(s)
                </span>
            </div>


            <div class="col-sm-12">
                <table st-table="ingredients" st-safe-src="ingredients_st" class="table table-striped custom-table md-padding">
                    <thead>
                        <tr>
                            <th st-skip-natural="true" st-sort="product">Supplier</th>
                            <th st-skip-natural="true" st-sort="product">Produk</th>
                            <th st-skip-natural="true" st-sort="stock">Jumlah</th>
                            <th st-skip-natural="true" st-sort="unit">Unit</th>
                            <th st-skip-natural="true" st-sort="notes">Harga</th>
                            <th st-skip-natural="true" st-sort="remarks">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="order in ingredients | filter:searchIngredient">
                            <td>{{order.supplier}}</td>
                            <td>{{order.product}}</td>
                            <td class="m-w-200">
                                <input type="number" ng-model="order.quantity" ng-blur="checkChange(order.quantity)" class="form-control" style="width:80px;" min="0" only-digits>
                            </td>
                            <td>{{order.unit}}</td>
                            <td>{{order.price | currency : 'Rp' }}</td>
                            <td class="m-w-200">
                                {{order.price * order.quantity | currency : 'Rp'}}
                            </td>
                        </tr>
                        <tr>
                            <td colspan="5">ESTIMASI TOTAL*</td>
                            <td>{{ getTotal() | currency : 'Rp' }}</td>
                        </tr>
                        <tr>
                            <td>Keterangan</td>
                            <td colspan="5"><textarea ng-model="remarks" style=" width: 100%; height: 100px;"></textarea></td>
                        </tr>
                    </tbody>
                </table>
                <button class="btn btn-default" ng-click="submitOrder()" ng-disabled="!enableButton">Kirim</button> <br>
                <p class="m-t-md">
                    *Hanya estimasi, total sebenarnya bisa berubah sesuai dengan harga dan quantity yang dikirim
                    (misalnya ikan bisa lebih KGnya, dan harganya dinamis sesuai harga pasar)
                </p>

            </div>
        </div>
    </div>
</div>
