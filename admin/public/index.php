<?php require_once __DIR__ . '/php/session_config.php'; ?>

<!doctype html>
<html lang="en" ng-app="RollRock">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1">

    <title>Roll&Rock Administration</title>
    <link href="lib/bootstrap-css/css/bootstrap.css" rel="stylesheet">
    <link href="lib/jquery-ui/themes/smoothness/jquery-ui.css" rel="stylesheet" />
    <link href="css/app.css" rel="stylesheet">
    <link href="css/sb-admin-2.css" rel="stylesheet">
    <link href="css/theme-modern.css?v=20260926-modern-ui-8" rel="stylesheet">
    <link href="css/login.css?v=20260927-login-ui-2" rel="stylesheet">
    <link href="lib/datatables/media/css/dataTables.bootstrap.min.css" rel="stylesheet" type="text/css" media="screen" />
    <link href="lib/bootstrap-datetimepicker/build/css/bootstrap-datetimepicker.min.css" rel="stylesheet" media="screen">
    <link href="lib/jquery-ui/themes/base/jquery-ui.css" rel="stylesheet" media="screen">
    <link href="lib/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
    <link href="lib/owl.carousel/dist/assets/owl.carousel.css" rel="stylesheet" type="text/css">
    <link href="lib/jquery-colorbox/example1/colorbox.css" rel="stylesheet" type="text/css">
    <link href="lib/bootstrap-select/dist/css/bootstrap-select.min.css" rel="stylesheet" type="text/css">
    <link href="lib/bootstrap-fileinput/css/fileinput.min.css" rel="stylesheet" type="text/css">

    <link rel="icon" type="image/svg+xml" sizes="64x64" href="assets/rollrock-wordmark.svg?v=20261016-brand-1">
    <link rel="apple-touch-icon" sizes="64x64" href="assets/rollrock-wordmark.svg?v=20261016-brand-1">
</head>

