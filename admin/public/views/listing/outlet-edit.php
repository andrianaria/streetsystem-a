<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%; margin:0 0 0 5px;">
    <style>
        .outlet-edit-header { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .outlet-edit-subtitle { color:#6b7280; font-size:12px; margin-top:4px; }
        .outlet-edit-card { border:1px solid #dbe3ef; border-radius:8px; background:#fff; padding:16px; margin-bottom:16px; }
        .outlet-edit-row { margin-bottom:12px; }
        .outlet-edit-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .status-toggle-wrap { display:flex; align-items:center; gap:8px; min-width:110px; padding-top:6px; }
        .status-toggle { position:relative; display:inline-block; width:42px; height:22px; margin:0; }
        .status-toggle input { opacity:0; width:0; height:0; }
        .status-toggle-slider {
            position:absolute;
            cursor:pointer;
            top:0;
            left:0;
            right:0;
            bottom:0;
            background:#cbd5e1;
            border-radius:999px;
            transition:.2s;
        }
        .status-toggle-slider:before {
            position:absolute;
            content:"";
            height:18px;
            width:18px;
            left:2px;
            bottom:2px;
            background:#fff;
            border-radius:50%;
            transition:.2s;
            box-shadow:0 1px 2px rgba(0,0,0,.2);
        }
        .status-toggle input:checked + .status-toggle-slider { background:#22c55e; }
        .status-toggle input:checked + .status-toggle-slider:before { transform:translateX(20px); }
        .status-toggle-label { font-size:12px; font-weight:700; color:#64748b; }
        .status-toggle-label.active { color:#15803d; }
    </style>

    <?php
    echo_err();
    echo_res();
    ?>

    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="outlet-edit-header">
                <div>
                    <h1 class="panel-title">Edit Outlet</h1>
                    <div class="outlet-edit-subtitle">{{outlet.name || 'Memuat outlet...'}}</div>
                </div>
                <button class="btn btn-default" ng-click="goBack()">
                    <span class="glyphicon glyphicon-chevron-left"></span> Kembali
                </button>
            </div>
        </div>

        <div class="panel-body">
            <div class="outlet-edit-card" ng-if="loading">
                <span class="text-muted">Memuat outlet...</span>
            </div>

            <div class="outlet-edit-card" ng-if="!loading">
                <div class="row outlet-edit-row">
                    <div class="col-sm-4">
                        <label>Nama Outlet</label>
                        <input type="text" class="form-control" ng-model="outlet.name">
                    </div>
                    <div class="col-sm-3">
                        <label>Opening Date</label>
                        <input type="text" class="form-control" ng-model="outlet.opening_date" placeholder="YYYY-MM-DD">
                    </div>
                    <div class="col-sm-3">
                        <label>Nett Revenue Target</label>
                        <input type="number" class="form-control" ng-model="outlet.nett_revenue_target" min="0">
                    </div>
                    <div class="col-sm-2">
                        <label>Status</label>
                        <div class="status-toggle-wrap">
                            <label class="status-toggle" title="Ubah status outlet">
                                <input type="checkbox"
                                       ng-checked="outlet.status == 'ACTIVE'"
                                       ng-click="toggleStatus()">
                                <span class="status-toggle-slider"></span>
                            </label>
                            <span class="status-toggle-label" ng-class="{active: outlet.status == 'ACTIVE'}">
                                {{outlet.status == 'ACTIVE' ? 'Aktif' : 'Nonaktif'}}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="row outlet-edit-row">
                    <div class="col-sm-12">
                        <label>Alamat</label>
                        <input type="text" class="form-control" ng-model="outlet.address">
                    </div>
                </div>

                <div class="row outlet-edit-row">
                    <div class="col-sm-4">
                        <label>Nomor Telepon</label>
                        <input type="text" class="form-control" ng-model="outlet.contact_number">
                    </div>
                    <div class="col-sm-4">
                        <label>Nama PIC</label>
                        <input type="text" class="form-control" ng-model="outlet.contact_person">
                    </div>
                    <div class="col-sm-4">
                        <label>Primary Email</label>
                        <input type="text" class="form-control" ng-model="outlet.primary_email">
                    </div>
                </div>

                <div class="row outlet-edit-row">
                    <div class="col-sm-6">
                        <label>Daftar Email Laporan</label>
                        <input type="text" class="form-control" ng-model="outlet.email" placeholder="Pisahkan dengan koma">
                    </div>
                    <div class="col-sm-6">
                        <label>Remarks</label>
                        <input type="text" class="form-control" ng-model="outlet.remarks">
                    </div>
                </div>

                <div class="outlet-edit-actions">
                    <button class="btn btn-primary" ng-click="saveOutletEdit()" ng-disabled="saving">
                        {{saving ? 'Menyimpan...' : 'Simpan Perubahan'}}
                    </button>
                    <button class="btn btn-default" ng-click="goBack()" ng-disabled="saving">Batal</button>
                </div>
            </div>
        </div>
    </div>
</div>
