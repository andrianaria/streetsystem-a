<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>


<div style="height:100%;margin: 0px 0px 0px 5px;">
    <style>
        .user-toolbar { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:12px; }
        .user-toolbar .form-control { height:32px; }
        .user-create-panel { border:1px solid #dbe3ef; border-radius:6px; padding:14px; margin:12px 0 18px; background:#f8fafc; }
        .user-create-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; }
        .user-outlet-box { border:1px solid #d8dee8; border-radius:6px; background:#fff; padding:8px; max-height:150px; overflow:auto; }
        .user-outlet-option { display:block; margin:0 0 6px; font-weight:normal; }
        .user-outlet-summary { font-size:12px; color:#4b5563; margin-bottom:6px; max-width:320px; }
        .user-row-actions { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
        .user-table td { vertical-align:top !important; }
    </style>

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Daftar User  </h1>
        </div>

        <div class="panel-body">


        <div class="col-sm-12 m-b-md" >
            <button class="btn btn-default" ng-click="createUser()">Buat User</button>
        </div>

        <div class="user-create-panel" ng-if="openCreate">
            <div class="user-create-grid">
                <div>
                    <div class="form-group">
                        <label>User ID</label>
                        <input type="text" ng-model="new.user_id" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>User Password</label>
                        <input type="text" ng-model="new.user_password" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Name</label>
                        <input type="text" ng-model="new.name" class="form-control">
                    </div>
                </div>
                <div>
                    <div class="form-group">
                        <label>Akses Outlet</label>
                        <div class="user-outlet-box">
                            <label class="user-outlet-option" ng-repeat="x in outletList">
                                <input type="checkbox"
                                       ng-checked="isOutletAssigned(new, x)"
                                       ng-click="toggleOutletAssignment(new, x)">
                                {{x.name}}
                            </label>
                        </div>
                        <small class="text-muted">{{newOutletSummary()}}</small>
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select class="form-control" ng-model="new.role_id" name="newrole" id="newrole"
                                ng-options="x.id as x.name for x in roleList">
                        </select>
                    </div>
                </div>
            </div>
            <div>
                <button class="btn btn-primary" ng-click="saveUser()">Simpan User</button>
                <button class="btn btn-default" ng-click="createUser()">Batal</button>
            </div>
        </div>


        <div class="user-toolbar">
            <input style="width:260px;" type="text" ng-model="qcksearch.query" class="form-control"
                   placeholder="Quick search">
            <select class="form-control" style="width:150px;" ng-model="filters.active">
                <option value="">Semua Status</option>
                <option value="1">Aktif</option>
                <option value="0">Tidak Aktif</option>
            </select>
            <select class="form-control" style="width:170px;" ng-model="filters.role_id">
                <option value="">Semua Role</option>
                <option ng-repeat="x in roleList" value="{{x.id}}">{{x.name}}</option>
            </select>
            <select class="form-control" style="width:210px;" ng-model="filters.outlet_id">
                <option value="">Semua Outlet</option>
                <option ng-repeat="x in outletList" value="{{x.id}}">{{x.name}}</option>
            </select>
            <span class="btn-label text-lg text-muted text-u-c bold m-l-xs">
                Displaying {{(users|filter:searchUser).length}} of {{users.length}} row(s)
            </span>
        </div>

        <div class="col-sm-12" >
                      <table st-table="users" st-safe-src="users_st"
                               class="table table-striped custom-table md-padding user-table">
                            <thead>
                            <tr>
                                <th st-skip-natural="true" st-sort="supplier">User Id</th>
                                <th st-skip-natural="true" st-sort="product">User Password</th>
                                <th st-skip-natural="true" st-sort="stock">Name</th>
                                <th st-skip-natural="true" st-sort="unit">Outlet</th>
                                <th st-skip-natural="true" st-sort="notes">Role</th>
                                <th st-skip-natural="true" st-sort="remarks">Status</th>
                            </tr>

                            </thead>
                            <tbody>
                            <tr ng-repeat="user in users | filter:searchUser">

                                <td>{{user.user_id}}
                                </td>
                                <td class="m-w-200"> <input
                                        type="text"
                                        ng-model="user.user_password"
                                        ng-blur="saveData(user.user_password, 'user_password', user.user_id)"
                                        class="form-control"
                                        >
                                </td>

                                <td class="m-w-200">
                                   <input
                                       type="text"
                                       ng-model="user.name"
                                       ng-blur="saveData(user.name, 'name', user.user_id)"
                                       class="form-control"
                                       >
                                </td>

                                <td>
                                    <div class="user-outlet-summary">{{outletSummary(user)}}</div>
                                    <div class="user-row-actions">
                                        <button type="button" class="btn btn-xs btn-default" ng-click="toggleOutletEditor(user)">
                                            {{user._showOutletEditor ? 'Tutup' : 'Atur Outlet'}}
                                        </button>
                                        <button type="button" class="btn btn-xs btn-primary" ng-if="user._outletDirty" ng-click="saveOutletAccess(user)">
                                            Simpan Outlet
                                        </button>
                                    </div>
                                    <div class="user-outlet-box" ng-if="user._showOutletEditor" style="margin-top:8px;">
                                        <label class="user-outlet-option" ng-repeat="x in outletList">
                                            <input type="checkbox"
                                                   ng-checked="isOutletAssigned(user, x)"
                                                   ng-click="toggleOutletAssignment(user, x)">
                                            {{x.name}}
                                        </label>
                                    </div>
                                </td>

                                <td>
                                    <select ng-change="saveData(user.role_id, 'role_id', user.user_id)" ng-model="user.role_id" name="role" id="role"
                                            ng-options="x.id as x.name for x in roleList">
                                    </select>
                                </td>
                                <td class="m-w-200">
                                    <select  ng-change="saveData(user.active, 'active',  user.user_id)"
                                             ng-model="user.active"
                                             name="active" id="active">
                                        <option ng-repeat="x in activeList" value="{{x.id}}">{{x.name}}</option>
                                    </select>
                                </td>

                            </tr>
                            </tbody>
                        </table>
            </div>
        </div>
        </div>
    </div>
