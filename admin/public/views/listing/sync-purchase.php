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
            <h1 class="panel-title"> Sync Purchase Data </h1>
        </div>
        <div class="panel-body">
            <div class="col-xs-12 m-b-sm">
                <div class="col-xs-12">
                    Outlet:
                    <p class="input-group" style="max-width:300px">
                        <select ng-model="model.outlet" name="outlet" id="outlet">
                            <option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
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
                        <button class="btn btn-primary" ng-click="syncPurchase()">Sync Purchase Data</button>
                    </p>
                    <p class="text-muted" ng-if="notification">{{notification}}</p>
                    <div ng-if="isSyncing" style="max-width:520px;">
                        <div class="progress" style="margin-bottom:6px;">
                            <div class="progress-bar progress-bar-striped active" role="progressbar" style="width:100%">
                                Sync in progress...
                            </div>
                        </div>
                        <div class="text-muted" style="font-size:12px;">Mohon tunggu sampai proses selesai.</div>
                    </div>
                </div>
            </div>

            <div class="col-xs-12" ng-if="lastResult && lastResult.details">
                <h4>Copied</h4>
                <div class="row">
                    <div class="col-xs-12 col-md-6" ng-if="lastResult.details.so && lastResult.details.so.length > 0">
                        <h5>SO</h5>
                        <div style="max-height:260px; overflow:auto; border:1px solid #ddd; padding:8px; background:#fafafa;">
                            <div ng-repeat="x in lastResult.details.so track by $index" style="font-family:monospace; font-size:12px;">
                                {{x.code}} ({{x.shipping_date}}) ingredients={{x.ingredients_total}} ship={{x.shipping_charges}} other={{x.other_total}}
                            </div>
                        </div>
                    </div>
                    <div class="col-xs-12 col-md-6" ng-if="lastResult.details.sr && lastResult.details.sr.length > 0">
                        <h5>SR</h5>
                        <div style="max-height:260px; overflow:auto; border:1px solid #ddd; padding:8px; background:#fafafa;">
                            <div ng-repeat="x in lastResult.details.sr track by $index" style="font-family:monospace; font-size:12px;">
                                {{x.code}} ({{x.shipping_date}}) amount={{x.amount}} action={{x.action}}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xs-12" ng-if="lastResult">
                <h4>Result</h4>
                <pre style="max-height:300px; overflow:auto;">{{lastResult | json}}</pre>
            </div>
        </div>
    </div>
</div>
