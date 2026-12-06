<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%;margin: 0px 0px 0px 5px;">
    <?php echo_err(); echo_res(); ?>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title">Role Permissions</h1>
        </div>
        <div class="panel-body">
            <div class="col-sm-12 m-b-sm">
                Role:
                <select ng-model="model.role" ng-change="loadPermissions()" style="min-width:260px">
                    <option ng-repeat="r in roles" ng-value="r.id">{{r.id}} - {{r.name}}</option>
                </select>
                <button class="btn btn-primary" style="margin-left:10px" ng-click="save()" ng-disabled="saving">Save</button>
                <span class="text-muted" style="margin-left:8px" ng-if="saving">Saving...</span>
            </div>

            <div class="col-sm-12">
                <table class="table table-striped custom-table md-padding">
                    <thead>
                    <tr>
                        <th style="width:280px">Page</th>
                        <th style="width:140px">Can View</th>
                        <th style="width:140px">Can Edit</th>
                        <th>Description</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr ng-repeat="p in pages">
                        <td><code>{{p.key}}</code></td>
                        <td style="text-align:center">
                            <input type="checkbox" ng-model="p.can_view">
                        </td>
                        <td style="text-align:center">
                            <input type="checkbox" ng-model="p.can_edit" ng-disabled="!p.can_view">
                        </td>
                        <td class="text-muted">{{p.label}}</td>
                    </tr>
                    </tbody>
                </table>
                <div class="text-muted">
                    Note: `can_edit` currently only exposes the flag; page edit enforcement will be applied gradually per page.
                </div>
            </div>
        </div>
    </div>
</div>

