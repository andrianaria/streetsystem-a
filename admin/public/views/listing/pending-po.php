<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php"); ?>
<style>
    .pending-po-page .panel-body{padding:18px 20px 24px}
    .pending-po-toolbar{display:grid;grid-template-columns:minmax(220px,1.2fr) 150px 150px minmax(360px,1fr);gap:12px;align-items:end;margin-bottom:16px}
    .pending-po-field label{display:block;color:#697586;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.25px;margin-bottom:6px}
    .pending-po-field .form-control{width:100%;height:35px}
    .pending-po-dates{display:flex;gap:6px}.pending-po-dates .input-group{margin:0;min-width:0}
    .pending-po-table-wrap{border:1px solid #dfe5ee;overflow-x:auto}
    .pending-po-table{min-width:1120px;margin:0}
    .pending-po-table th{white-space:nowrap;font-size:11px;text-transform:uppercase;letter-spacing:.2px}
    .pending-po-table td{font-size:12px;vertical-align:middle}
    .pending-po-table select,.pending-po-table input{min-width:110px;height:30px;padding:5px 8px}
    .pending-po-table .number{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
    .pending-po-badge{display:inline-flex;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;white-space:nowrap}
    .pending-po-badge.is-unpaid{background:#fff0e8;color:#c2410c}.pending-po-badge.is-paid{background:#e9f8f0;color:#16734a}
    .pending-po-badge.is-overdue{background:#fee2e2;color:#b91c1c}.pending-po-badge.is-current{background:#eef2f7;color:#64748b}
    .pending-po-summary{display:flex;justify-content:space-between;align-items:center;color:#7c8798;font-size:12px;margin:0 0 10px}
    .pending-po-pagination{display:flex;align-items:center;justify-content:center;gap:10px;padding-top:14px}
    @media(max-width:900px){.pending-po-toolbar{grid-template-columns:1fr}}
    @media(max-width:600px){.pending-po-toolbar{grid-template-columns:1fr}.pending-po-dates{flex-direction:column}}
</style>
<div class="pending-po-page" style="height:100%;margin:0;">
    <?php echo_err(); echo_res(); ?>
    <div class="panel panel-default">
        <div class="panel-heading"><h1 class="panel-title">Purchase Order List</h1></div>
        <div class="panel-body">
            <div class="pending-po-toolbar">
                <div class="pending-po-field"><label for="pending-po-search">Cari PO</label><input id="pending-po-search" type="search" ng-model="qcksearch.query" ng-change="resetPage()" class="form-control pending-po-search" placeholder="Nomor PO atau supplier..."></div>
                <div class="pending-po-field"><label>Status Dokumen</label><select class="form-control" ng-model="model.status" ng-change="changeStatus()"><option value="all">Semua Status</option><option ng-repeat="x in status" value="{{x}}">{{x | capitalize}}</option></select></div>
                <div class="pending-po-field"><label>Status Pembayaran</label><select class="form-control" ng-model="paymentFilter" ng-change="resetPage()"><option value="all">Semua</option><option value="pending">Unpaid</option><option value="finished">Paid</option><option value="void">Void</option></select></div>
                <div class="pending-po-field"><label>Periode Order</label><div class="pending-po-dates">
                    <div class="input-group"><input type="text" class="form-control" datepicker-popup="dd-MM-yyyy" ng-model="model.first" is-open="datepicker.openedModel" datepicker-options="dateOptions1" close-text="Tutup" show-button-bar="false" ng-change="changePeriod()" ng-disabled="isNotAdmin()"><span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openModelStartDate($event)" aria-label="Tanggal mulai"><i class="glyphicon glyphicon-calendar"></i></button></span></div>
                    <div class="input-group"><input type="text" class="form-control" datepicker-popup="dd-MM-yyyy" ng-model="model.end" is-open="datepicker.openedEndModel" datepicker-options="dateOptions1" close-text="Tutup" show-button-bar="false" ng-change="changePeriod()" ng-disabled="isNotAdmin()"><span class="input-group-btn"><button type="button" class="btn btn-default" ng-click="openModelEndDate($event)" aria-label="Tanggal akhir"><i class="glyphicon glyphicon-calendar"></i></button></span></div>
                </div></div>
            </div>
            <div class="pending-po-summary"><label><input type="checkbox" ng-model="showNoFiles" ng-change="resetPage()"> Tampilkan PO tanpa file saja</label><span>{{filteredPO().length}} PO ditemukan</span></div>
            <div class="pending-po-table-wrap"><table class="table table-striped custom-table md-padding font-xs pending-po-table">
                <thead><tr><th></th><th>No</th><th>Id</th><th>Code</th><th>Supplier</th><th>Status</th><th>Delivery</th><th>Payment</th><th>Tanggal Order</th><th>File</th><th>Subtotal</th><th>Shipping</th><th>Total</th></tr></thead>
                <tbody>
                    <tr ng-repeat-start="row in visiblePO">
                        <td><button class="btn btn-sm btn-default" ng-click="toggleAttachments(row)" aria-label="Lihat attachment"><i class="glyphicon" ng-class="{'glyphicon-chevron-down': row.showAttachments, 'glyphicon-chevron-right': !row.showAttachments}"></i></button></td>
                        <td>{{pageStart() + $index + 1}}</td><td>{{row.id}}</td><td><strong>{{row.code}}</strong></td><td>{{row.supplier_name}}</td>
                        <td><select class="form-control" ng-model="row.document_status" ng-change="saveChanges(row)"><option ng-repeat="x in status">{{x}}</option></select></td>
                        <td><span class="pending-po-badge is-current">{{row.receiving_status}}</span></td>
                        <td><select class="form-control" ng-model="row.payment_status" ng-change="saveChanges(row)"><option ng-repeat="x in paymentStatuses">{{x}}</option></select><span class="pending-po-badge" ng-class="{'is-unpaid': !isPaid(row), 'is-paid': isPaid(row)}">{{isPaid(row) ? 'PAID' : 'UNPAID'}}</span></td>
                        <td>{{row.ordered_at}}</td>
                        <td><i class="glyphicon" ng-class="{'glyphicon-ok-circle text-success': row.file_count > 0, 'glyphicon-remove-circle text-danger': row.file_count == 0}" aria-label="{{row.file_count > 0 ? 'Ada file' : 'Tanpa file'}}"></i></td>
                        <td class="number">{{row.subtotal_nett | currency:"Rp."}}</td><td><input type="text" ng-model="row.shipping_charges" class="form-control" ng-blur="saveChanges(row)"></td><td class="number">{{row.total_bill | currency:"Rp."}}</td>
                    </tr>
                    <tr ng-repeat-end ng-show="row.showAttachments"><td colspan="13"><strong>Attachments</strong><ul><li ng-repeat="file in row.attachments"><a ng-href="{{file.url}}" target="_blank">{{file.remarks || file.url}}</a> <button class="btn btn-xs btn-link text-danger" ng-click="deleteFile(file, row)" aria-label="Hapus attachment"><i class="glyphicon glyphicon-trash"></i></button></li></ul><div><input type="text" ng-model="row.remarks" placeholder="Nama file" class="form-control" style="max-width:260px;display:inline-block"><input type="file" id="upload_{{row.id}}" file-model="row.newAttachment" style="display:inline-block"><button class="btn btn-sm btn-primary" ng-click="uploadFile(row)"><i class="glyphicon glyphicon-upload"></i> Upload</button></div></td></tr>
                </tbody>
            </table></div>
            <div class="pending-po-pagination" ng-if="pageCount() > 1"><button type="button" class="btn btn-default btn-sm" ng-click="previousPage()" ng-disabled="page === 1"><i class="glyphicon glyphicon-chevron-left"></i></button><span>Halaman {{page}} / {{pageCount()}}</span><button type="button" class="btn btn-default btn-sm" ng-click="nextPage()" ng-disabled="page >= pageCount()"><i class="glyphicon glyphicon-chevron-right"></i></button></div>
        </div>
    </div>
</div>
