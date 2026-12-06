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
            <h1 class="panel-title"> Online Platform Recap  </h1>

        </div>

        <div class="panel-body">
            <div class="col-xs-12 m-b-sm">
                <div class="col-xs-12">
                    Outlet:
                    <p class="input-group" style="max-width:250px">
                        <select ng-change="changeOutlet()" ng-model="model.outlet" name="outlet" id="outlet"
                                ng-options="x.id as x.name for x in outletList track by x.id"></select>
                    </p>

                </div>
                <div class="col-xs-12">
                    Tanggal:
                    <p class="input-group" style="max-width:250px">
                        <input  type="text"
                                class="form-control"
                                datepicker-popup="yyyy-MM"
                                ng-model="model.period"
                                is-open="datepicker.openedModel"
                                datepicker-options="{{dateOptions1}}"
                                ng-required="true"
                                close-text="Close"
                                show-button-bar="false"
                                required=""
                                datepicker-mode="'month'"
                                ng-change="changeOutlet()"
                        >
                        <span class="input-group-btn">
                      <button type="button" class="btn btn-default" ng-click="openModelStartDate($event)"><i class="glyphicon glyphicon-calendar"></i></button>
                      </span>
                    </p>
                </div>

            </div>

            <div class="col-xs-12 m-l-sm m-b-sm">
                Platform:
                <p class="input-group" style="max-width:250px">
                    <select  ng-change="openOption()" ng-model="model.payment" name="payment" id="payment">
                        <option ng-selected="model.payment == x.payment_id" ng-repeat="x in paymentList "
                                ng-value="x.payment_id">{{x.payment_name}}</option>
                    </select>
                </p>
            </div>


            <div class="col-sm-12">
                <br> <h2>Total Nett : {{total  | currency:"Rp."}}</h2><br>
                <table st-table="laporan" st-safe-src="laporan_st"
                       class="table table-striped custom-table md-padding" width="100%">
                    <thead>
                    <tr>
                        <th st-skip-natural="true">No</th>
                        <th st-skip-natural="true" >Tanggal</th>
                        <th st-skip-natural="true" >Gross</th>
                        <th st-skip-natural="true" >Fee</th>
                        <th st-skip-natural="true" >Nett</th>
                        <th>Actual</th>
                        <th>Selisih</th>
                        <th></th>
                    </tr>

                    </thead>
                    <tbody>
                    <tr ng-repeat="row in recapData ">

                    <td>{{$index+1}}
                    </td>
                    <td width="160px">
                        {{row.cash_date_in | date:'dd MMM yyyy'}}
                    </td>
                    <td class="m-w-200">
                        {{row.amount_in | currency:"Rp."}}
                    </td>

                    <td class="m-w-200">
                        {{row.amount_exp | currency:"Rp."}}
                    </td>
                    <td class="m-w-200">
                        {{row.amount_net | currency:"Rp."}}
                    </td>
                    <td class="m-w-200">
                        {{row.amount_net | currency:"Rp."}}
                    </td>
                    <td class="m-w-200">
                        {{row.amount_net | currency:"Rp."}}
                    </td>
                    <td class="m-w-200">
                        {{row.amount_net | currency:"Rp."}}
                    </td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
