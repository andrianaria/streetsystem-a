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
            <h1 class="panel-title"> Daftar Produk  </h1>
        </div>

        <div class="panel-body">

        <div class="col-sm-12 m-b-sm">
            Outlet:
            <select ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet"
                    ng-options="x.id as x.name for x in outletList track by x.id"></select>

        </div>


        <div class="col-sm-12 m-b-md" >
            <button class="btn btn-default" ng-click="createProduct()">Buat Produk</button>
        </div>

        <div class="row m-b-md " ng-if="openCreate">
            <hr />
            <div class="row m-l-lg">

                <div class="col-xs-5" >
                    <div class="form-group">
                   <label  >Nama Produk</label>
                        <div ><input
                                type="text"
                                ng-model="new.ingredient_name"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Supplier</label>
                        <div >
                            <select class="form-control"  ng-model="new.supplier_id" name="newsupplier" id="newsupplier">
                                <option  ng-repeat="x in supplierList "
                                         ng-value="x.id">{{x.name}}</option>
                            </select></div>
                    </div>
                    <div class="form-group">
                        <label  >Harga (Dalam Rupiah)</label>
                        <div ><input
                                type="text"
                                ng-model="new.price"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Catatan</label>
                        <div ><input
                                type="text"
                                ng-model="new.remarks"
                                class="form-control"
                            ></div>
                    </div>
                </div>

                <div class="col-xs-5">

                    <div class="form-group">
                        <label  >Unit</label>
                        <div ><input
                                type="text"
                                ng-model="new.unit"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Min. Stock (Angka saja, batas bawah stok)</label>
                        <div ><input
                                type="text"
                                ng-model="new.min_stock"
                                class="form-control"
                            ></div>

                    </div>
                    <div class="form-group">
                        <label  >Kebutuhan stock per minggu (Angka saja)</label>
                        <div ><input
                                type="text"
                                ng-model="new.order_stock"
                                class="form-control"
                            ></div>

                    </div>
                </div>
            </div>
            <div class="row m-l-lg">
                <button class="btn btn-primary" ng-click="saveIngredient()">Simpan</button>
            </div>
            <hr />

        </div>


        <div class="col-xs-12 col-sm-12 m-b-md">

            <input style="width:300px;" type="text" ng-model="qcksearch.query" class="form-control pull-left m-r-xs"
                       placeholder="Quick search" >
                <span class="btn-label text-lg text-muted text-u-c pull-right bold m-l-xs ">
                    Displaying {{(ingredients|filter:searchProduct).length}} of {{ingredients.length}} row(s)
                </span>
        </div>

        <div class="col-sm-12" >
                      <table st-table="ingredients" st-safe-src="ingredients_st"
                               class="table table-striped custom-table md-padding">
                            <thead>
                            <tr>
                                <th st-skip-natural="true" st-sort="ingredient_name">Nama Product</th>
                                <th st-skip-natural="true" st-sort="supplier_id">Supplier</th>
                                <th st-skip-natural="true" st-sort="price">Harga</th>

                                <th st-skip-natural="true" st-sort="min_stock">Minimal Stock</th>
                                <th st-skip-natural="true" st-sort="order_stock">Kebutuhan Per Minggu</th>
                                <th st-skip-natural="true" st-sort="unit">Unit</th>
                                <th st-skip-natural="true" st-sort="remarks">Catatan</th>
                                <th st-skip-natural="true" st-sort="remarks">Status</th>
                            </tr>

                            </thead>
                            <tbody>
                            <tr ng-repeat="ingredient in ingredients | filter:searchProduct">

                                <td class="m-w-200"> <input
                                        type="text"
                                        ng-model="ingredient.ingredient_name"
                                        ng-blur="saveData(ingredient.ingredient_name, 'ingredient_name', ingredient.ingredient_id)"
                                        class="form-control"
                                    >
                                </td>
                                <td class="m-w-200">
                                    <select  ng-change="saveData(ingredient.supplier_id, 'supplier_id', ingredient.ingredient_id)"
                                             ng-model="ingredient.supplier_id"
                                                               name="supplier_id" id="supplier_id">
                                        <option ng-selected="ingredient.supplier_id == x.id" ng-repeat="x in supplierList "
                                                ng-value="x.id">{{x.name}}</option>
                                    </select>
                                </td>

                                <td >
                                    <input
                                        type="text"
                                        ng-model="ingredient.price"
                                        ng-blur="saveData(ingredient.price, 'price', ingredient.ingredient_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td>
                                    <input
                                        type="text"
                                        ng-model="ingredient.min_stock"
                                        ng-blur="saveData(ingredient.min_stock, 'min_stock', ingredient.ingredient_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td>
                                    <input
                                        type="text"
                                        ng-model="ingredient.order_stock"
                                        ng-blur="saveData(ingredient.order_stock, 'order_stock', ingredient.ingredient_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td >
                                    {{ingredient.unit}}
                                </td>


                                <td>
                                    <input
                                        type="text"
                                        ng-model="ingredient.remarks"
                                        ng-blur="saveData(ingredient.remarks, 'remarks', ingredient.ingredient_id)"
                                        class="form-control"
                                    >
                                </td>
                                <td class="m-w-200">
                                    <select  ng-change="saveData(ingredient.active, 'active', ingredient.ingredient_id)"
                                             ng-model="ingredient.active"
                                             name="active" id="active">
                                        <option ng-selected="ingredient.active == x.id" ng-repeat="x in activeList "
                                                ng-value="x.id">{{x.name}}</option>
                                    </select>
                                </td>

                            </tr>
                            </tbody>
                        </table>
                        <!--<script type="text/ng-template" id="myModalContent.html">
                            <div ng-include="'/templates/modals/product-info.modal.html'"></div>
                        </script>-->

            </div>


        </div>

        </div>
    </div>
