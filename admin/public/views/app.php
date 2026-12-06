<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/php/session_config.php'; ?>
<script>
    // This template is injected by Angular after document ready,
    // so use delegated events (works on mobile + late DOM insertion).
    // Bind both click and touchstart to improve mobile responsiveness.
    $(document)
        .off('click touchstart', '.tree-toggle')
        .on('click touchstart', '.tree-toggle', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).parent().children('ul.tree').toggle(200);
        });
</script>

<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/php/inc.func.php';

if (isset($_SESSION['login'])) {
    include_once $_SERVER['DOCUMENT_ROOT'] . '/views/blocks/menu.php';
    $ssRoleId = strval($_SESSION['login']['role_id']);
    $ssIsSuperadmin = $ssRoleId === '1';
    $ssIsOutletOps = $ssRoleId === '2' || $ssRoleId === '4';
    $ssIsStaff = $ssRoleId === '3';
    $ssIsFinanceOps = $ssRoleId === '5';
    $ssCanAdminOnly = $ssIsSuperadmin;
    $ssCanFinanceWarehouse = $ssIsSuperadmin || $ssIsFinanceOps;
    $ssCanOwnerCaptain = $ssIsSuperadmin || $ssIsFinanceOps || $ssIsOutletOps;
    $ssCanAdministrasi = $ssIsSuperadmin || $ssIsFinanceOps || $ssIsOutletOps || $ssIsStaff;
}
?>
<table class="app-shell" border="0" cellpadding="0" cellspacing="0" width="100%">
    <tr>
        <td colspan="3">
            <div style="margin: 2px 2px 5px 2px;">
            </div>
            <div style="border: blue 0px solid;"></div>
        </td>
    </tr>
    <tr>
        <td valign="top" width="170px">
            <div class="app-sidebar" style="width:170px; margin: 6px 2px 2px 2px;">
                <?php
                if (isset($_SESSION['login'])) {
                ?>
                    <div class="list-group">
                        <div>
                            <ul class="nav nav-list nav-menu-list-style">
                                <?php
                                if ($ssCanAdminOnly) {
                                ?>
                                    <li><label class="tree-toggle nav-header glyphicon-icon-rpad">
                                            <span class="glyphicon glyphicon-folder-close m5"></span>Admin Only
                                            <span class="menu-collapsible-icon glyphicon glyphicon-chevron-down"></span></label>
                                        <ul class="nav nav-list tree bullets">
                                            <!-- <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.supplier') }"><a ui-sref="app.supplier">Suppliers</a></li> -->
                                            <li><a ui-sref="app.outlet">Setting Outlet</a></li>
                                            <li><a ui-sref="app.payment">Payment &amp; Fee</a></li>
                                            <li><a ui-sref="app.categorysetup">Category Setup</a></li>
                                            <!-- Role page hidden for now -->
                                            <!-- <li><a ui-sref="app.finance">Sync Data</a></li> -->
                                            <li><a ui-sref="app.syncpurchase">Sync Purchase Data</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.operationalanalysis') }"><a ui-sref="app.operationalanalysis">Operational Analysis</a></li>
                                            <?php
                                            if ($ssIsSuperadmin) {
                                            ?>
                                                <li><a ui-sref="app.floweesync">Flowee Sync</a></li>
                                            <?php
                                            }
                                            ?>
                                            <?php
                                            if ($ssIsSuperadmin) {
                                            ?>
                                                <li><a ui-sref="app.user">User</a></li>
                                            <?php
                                            }
                                            ?>
                                        </ul>
                                    </li>
                                <?php
                                }
                                ?>
                                <?php
                                if ($ssCanFinanceWarehouse) {
                                ?>
                                    <li><label class="tree-toggle nav-header glyphicon-icon-rpad">
                                            <span class="glyphicon glyphicon-folder-close m5"></span>Finance & Warehouse
                                            <span class="menu-collapsible-icon glyphicon glyphicon-chevron-down"></span></label>
                                        <ul class="nav nav-list tree bullets">
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.dashboardmonitoring') }"><a ui-sref="app.dashboardmonitoring">Dashboard Monitoring</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.warehouse') }"><a ui-sref="app.warehouse">Sales Bahan Baku</a></li>
                                            <!-- Use direct hash href for reliability on some mobile browsers -->
                                            <li><a href="#/RollRock/inventory">Inventory</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.purchasingbudget') }"><a ui-sref="app.purchasingbudget">Purchasing Budget</a></li>
                                            <li><a ui-sref="app.restock">List Restock Bahan Baku</a></li>
                                            <li><a ui-sref="app.equipment">List Restock Equipment</a></li>
                                            <li><a ui-sref="app.pending">List Pending SO</a></li>
                                            <li><a ui-sref="app.po">List PO</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.royalty') || $state.includes('app.managementfee') }"><a ui-sref="app.royalty">Invoice Fee</a></li>
                                        </ul>
                                    </li>
                                <?php
                                }
                                ?>
                                <?php
                                if ($ssCanOwnerCaptain) {
                                ?>
                                    <li><label class="tree-toggle nav-header glyphicon-icon-rpad">
                                            <span class="glyphicon glyphicon-folder-close m5"></span>Financial Performance
                                            <span class="menu-collapsible-icon glyphicon glyphicon-chevron-down"></span></label>
                                        <ul class="nav nav-list tree bullets">
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.inputexternal') }"><a ui-sref="app.inputexternal">Isi Income/Expense</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.bankreconciliation') }"><a ui-sref="app.bankreconciliation">Rekonsiliasi Bank</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.bankmutations') }"><a ui-sref="app.bankmutations">Mutasi Bank</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.cashflow') }"><a ui-sref="app.cashflow">Laporan Cash Flow</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.performancereport') }"><a ui-sref="app.performancereport">Performance Report</a></li>
                                        </ul>
                                    </li>
                                    <li><label class="tree-toggle nav-header glyphicon-icon-rpad">
                                            <span class="glyphicon glyphicon-folder-close m5"></span>Manager &amp; Operasional
                                            <span class="menu-collapsible-icon glyphicon glyphicon-chevron-down"></span></label>
                                        <ul class="nav nav-list tree bullets">
                                            <li><a ui-sref="app.dashboard">Dashboard Penjualan</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.kinerjaoutlet') }"><a ui-sref="app.kinerjaoutlet">Kinerja Outlet</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.stockusage') }"><a ui-sref="app.stockusage">Penggunaan Bahan Baku</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.outletpurchasingbudget') }"><a ui-sref="app.outletpurchasingbudget">Budget Belanja Outlet</a></li>
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.stockopnamehistory') }"><a ui-sref="app.stockopnamehistory">History Stock Opname</a></li>
                                        </ul>
                                    </li>
                                <?php
                                }
                                if ($ssCanAdministrasi) {
                                ?>
                                    <li><label class="tree-toggle nav-header glyphicon-icon-rpad">
                                            <span class="glyphicon glyphicon-folder-close m5"></span>Staff &amp; Admin
                                            <span class="menu-collapsible-icon glyphicon glyphicon-chevron-down"></span></label>
                                        <ul class="nav nav-list tree bullets">
                                            <li ui-sref-active="active" data-ng-class="{ active: $state.includes('app.inputstok') }"><a ui-sref="app.inputstok">Input Data Stok</a></li>
                                            <li><a ui-sref="app.laporanharian">Laporan Harian</a></li>
                                            <li><a href="" target="_blank">Order Barang</a></li>
                                            <!-- <li><span>Reimburse — integrasi belum dikonfigurasi</span></li> -->
                                            <!-- <li><a ui-sref="app.reportissue">Lapor</a></li> -->
                                        </ul>
                                    </li>
                                <?php
                                }
                                ?>
                            </ul>
                        </div>
                    </div>
                <?php
                }
                ?>
            </div>
        </td>
        <td class="app-gutter" valign="top">
            <div style="height:550px; width:0px; ">
            </div>
        </td>
        <td valign="top">
            <!-- content -->
            <div class="app-content">
                <div ui-butterbar></div>
                <div class="sub-page-wrapper" ui-view></div>
                <!-- /.page-wrapper -->
            </div>
            <!-- /content -->
        </td>
    </tr>
</table>

<!-- footer -->
<div data-ng-include=" 'views/blocks/footer.php'" class="footer-wrapper"></div>