<body>

    <div class="app" id="app" ui-view></div>
    <toaster-container></toaster-container>
    <script src="lib/jquery/dist/jquery.js"></script>
    <script src="lib/jquery-ui/jquery-ui.js"></script>
    <script src="lib/lodash/dist/lodash.js"></script>
    <script src="lib/angular/angular.js"></script>
    <script src="lib/angular-resource/angular-resource.js"></script>
    <script src="lib/angular-route/angular-route.js"></script>
    <script src="lib/angular-ui-router/release/angular-ui-router.js"></script>
    <script src="lib/angular-bootstrap/ui-bootstrap-tpls.js"></script>
    <script src="lib/angular-ui-date/src/date.js"></script>
    <script src="lib/bootstrap/dist/js/bootstrap.min.js"></script>
    <script src="lib/bootbox.js/bootbox.js"></script>
    <script src="lib/datatables/media/js/jquery.dataTables.min.js"></script>
    <script src="lib/datatables/media/js/dataTables.bootstrap.js"></script>
    <script type="text/javascript" src="lib/bootstrap-datetimepicker/build/js/bootstrap-datetimepicker.min.js" charset="UTF-8"></script>


    <!--toastr-->
    <script src="lib/AngularJS-Toaster/toaster.min.js"></script>
    <script type='text/javascript' src='lib/angular-loading-bar/build/loading-bar.min.js'></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/collapse.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/carousel.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/transition.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/dropdown.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/tooltip.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/tab.js" type="text/javascript"></script>
    <script src="lib/bootstrap-sass/assets/javascripts/bootstrap/alert.js" type="text/javascript"></script>
    <script src="lib/jquery-colorbox/jquery.colorbox-min.js" type="text/javascript"></script>
    <script src="lib/Flot/jquery.flot.js" type="text/javascript"></script>
    <script src="lib/Flot/jquery.flot.time.js" type="text/javascript"></script>
    <script src="lib/Flot/jquery.flot.resize.js" type="text/javascript"></script>
    <script src="lib/bootstrap-select/dist/js/bootstrap-select.min.js" type="text/javascript"></script>
    <script type="text/javascript" src="lib/owl.carousel/dist/owl.carousel.js"></script>
    <script type="text/javascript" src="lib/bootstrap-fileinput/js/fileinput.min.js"></script>

    <script src="js/app.js?v=adjusted-negative-expense-1"></script>
    <script src="js/directives/file-model.js"></script>
    <script src="js/function/function.js"></script>
    <script src="js/home/home-controller.js"></script>
    <script src="js/home/login-controller.js?v=20260927-login-ui-2"></script>
    <script src="js/listing/input-stok-controller.js"></script>
    <script src="js/listing/user-controller.js?v=20260912-user-outlet-list"></script>
    <script src="js/listing/supplier-controller.js"></script>
    <script src="js/listing/outlet-controller.js"></script>
    <script src="js/listing/product-controller.js"></script>
    <script src="js/listing/issue-controller.js"></script>
    <script src="js/listing/input-laporan-controller.js?v=daily-expense-rows-3"></script>
    <script src="js/listing/input-external-controller.js?v=adjusted-add-row-1"></script>
    <script src="js/listing/bank-mutations-controller.js?v=20260916-bank-mutations"></script>
    <script src="js/listing/cashflow-controller.js?v=20261015-cashflow-export-4"></script>
    <script src="js/listing/performance-report-controller.js?v=20260915-performance-report"></script>
    <script src="js/listing/flowee-sync-controller.js?v=20261015-flowee-channel-accounts-18"></script>
    <script src="js/listing/dashboard-controller.js"></script>
    <script src="js/lib/report-utils.js?v=20260927-report-utils-2"></script>
    <script src="js/listing/kinerja-outlet-controller.js?v=20260927-report-utils-1"></script>
    <script src="js/listing/alert-warning-controller.js"></script>
    <script src="js/listing/recap-controller.js"></script>
    <script src="js/listing/payment-controller.js"></script>
    <script src="js/listing/password-controller.js"></script>
    <script src="js/listing/order-list-controller.js"></script>
    <script src="js/listing/create-order-controller.js"></script>
    <script src="js/listing/order-details-controller.js"></script>
    <script src="js/listing/warehouse-controller.js?v=20260926-warehouse-ui-1"></script>
    <script src="js/listing/inventory-controller.js"></script>
    <script src="js/listing/restock-controller.js?v=20261001-restock-download-1"></script>
    <script src="js/listing/equipment-restock-controller.js?v=20260926-restock-equipment-ui-1"></script>
    <script src="js/listing/finance-controller.js"></script>
    <script src="js/listing/sync-purchase-controller.js"></script>
    <script src="js/listing/pending-so-controller.js?v=20260926-pending-so-ui-2"></script>
    <script src="js/listing/pending-po-controller.js?v=20261104-pending-po-pagination-4"></script>
    <script src="js/listing/purchasing-budget-controller.js?v=20261008-purchasing-budget-1"></script>
    <script src="js/listing/dashboard-monitoring-controller.js?v=20261022-dashboard-monitoring-2"></script>
    <script src="js/listing/operational-analysis-controller.js?v=20261009-operational-analysis-1"></script>
    <script src="js/listing/outlet-purchasing-budget-controller.js?v=20261009-outlet-purchasing-budget-4"></script>
    <script src="js/listing/bonus-controller.js"></script>
    <script src="js/listing/stock-usage-controller.js?v=20260926-cash-detail"></script>
    <script src="js/listing/stock-opname-history-controller.js"></script>
    <script src="js/listing/stock-opname-detail-controller.js?v=20260927-stock-opname-detail-3"></script>
    <script src="js/listing/royalty-controller.js?v=20260927-invoice-fee-ui-1"></script>
    <script src="js/listing/management-fee-controller.js?v=20260912-invoice-list-fix"></script>
    <script src="js/listing/recipe-controller.js"></script>
    <script src="js/listing/category-controller.js"></script>
    <!-- role-controller.js hidden for now -->
    <script src="js/services/common-services.js?v=20260912-roles-outlets"></script>
    <script src="js/services/data-services.js?v=20261120-outlet-dropdown-fix-3"></script>

    <link rel="stylesheet" href="lib/AngularJS-Toaster/toaster.min.css" type="text/css" />

    <!-- loading bar-->
    <link rel='stylesheet' href='lib/angular-loading-bar/build/loading-bar.min.css' type='text/css' media='all' />
</body>

</html>
