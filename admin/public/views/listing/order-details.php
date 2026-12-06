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
            <h1 class="panel-title"> Detail Order No. {{order[0].number}}  </h1>
        </div>
        <div class="panel-body">
            <div class="col-sm-12 m-b-md" >
                <button class="btn btn-default" ui-sref="app.order">Back</button>
            </div>
            <div class="col-sm-12 m-b-sm" >
                <table>
                    <tr>
                        <td>Supplier :</td>
                        <td>{{order[0].supplier_name}}</td>
                    </tr>
                    <tr>
                        <td>Tanggal Order :</td>
                        <td>{{order[0].order_date}}</td>
                    </tr>
                    <tr>
                        <td>Dibuat Oleh :</td>
                        <td>{{order[0].name}}</td>
                    </tr>
                    <tr>
                        <td>Status :</td>
                        <td>{{order[0].is_delivered ? 'Terkirim' : 'Belum Dikirim'}} - {{order[0].is_paid ? 'Lunas' : 'Belum dibayar'}}</td>
                    </tr>
                    <tr>
                        <td>Keterangan :</td>
                        <td>{{order[0].remarks}}</td>
                    </tr>
                </table>
            </div>
            <div class="col-sm-12" >
              <table st-table="orders" st-safe-src="orders_st"
                       class="table table-striped custom-table md-padding">
                    <thead>
                    <tr>
                        <th st-skip-natural="true" st-sort="product">Produk</th>
                        <th st-skip-natural="true" st-sort="stock">Jumlah Order</th>
                        <th st-skip-natural="true" st-sort="stock">Jumlah yang dikirim *</th>
                        <th st-skip-natural="true" st-sort="unit">Unit</th>
                        <th st-skip-natural="true" st-sort="notes">Harga Estimasi</th>
                        <th st-skip-natural="true" st-sort="notes">Harga Pasar **</th>
                        <th st-skip-natural="true" st-sort="remarks">Total Estimasi</th>
                        <th st-skip-natural="true" st-sort="remarks">Total Order</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="detail in details">
                        <td>{{detail.ingredient_name}}</td>
                        <td>{{detail.quantity}}</td>
                        <td ng-if="outlet[0]['franchise'] == 1">{{detail.delivery_quantity}}</td>
                        <td ng-if="outlet[0]['franchise'] == 0"><input
                                type="text"
                                ng-model="detail.delivery_quantity"
                                ng-blur="saveDataDetail(detail, detail.delivery_quantity, 'delivery_quantity', detail.id)"
                                class="form-control"
                            ></td>
                        <td>{{detail.unit}}</td>
                        <td>{{detail.unit_price | currency : 'Rp' }}</td>
                        <td ng-if="outlet[0]['franchise'] == 1">{{detail.delivery_price | currency : 'Rp' }}</td>
                        <td ng-if="outlet[0]['franchise'] == 0"><input
                                type="text"
                                ng-model="detail.delivery_price"
                                ng-blur="saveDataDetail(detail, detail.delivery_price, 'delivery_price', detail.id)"
                                class="form-control"
                            ></td>
                        <td>{{detail.subtotal| currency : 'Rp'}}
                        <td>{{detail.delivery_total | currency : 'Rp'}}
                        </td>
                    </tr>
                    <tr>
                        <td colspan="7" class="text-right">BIAYA KIRIM</td>
                        <td ng-if="outlet[0]['franchise'] == 1">{{ order[0].shipping_fee | currency : 'Rp' }}</td>
                        <td ng-if="outlet[0]['franchise'] == 0"><input
                                type="text"
                                ng-model="order[0].shipping_fee"
                                ng-blur="saveDataOrderParent(order[0].shipping_fee, 'shipping_fee', order[0].order_id)"
                                class="form-control"
                            ></td>
                    </tr>
                    <tr>
                        <td colspan="7" class="text-right">BIAYA LAIN-LAIN</td>
                        <td ng-if="outlet[0]['franchise'] == 1">{{ order[0].other_fee | currency : 'Rp' }}</td>
                        <td ng-if="outlet[0]['franchise'] == 0"><input
                                type="text"
                                ng-model="order[0].other_fee"
                                ng-blur="saveDataOrderParent(order[0].other_fee, 'other_fee', order[0].order_id)"
                                class="form-control"
                            ></td>
                    </tr>
                    <tr>
                        <td colspan="7" class="text-right">DISKON</td>
                        <td ng-if="outlet[0]['franchise'] == 1">-{{ order[0].discount | currency : 'Rp' }}</td>
                        <td ng-if="outlet[0]['franchise'] == 0"><input
                                type="text"
                                ng-model="order[0].discount"
                                ng-blur="saveDataOrderParent(order[0].discount, 'discount', order[0].order_id)"
                                class="form-control"
                            ></td>
                    </tr>
                    <tr>
                        <td colspan="7" class="text-right">TOTAL <br>
                            <span>Total estimasi ketika order*** : {{ order[0].total | currency : 'Rp' }}</span></td>
                        <td>{{ order[0].delivery_total | currency : 'Rp' }} <br>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <p>
                Keterangan: (info yang akan diubah oleh admin saat barang dikirim) <br>
                    * Adalah jumlah kuantitas barang asli yang dikirimkan sesuai invoice <br>
                    ** Harga saat ini dapat berubah-ubah sesuai keadaan pasar <br>
                    *** Informasi total estimasi saat order, bisa berbeda dengan total invoice sebenarnya<br>
                </p>
            </div>
        </div>
    </div>
</div>
