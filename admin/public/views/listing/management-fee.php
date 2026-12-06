<div style="height:100%; margin:0 0 0 5px;">
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Management Fee</h1>
        </div>
        <div class="panel-body">
            <div class="row" style="margin-bottom:14px;">
                <div class="col-sm-4">
                    <label>Outlet</label>
                    <select class="form-control" ng-model="model.outlet" ng-change="reload()">
                        <option value="">Semua Outlet</option>
                        <option ng-repeat="x in outletList" ng-value="x.id">{{x.name}}</option>
                    </select>
                </div>
                <div class="col-sm-3">
                    <label>Periode</label>
                    <p class="input-group">
                        <input type="text"
                               class="form-control"
                               datepicker-popup="yyyy-MM"
                               ng-model="model.period"
                               is-open="datepicker.opened"
                               datepicker-options="{{dateOptions}}"
                               close-text="Close"
                               show-button-bar="false"
                               ng-change="reload()">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default" ng-click="openMonth($event)">
                                <i class="glyphicon glyphicon-calendar"></i>
                            </button>
                        </span>
                    </p>
                </div>
                <div class="col-sm-3">
                    <label>Status</label>
                    <select class="form-control" ng-model="model.status" ng-options="x.id as x.name for x in statusList" ng-change="reload()"></select>
                </div>
                <div class="col-sm-2" style="padding-top:25px;">
                    <button class="btn btn-default" ng-click="reload()" ng-disabled="loading">
                        {{loading ? 'Memuat...' : 'Refresh'}}
                    </button>
                </div>
            </div>

            <div class="text-muted" ng-if="loading" style="padding:18px; text-align:center;">Memuat invoice management fee...</div>

            <div style="overflow-x:auto;" ng-if="!loading">
                <table class="table table-striped table-bordered custom-table" style="min-width:1000px;">
                    <thead>
                    <tr>
                        <th>No</th>
                        <th>Invoice</th>
                        <th>Tanggal</th>
                        <th>Outlet</th>
                        <th>Ref</th>
                        <th class="text-right">Basis</th>
                        <th class="text-right">%</th>
                        <th class="text-right">Amount</th>
                        <th>Status</th>
                        <th>Paid At</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="row in records">
                        <td>{{$index + 1}}</td>
                        <td>{{row.invoice_no}}</td>
                        <td>{{row.invoice_date}}</td>
                        <td>{{row.outlet_name}}</td>
                        <td>{{row.ref_no}}</td>
                        <td class="text-right">{{row.basis_amount | currency:"Rp."}}</td>
                        <td class="text-right">{{row.percentage}}%</td>
                        <td class="text-right">{{row.amount | currency:"Rp."}}</td>
                        <td>
                            <span class="label label-success" ng-if="row.status == 'PAID'">PAID</span>
                            <span class="label label-warning" ng-if="row.status != 'PAID'">UNPAID</span>
                        </td>
                        <td>{{row.paid_at || '-'}}</td>
                        <td>
                            <button class="btn btn-xs btn-primary download-btn" ng-click="downloadInvoice(row)">
                                <i class="glyphicon glyphicon-download-alt"></i> Download PDF
                            </button>
                            <button class="btn btn-xs btn-success"
                                    ng-if="row.status != 'PAID'"
                                    ng-click="markPaid(row)"
                                    ng-disabled="row._saving">
                                {{row._saving ? 'Menyimpan...' : 'Mark Paid'}}
                            </button>
                        </td>
                    </tr>
                    <tr ng-if="!records.length">
                        <td colspan="11" class="text-center text-muted">Belum ada invoice management fee untuk filter ini.</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
