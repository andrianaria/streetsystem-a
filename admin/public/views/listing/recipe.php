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
            <h1 class="panel-title">Hitung biaya resep dari tiap menu</h1>
        </div>
        <div class="panel-body">
            <div class="col-sm-12 m-b-sm">
                Menu:
                <select ng-change="changeMenu()" ng-model="model.menu" name="menu" id="menu">
                    <option ng-selected="model.menu == x.id" ng-repeat="x in menuList " ng-value="x.id">{{x.name}}</option>
                </select>
                <!-- <button class="btn btn-primary" ng-click="export()">Export Cost</button>
                <button class="btn btn-primary" ng-click="export()">Export Gramasi</button>-->
            </div>
            <div class="col-xs-12 col-sm-12 m-b-md" style="height:70px">
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Harga Jual: </span><br />
                    <span class="balance">{{ unit_price | currency:"Rp." }}</span>
                </div>
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Harga Modal:</span> <br />
                    <span class="balance">{{ base_price | currency:"Rp." }}</span>
                </div>
                <div class="col-xs-3 top-balance">
                    <span class="balance-title">Profit:</span> <br />
                    <span class="balance">{{ profit | currency:"Rp." }}</span>
                </div>
                <div class="col-xs-2 top-balance">
                    <span class="balance-title">HPP (%):</span> <br />
                    <span class="balance">{{ percentage | number:2 }}%</span>
                </div>
            </div>
            <div class="col-sm-12">
                <button class="btn btn-primary" ng-click="saveData()">Simpan</button>
                <table st-table="laporan" st-safe-src="laporan_st" class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                        <tr>
                            <th st-skip-natural="true">No</th>
                            <th st-skip-natural="true">Nama bahan baku</th>
                            <th class="m-w-100">Unit (Fraction)</th>
                            <th st-skip-natural="true">Berat</th>
                            <th st-skip-natural="true">Keterangan</th>
                            <th st-skip-natural="true">Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="row in cogs">
                            <td>{{$index+1}}
                            </td>
                            <td class="m-w-200">
                                <select ng-disabled="disableForm" class="form-control" ng-model="row.ingredient_id" name="ingredient_id" id="ingredient_id" ng-change="checkIngredients(row, $index)">
                                    <option ng-selected="row.ingredient_id == x.id" ng-repeat="x in ingredients" ng-value="x.id">{{x.name}}</option>
                                </select>
                            </td>
                            <td class="m-w-200">
                                {{row.unit}}
                            </td>
                            <td class="m-w-200">
                                <input type="number" ng-model="row.measurement" class="form-control" min="0" only-digits ng-blur="checkIngredients(row, $index)" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.remarks" class="form-control" ng-disabled="disableForm">
                            </td>
                            <td class="m-w-200">
                                <input type="text" ng-model="row.cost" class="form-control" ng-disabled="true">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
