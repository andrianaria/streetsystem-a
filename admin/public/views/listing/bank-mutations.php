<div style="height:100%;margin:0 0 0 5px;">
    <div class="panel panel-default">
        <div class="panel-heading"><h1 class="panel-title">Mutasi Bank</h1></div>
        <div class="panel-body">
            <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin-bottom:16px;">
                <div><label>Outlet</label><select class="form-control" ng-model="model.outlet" ng-change="changeOutlet()" ng-options="outlet.id as outlet.name for outlet in outletList track by outlet.id"></select></div>
                <div><label>Periode</label><div class="input-group"><input class="form-control" type="text" datepicker-popup="yyyy-MM" ng-model="model.period" is-open="datepicker.opened" datepicker-options="{{dateOptions}}" datepicker-mode="'month'" ng-change="reload()"><span class="input-group-btn"><button class="btn btn-default" type="button" ng-click="openMonth($event)"><i class="glyphicon glyphicon-calendar"></i></button></span></div></div>
                <button type="button" class="btn btn-primary" ng-click="reload()" ng-disabled="loading"><i class="glyphicon glyphicon-refresh"></i> {{loading ? 'Memuat...' : 'Refresh'}}</button>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
                <input class="form-control" style="max-width:280px;" placeholder="Cari deskripsi atau cabang" ng-model="qcksearch.query">
                <select class="form-control" style="max-width:160px;" ng-model="typeFilter"><option value="">Semua Tipe</option><option value="DB">Debit</option><option value="CR">Credit</option></select>
                <select class="form-control" style="max-width:190px;" ng-model="reconciledFilter"><option value="">Semua Status</option><option value="yes">Sudah dikonfirmasi</option><option value="no">Belum dikonfirmasi</option></select>
                <span class="text-muted" style="padding-top:8px;">{{summary.total}} mutasi &middot; {{summary.debit}} debit &middot; {{summary.credit}} credit</span>
            </div>
            <div class="alert alert-danger" ng-if="error">{{error}}</div>
            <div class="text-muted" ng-if="!loading && !error && !(records | filter:matches).length" style="padding:20px 0; text-align:center;">Belum ada mutasi bank pada periode ini.</div>
            <div style="overflow-x:auto;" ng-if="records.length">
                <table class="table table-striped table-bordered" style="min-width:1120px; margin-bottom:0;">
                    <thead><tr><th>No</th><th>Tanggal</th><th>Tipe</th><th>Deskripsi</th><th>Cabang</th><th>Kategori</th><th class="text-right">Amount</th><th class="text-right">Saldo</th><th>File</th><th>Status</th></tr></thead>
                    <tbody><tr ng-repeat="row in records | filter:matches">
                        <td>{{$index + 1}}</td><td>{{row.transaction_date}}</td><td><span class="label" ng-class="row.transaction_type == 'DB' ? 'label-danger' : 'label-success'">{{row.transaction_type}}</span></td>
                        <td>{{row.description}}</td><td>{{row.branch_code || '-'}}</td><td>{{row.category_name || 'Belum dipetakan'}}</td>
                        <td class="text-right">{{row.amount | currency:'Rp.'}}</td><td class="text-right">{{row.balance | currency:'Rp.'}}</td><td>{{row.source_filename}}</td>
                        <td><span class="label" ng-class="row.manual_reconciled == 1 ? 'label-success' : 'label-default'">{{row.manual_reconciled == 1 ? 'Sudah tercatat' : 'Belum dikonfirmasi'}}</span><div class="text-muted" style="font-size:11px;" ng-if="row.is_so_fhr == 1">SO-FHR</div></td>
                    </tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
