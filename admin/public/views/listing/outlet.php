<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>

<div class="ops-outlet-page">
    <style>
        .ops-outlet-page { min-height:100%; margin:0 0 0 5px; }
        .ops-outlet-page .panel { border:1px solid #dbe3ef; border-radius:8px; overflow:hidden; box-shadow:0 8px 24px rgba(15,23,42,.06); }
        .ops-outlet-page .panel-heading { background:#fff; border-bottom:1px solid #e5e7eb; padding:16px 18px; }
        .ops-title-row { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
        .ops-title-block .panel-title { font-size:18px; font-weight:700; color:#111827; }
        .ops-subtitle { color:#6b7280; font-size:12px; margin-top:4px; }
        .ops-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
        .ops-toolbar-left { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .ops-search { width:320px; max-width:100%; }
        .ops-count { color:#64748b; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.02em; }
        .ops-create-card { border:1px solid #dbe3ef; border-radius:8px; background:#f8fafc; padding:16px; margin-bottom:16px; }
        .ops-table-wrap { border:1px solid #e5e7eb; border-radius:8px; overflow:auto; background:#fff; }
        .ops-table { margin-bottom:0; }
        .ops-table thead th { background:#f8fafc; color:#334155; font-size:12px; font-weight:700; border-bottom:1px solid #e5e7eb; white-space:nowrap; }
        .ops-table tbody td { vertical-align:middle !important; border-top:1px solid #edf2f7 !important; }
        .ops-table tbody tr:hover { background:#f9fbff; }
        .status-toggle-wrap { display:flex; align-items:center; gap:8px; min-width:110px; }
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
        .outlet-action-group { display:flex; gap:6px; min-width:68px; }
        .outlet-icon-btn { width:28px; height:28px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:6px; }
        .outlet-readonly-cell { min-width:120px; color:#111827; }
        .outlet-readonly-muted { color:#6b7280; }
        .outlet-name-cell { font-weight:700; color:#0f172a; }
        .outlet-address-cell { max-width:280px; white-space:normal; }
        .outlet-empty { color:#94a3b8; }
    </style>

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="ops-title-row">
                <div class="ops-title-block">
                    <h1 class="panel-title">Setting Outlet</h1>
                    <div class="ops-subtitle">Kelola outlet dari halaman edit khusus agar data tidak berubah karena salah klik.</div>
                </div>
                <button class="btn btn-primary" ng-click="createOutlet()">
                    <span class="glyphicon glyphicon-plus"></span> Buat Outlet
                </button>
            </div>
        </div>

        <div class="panel-body">

        <div class="row m-b-md " ng-if="openCreate">
            <div class="ops-create-card">
            <div class="row">

                <div class="col-sm-6" >
                    <div class="form-group">
                   <label  >Nama Outlet</label>
                        <div ><input
                                type="text"
                                ng-model="new.name"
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

                <div class="col-sm-6">

                    <div class="form-group">
                        <label  >Nama PIC</label>
                        <div ><input
                                type="text"
                                ng-model="new.contact_person"
                                class="form-control"
                            ></div>
                    </div>
                    <div class="form-group">
                        <label  >Primary Email</label>
                        <div ><input
                                type="text"
                                ng-model="new.primary_email"
                                class="form-control"
                            ></div>

                    </div>
                    <div class="form-group">
                        <label  >Daftar Email Laporan (pisahkan dengan koma)</label>
                        <div ><input
                                type="text"
                                ng-model="new.email"
                                class="form-control"
                            ></div>

                    </div>
                    <div class="form-group">
                        <label  >Remarks</label>
                        <div ><input
                                type="text"
                                ng-model="new.remarks"
                                class="form-control"
                            ></div>

                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-sm-12">
                <button class="btn btn-primary" ng-click="saveOutlet()">Simpan</button>
                <button class="btn btn-default" ng-click="createOutlet()">Batal</button>
                </div>
            </div>
            </div>

        </div>


        <div class="ops-toolbar">
            <div class="ops-toolbar-left">
                <input type="text" ng-model="qcksearch.query" class="form-control ops-search"
                       placeholder="Cari outlet, PIC, email, alamat..." >
                <label style="font-weight:normal; margin:0;">
                    <input type="checkbox" ng-model="showInactive"> Tampilkan nonaktif
                </label>
            </div>
            <div class="ops-count">
                {{(outlets|filter:searchOutlet).length}} / {{outlets.length}} outlet
            </div>
        </div>

        <div class="ops-table-wrap" >
                      <table st-table="outlets" st-safe-src="outlets_st"
                               class="table table-striped custom-table md-padding ops-table">
                            <thead>
                            <tr>
                                <th st-skip-natural="true">Action</th>
                                <th st-skip-natural="true" st-sort="status">Status</th>
                                <th st-skip-natural="true" st-sort="name">Nama Outlet</th>
                                <th st-skip-natural="true" st-sort="opening_date">Opening Date</th>
                                <th st-skip-natural="true">Operating</th>
                                <th st-skip-natural="true" st-sort="nett_revenue_target">Nett Revenue Target</th>
                                <th st-skip-natural="true" st-sort="address">Alamat</th>
                                <th st-skip-natural="true" st-sort="contact_number">Nomor Telp.</th>
                                <th st-skip-natural="true" st-sort="contact_person">Nama PIC</th>
                                <th st-skip-natural="true" st-sort="email">Email Utama</th>
                                <th st-skip-natural="true" st-sort="email">Daftar Email (Pisah dengan koma)</th>
                                <th st-skip-natural="true" st-sort="remarks">Remarks</th>
                            </tr>

                            </thead>
                            <tbody>
                            <tr ng-repeat="outlet in outlets | filter:searchOutlet">
                                <td>
                                    <div class="outlet-action-group">
                                        <button class="btn btn-xs btn-default outlet-icon-btn"
                                                title="Edit outlet"
                                                ng-click="openOutletEdit(outlet)">
                                            <span class="glyphicon glyphicon-pencil"></span>
                                        </button>
                                        <button class="btn btn-xs btn-default outlet-icon-btn"
                                                title="Setting performance outlet"
                                                ng-click="openPerformanceSetting(outlet)">
                                            <span class="glyphicon glyphicon-cog"></span>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <div class="status-toggle-wrap">
                                        <label class="status-toggle" title="Ubah status outlet">
                                            <input type="checkbox"
                                                   ng-checked="outlet.status == 'ACTIVE'"
                                                   ng-click="outlet.status = outlet.status == 'ACTIVE' ? 'INACTIVE' : 'ACTIVE'; saveData(outlet.status, 'status', outlet.id)">
                                            <span class="status-toggle-slider"></span>
                                        </label>
                                        <span class="status-toggle-label" ng-class="{active: outlet.status == 'ACTIVE'}">
                                            {{outlet.status == 'ACTIVE' ? 'Aktif' : 'Nonaktif'}}
                                        </span>
                                    </div>
                                </td>
                                <td class="outlet-readonly-cell m-w-200 outlet-name-cell">
                                    {{outlet.name || '-'}}
                                </td>
                                <td class="outlet-readonly-cell" style="min-width:120px">
                                    {{outlet.opening_date || '-'}}
                                </td>
                                <td style="min-width:120px">
                                    <span class="text-muted">{{outlet.operating_label}}</span>
                                </td>
                                <td class="outlet-readonly-cell" style="min-width:150px">
                                    {{outlet.nett_revenue_target | currency:"Rp."}}
                                </td>
                                <td class="outlet-readonly-cell m-w-200 outlet-address-cell">
                                    <span ng-if="outlet.address">{{outlet.address}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.address">-</span>
                                </td>

                                <td class="outlet-readonly-cell m-w-200">
                                    <span ng-if="outlet.contact_number">{{outlet.contact_number}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.contact_number">-</span>
                                </td>
                                <td class="outlet-readonly-cell m-w-200">
                                    <span ng-if="outlet.contact_person">{{outlet.contact_person}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.contact_person">-</span>
                                </td>

                                <td class="outlet-readonly-cell">
                                    <span ng-if="outlet.primary_email">{{outlet.primary_email}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.primary_email">-</span>
                                </td>

                                <td class="outlet-readonly-cell">
                                    <span ng-if="outlet.email">{{outlet.email}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.email">-</span>
                                </td>

                                <td class="outlet-readonly-cell">
                                    <span ng-if="outlet.remarks">{{outlet.remarks}}</span>
                                    <span class="outlet-empty" ng-if="!outlet.remarks">-</span>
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
