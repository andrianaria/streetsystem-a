<?php

include_once($_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>


<div style="height:100%;margin: 0px 0px 0px 5px;">

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Daftar Supplier  </h1>
        </div>

        <div class="panel-body">


        <div class="col-sm-12 m-b-md" >
            <button class="btn btn-default" ng-click="createSupplier()">Buat Supplier</button>
        </div>

        <div class="row m-b-md " ng-if="openCreate">
            <hr />
            <div class="row m-l-lg">

                <div class="col-xs-5" >
                    <div class="form-group">
                   <label  >Nama Supplier</label>
                        <div ><input
                                type="text"
                                ng-model="new.supplier_name"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Alamat</label>
                        <div ><input
                                type="text"
                                ng-model="new.address"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Nomor Telepon</label>
                        <div ><input
                                type="text"
                                ng-model="new.contact_number"
                                class="form-control"
                            ></div>
                    </div>
                </div>

                <div class="col-xs-5">

                    <div class="form-group">
                        <label  >Nama PIC</label>
                        <div ><input
                                type="text"
                                ng-model="new.contact_person"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Email</label>
                        <div ><input
                                type="text"
                                ng-model="new.email"
                                class="form-control"
                            ></div>

                    </div>
                    <div class="form-group">
                        <label  >CC Email</label>
                        <div ><input
                                type="text"
                                ng-model="new.cc_email"
                                class="form-control"
                            ></div>

                    </div>
                    <div class="form-group">
                        <label  >Order Melalui (WA, SMS, TOKOPEDIA, EMAIL, dll)</label>
                        <div ><input
                                type="text"
                                ng-model="new.order_by"
                                class="form-control"
                            ></div>

                    </div>
                </div>
            </div>
            <div class="row m-l-lg">
                <button class="btn btn-primary" ng-click="saveSupplier()">Simpan</button>
            </div>
            <hr />

        </div>


        <div class="col-xs-12 col-sm-12 m-b-md">

            <input style="width:300px;" type="text" ng-model="qcksearch.query" class="form-control pull-left m-r-xs"
                       placeholder="Quick search" >
                <span class="btn-label text-lg text-muted text-u-c pull-right bold m-l-xs ">
                    Displaying {{(suppliers|filter:searchSupplier).length}} of {{suppliers.length}} row(s)
                </span>
        </div>

        <div class="col-sm-12" >
                      <table st-table="suppliers" st-safe-src="suppliers_st"
                               class="table table-striped custom-table md-padding">
                            <thead>
                            <tr>
                                <th st-skip-natural="true" st-sort="supplier_name">Nama Supplier</th>
                                <th st-skip-natural="true" st-sort="address">Alamat</th>
                                <th st-skip-natural="true" st-sort="contact_number">Nomor Telp.</th>
                                <th st-skip-natural="true" st-sort="contact_person">Nama PIC</th>
                                <th st-skip-natural="true" st-sort="email">Email</th>
                                <th st-skip-natural="true" st-sort="email">CC Email</th>
                                <th st-skip-natural="true" st-sort="order_by">Order By</th>
                            </tr>

                            </thead>
                            <tbody>
                            <tr ng-repeat="supplier in suppliers | filter:searchSupplier">

                                <td class="m-w-200"> <input
                                        type="text"
                                        ng-model="supplier.supplier_name"
                                        ng-blur="saveData(supplier.supplier_name, 'supplier_name', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>
                                <td class="m-w-200"> <input
                                        type="text"
                                        ng-model="supplier.address"
                                        ng-blur="saveData(supplier.address, 'address', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td class="m-w-200">
                                    <input
                                        type="text"
                                        ng-model="supplier.contact_number"
                                        ng-blur="saveData(supplier.contact_number, 'contact_number', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>
                                <td class="m-w-200">
                                    <input
                                        type="text"
                                        ng-model="supplier.contact_person"
                                        ng-blur="saveData(supplier.contact_person, 'contact_person', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td>
                                    <input
                                        type="text"
                                        ng-model="supplier.email"
                                        ng-blur="saveData(supplier.email, 'email', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>
                                <td>
                                    <input
                                        type="text"
                                        ng-model="supplier.cc_email"
                                        ng-blur="saveData(supplier.cc_email, 'cc_email', supplier.supplier_id)"
                                        class="form-control"
                                    >
                                </td>

                                <td>
                                    <input
                                        type="text"
                                        ng-model="supplier.order_by"
                                        ng-blur="saveData(supplier.order_by, 'order_by', supplier.supplier_id)"
                                        class="form-control"
                                    >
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
