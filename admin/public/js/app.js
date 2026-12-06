var app = angular.module("RollRock", [
    "ngResource",
    "ngRoute",
    "ui.bootstrap",
    "ui.date",
    "ui.router",
    "angular-loading-bar",
    "toaster",
]);

// Declare app level module which depends on filters, and services
app
    //  .config(['$routeProvider', function ($routeProvider) {
    //     $routeProvider
    //       .when('/', {
    //         templateUrl: 'views/home/index.html',
    //         controller: 'HomeController'})
    //       .otherwise({redirectTo: '/'});
    //   }]
    .config([
        "$stateProvider",
        "$urlRouterProvider",
        function ($stateProvider, $urlRouterProvider) {
            $urlRouterProvider.otherwise("/RollRock/home");

            $stateProvider
                .state("app", {
                    abstract: true,
                    url: "/RollRock",
                    templateUrl: "views/app.php",
                })
                .state("app.login", {
                    url: "/login",
                    templateUrl: "views/home/login.php?v=20261104-password-toggle-1",
                    controller: "LoginController",
                })
                .state("app.home", {
                    url: "/home",
                    templateUrl: "views/home/index.php",
                    controller: "HomeController",
                })
                .state("app.supplier", {
                    url: "/supplier",
                    templateUrl: "views/listing/supplier.php",
                    controller: "SupplierController",
                })
                .state("app.inputstok", {
                    url: "/inputstok",
                    templateUrl: "views/listing/input-stok.php?v=20260927-input-stock-ui-5",
                    controller: "InputStokController",
                })
                .state("app.user", {
                    url: "/user",
                    templateUrl: "views/listing/user.php",
                    controller: "UserController",
                })
                .state("app.outlet", {
                    url: "/outlet",
                    templateUrl: "views/listing/outlet.php",
                    controller: "OutletController",
                })
                .state("app.outletedit", {
                    url: "/outlet-edit/:outletId",
                    templateUrl: "views/listing/outlet-edit.php?v=20260915-outlet-edit",
                    controller: "OutletEditController",
                })
                .state("app.outletperformance", {
                    url: "/outlet-performance/:outletId",
                    templateUrl: "views/listing/outlet-performance-setting.php?v=20260915-outlet-performance",
                    controller: "OutletPerformanceSettingController",
                })
                .state("app.product", {
                    url: "/product",
                    templateUrl: "views/listing/products.php",
                    controller: "ProductController",
                })
                .state("app.payment", {
                    url: "/payment",
                    templateUrl: "views/listing/payment.php",
                    controller: "PaymentController",
                })
                .state("app.reportissue", {
                    url: "/reportissue",
                    templateUrl: "views/listing/report_issue.php",
                    controller: "IssueController",
                })
                .state("app.laporanharian", {
                    url: "/laporanharian",
                    templateUrl: "views/listing/input-laporan.php?v=daily-expense-rows-3",
                    controller: "InputLaporanController",
                })
                .state("app.inputexternal", {
                    url: "/inputexternal",
                    templateUrl: "views/listing/input_external.php?v=adjusted-negative-expense-1",
                    controller: "InputExternalController",
                })
                .state("app.bankreconciliation", {
                    url: "/bank-reconciliation",
                    templateUrl: "views/listing/input_external.php?v=adjusted-negative-expense-1",
                    controller: "InputExternalController",
                })
                .state("app.bankmutations", {
                    url: "/bank-mutations",
                        templateUrl: "views/listing/bank-mutations.php?v=20261120-bca-pdf-outlet-fix-1",
                    controller: "BankMutationsController",
                })
                .state("app.editso", {
                    url: "/editso",
                    templateUrl: "views/listing/edit_so.php",
                    controller: "EditSoController",
                })
                .state("app.cashflow", {
                    url: "/cashflow",
                    templateUrl: "views/listing/cashflow.php?v=20261015-cashflow-export-4",
                    controller: "CashFlowController",
                })
                .state("app.performancereport", {
                    url: "/performance-report",
                    templateUrl: "views/listing/performance-report.php?v=20260915-performance-report",
                    controller: "PerformanceReportController",
                })
                .state("app.dashboard", {
                    url: "/dashboard",
                    templateUrl: "views/listing/dashboard.php",
                    controller: "DashboardController",
                })
                .state("app.kinerjaoutlet", {
                    url: "/kinerja-outlet?outlet&date_start&date_end&exclude_recent_purchases",
                    templateUrl: "views/listing/kinerja-outlet.php?v=20260926-kinerja-filter-layout-1",
                    controller: "KinerjaOutletController",
                })
                .state("app.alertwarning", {
                    url: "/alertwarning",
                    templateUrl: "views/listing/alert_warning.php",
                    controller: "AlertWarningController",
                })
                .state("app.recap", {
                    url: "/recap",
                    templateUrl: "views/listing/recap.php",
                    controller: "RecapController",
                })
                .state("app.password", {
                    url: "/password",
                    templateUrl: "views/listing/password.php",
                    controller: "PasswordController",
                })
                .state("app.order", {
                    url: "/order",
                    templateUrl: "views/listing/order-list.php",
                    controller: "OrderListController",
                })
                .state("app.createorder", {
                    url: "/order/create",
                    templateUrl: "views/listing/create-order.php",
                    controller: "CreateOrderController",
                })
                .state("app.vieworder", {
                    url: "/order/view/:id",
                    templateUrl: "views/listing/order-details.php",
                    controller: "OrderDetailsController",
                })
                .state("app.warehouse", {
                    url: "/warehouse",
                    templateUrl: "views/listing/warehouse.php?v=20260926-warehouse-ui-2",
                    controller: "WarehouseController",
                })
                .state("app.inventory", {
                    url: "/inventory",
                    templateUrl: "views/listing/inventory.php",
                    controller: "InventoryController",
                })
                .state("app.royalty", {
                    url: "/royalty",
                    templateUrl: "views/listing/royalty.php?v=20260927-invoice-fee-ui-1",
                    controller: "RoyaltyController",
                })
                .state("app.managementfee", {
                    url: "/management-fee",
                    templateUrl: "views/listing/royalty.php?v=20260927-invoice-fee-ui-1",
                    controller: "RoyaltyController",
                })
                .state("app.restock", {
                    url: "/restock",
                    templateUrl: "views/listing/restock.php?v=20261001-restock-download-1",
                    controller: "RestockController",
                })
                .state("app.equipment", {
                    url: "/restock-equipment",
                    templateUrl: "views/listing/equipment_restock.php",
                    controller: "EquipmentRestockController",
                })
                .state("app.finance", {
                    url: "/finance",
                    templateUrl: "views/listing/finance.php",
                    controller: "FinanceController",
                })
                .state("app.syncpurchase", {
                    url: "/syncpurchase",
                    templateUrl: "views/listing/sync-purchase.php",
                    controller: "SyncPurchaseController",
                })
                .state("app.floweesync", {
                    url: "/flowee-sync",
                    templateUrl: "views/listing/flowee-sync.php?v=20261015-flowee-channel-accounts-13",
                    controller: "FloweeSyncController",
                })
                .state("app.pending", {
                    url: "/pending",
                    templateUrl: "views/listing/pending-so.php?v=20260926-pending-so-ui-1",
                    controller: "PendingSOController",
                })
                .state("app.bonus", {
                    url: "/bonus",
                    templateUrl: "views/listing/bonus.php",
                    controller: "BonusController",
                })
                .state("app.po", {
                    url: "/po",
                    templateUrl: "views/listing/pending-po.php?v=20261104-pending-po-pagination-2",
                    controller: "PendingPOController",
                })
                .state("app.purchasingbudget", {
                    url: "/purchasing-budget",
                    templateUrl: "views/listing/purchasing-budget.php?v=20261104-purchasing-budget-running-so-1",
                    controller: "PurchasingBudgetController",
                })
                .state("app.dashboardmonitoring", {
                    url: "/dashboard-monitoring",
                    templateUrl: "views/listing/dashboard-monitoring.php?v=20261022-dashboard-monitoring-2",
                    controller: "DashboardMonitoringController",
                })
                .state("app.operationalanalysis", {
                    url: "/operational-analysis",
                    templateUrl: "views/listing/operational-analysis.php?v=20261009-operational-analysis-1",
                    controller: "OperationalAnalysisController",
                })
                .state("app.outletpurchasingbudget", {
                    url: "/outlet-purchasing-budget",
                    templateUrl: "views/listing/outlet-purchasing-budget.php?v=20261009-outlet-purchasing-budget-4",
                    controller: "OutletPurchasingBudgetController",
                })
                .state("app.stockusage", {
                    url: "/stockusage",
                    templateUrl: "views/listing/stock-usage.php?v=20260927-stock-usage-ui-1",
                    controller: "StockUsageController",
                })
                .state("app.stockopnamehistory", {
                    url: "/stockopnamehistory",
                    templateUrl: "views/listing/stock-opname-history.php?v=20260927-stock-opname-detail-1",
                    controller: "StockOpnameHistoryController",
                })
                .state("app.stockopnamedetail", {
                    url: "/stockopnamehistory/detail/:id?outlet",
                    templateUrl: "views/listing/stock-opname-detail.php?v=20260927-stock-opname-detail-3",
                    controller: "StockOpnameDetailController",
                })
                .state("app.recipe", {
                    url: "/recipe",
                    templateUrl: "views/listing/recipe.php",
                    controller: "RecipeController",
                })
                .state("app.categorysetup", {
                    url: "/category",
                    templateUrl: "views/listing/category.php",
                    controller: "CategoryController",
                })
                // app.role hidden/disabled for now
        },
    ]);

app.config([
    "$httpProvider",
    function ($httpProvider) {
        $httpProvider.defaults.headers.common["Cache-Control"] = "no-cache";
        $httpProvider.defaults.headers.common["Pragma"] = "no-cache";
    },
]);

// ---- Role permissions (page access + edit flags) ----
app.run(['$rootScope', '$http', '$state', '$interval', function($rootScope, $http, $state, $interval) {
    $rootScope.rolePerms = {
        loaded: false,
        map: {}, // page_key -> {can_view, can_edit}
        canView: function(pageKey) {
            var user = $rootScope.user;
            if (user && user.role_id == '1') return true; // admin
            if (!$rootScope.rolePerms.loaded) return true; // fail-open until loaded
            // If no permissions configured for this role yet, allow all (legacy behavior)
            if (!$rootScope.rolePerms.map || Object.keys($rootScope.rolePerms.map).length === 0) return defaultRoleCanView(user, pageKey);
            if (!pageKey) return true;
            var permissionKey = (pageKey === 'app.bankreconciliation' || pageKey === 'app.bankmutations') ? 'app.inputexternal' : pageKey;
            var p = $rootScope.rolePerms.map[permissionKey];
            if (!p) return false;
            return (p.can_view == 1 || p.can_view === true);
        },
        canEdit: function(pageKey) {
            var user = $rootScope.user;
            if (user && user.role_id == '1') return true;
            if (!$rootScope.rolePerms.loaded) return true;
            if (!$rootScope.rolePerms.map || Object.keys($rootScope.rolePerms.map).length === 0) return true;
            if (!pageKey) return true;
            var permissionKey = (pageKey === 'app.bankreconciliation' || pageKey === 'app.bankmutations') ? 'app.inputexternal' : pageKey;
            var p = $rootScope.rolePerms.map[permissionKey];
            if (!p) return false;
            return (p.can_edit == 1 || p.can_edit === true);
        }
    };

    // Keep outlet and period filters stable across refreshes for legacy pages.
    function selectionStorageKey() {
        return 'RollRock.page-selection.' + ($state.current && $state.current.name ? $state.current.name : 'unknown');
    }

    function asDate(value) {
        if (!value) return null;
        var date = value instanceof Date ? value : new Date(value);
        return isNaN(date.getTime()) ? null : date;
    }

    function dateValue(value) {
        var date = asDate(value);
        if (!date) return null;
        return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    }

    function outletOptions(scope) {
        return scope.outletList || scope.outlets || [];
    }

    function outletExists(scope, value) {
        if (value === null || value === undefined || value === '') return false;
        return outletOptions(scope).some(function(row) {
            return row && String(row.id) === String(value);
        });
    }

    function normalizedOutletValue(scope, value) {
        var match = outletOptions(scope).find(function(row) {
            return row && String(row.id) === String(value);
        });
        return match ? match.id : value;
    }

    function readSelection() {
        try { return JSON.parse($window.localStorage.getItem(selectionStorageKey()) || 'null'); } catch (e) { return null; }
    }

    function writeSelection(snapshot) {
        try { $window.localStorage.setItem(selectionStorageKey(), JSON.stringify(snapshot)); } catch (e) {}
    }

    // Use the browser global here to avoid changing every legacy controller's DI list.
    var $window = window;
    function syncPageSelection(scope) {
        if (!scope || !scope.model || !scope.model.outletList && !scope.outletList && !scope.outlets) return;
        var model = scope.model;
        var options = outletOptions(scope);
        var hasOutlet = outletExists(scope, model.outlet) || outletExists(scope, model.outlet_id);
        if (!hasOutlet && !options.length) return;
        if (model.outlet !== undefined && outletExists(scope, model.outlet)) {
            model.outlet = normalizedOutletValue(scope, model.outlet);
        }
        if (model.outlet_id !== undefined && outletExists(scope, model.outlet_id)) {
            model.outlet_id = normalizedOutletValue(scope, model.outlet_id);
        }
        var saved = readSelection();
        var marker = selectionStorageKey();
        if (!scope.__selectionRestored) scope.__selectionRestored = {};
        if (!scope.__selectionRestored[marker] && options.length) {
            var savedOutlet = saved && (saved.outlet !== undefined ? saved.outlet : saved.outlet_id);
            var targetField = model.outlet_id !== undefined ? 'outlet_id' : 'outlet';
            if (outletExists(scope, savedOutlet)) {
                model[targetField] = normalizedOutletValue(scope, savedOutlet);
            }
            ['period', 'date_start', 'date_end', 'dateStart', 'dateEnd'].forEach(function(field) {
                if (!saved || !saved[field] || model[field] === undefined) return;
                var date = asDate(saved[field]);
                if (date) model[field] = date;
            });
            scope.__selectionRestored[marker] = true;
            if (savedOutlet && outletExists(scope, savedOutlet) && typeof scope.changeOutlet === 'function') {
                scope.$evalAsync(function() { scope.changeOutlet(); });
            } else if (savedOutlet && outletExists(scope, savedOutlet) && typeof scope.reload === 'function') {
                scope.$evalAsync(function() { scope.reload(); });
            }
        }
        var snapshot = {};
        if (model.outlet !== undefined) snapshot.outlet = model.outlet;
        if (model.outlet_id !== undefined) snapshot.outlet_id = model.outlet_id;
        ['period', 'date_start', 'date_end', 'dateStart', 'dateEnd'].forEach(function(field) {
            if (model[field] !== undefined) snapshot[field] = dateValue(model[field]);
        });
        if (snapshot.outlet !== undefined || snapshot.outlet_id !== undefined) writeSelection(snapshot);
    }

    $interval(function() {
        // Laporan Harian restores its selection before requesting report data.
        if ($state.current && $state.current.name === 'app.laporanharian') return;
        var walk = function(scope) {
            if (!scope) return;
            syncPageSelection(scope);
            walk(scope.$$childHead);
            walk(scope.$$nextSibling);
        };
        walk($rootScope.$$childHead);
    }, 300);

    function defaultRoleCanView(user, pageKey) {
        if (!user || !pageKey) return true;
        if (pageKey === 'app.home' || pageKey === 'app.login') return true;
        var roleId = String(user.role_id);
        var financePages = {
            'app.warehouse': true,
            'app.inventory': true,
            'app.restock': true,
            'app.equipment': true,
            'app.pending': true,
            'app.po': true,
            'app.purchasingbudget': true,
            'app.dashboardmonitoring': true,
            'app.royalty': true,
            'app.managementfee': true,
            'app.finance': true
        };
        var ownerPages = {
            'app.dashboard': true,
            'app.kinerjaoutlet': true,
            'app.alertwarning': true,
            'app.inputexternal': true,
            'app.bankreconciliation': true,
            'app.bankmutations': true,
            'app.cashflow': true,
            'app.performancereport': true,
            'app.stockusage': true,
            'app.stockopnamehistory': true
            , 'app.outletpurchasingbudget': true
        };
        var adminPages = {
            'app.inputstok': true,
            'app.laporanharian': true,
            'app.reportissue': true,
            'app.operationalanalysis': true
        };
        if (roleId === '5') return !!(financePages[pageKey] || ownerPages[pageKey] || adminPages[pageKey]);
        if (roleId === '2' || roleId === '4') return !!(ownerPages[pageKey] || adminPages[pageKey]);
        if (roleId === '3') return !!adminPages[pageKey];
        return false;
    }

    // Load session user + permissions once
    $http.get('php/get_user.php').success(function(user) {
        $rootScope.user = user;
        $http.get('php/get_role_permissions.php').success(function(res) {
            var map = {};
            if (res && res.permissions) {
                angular.forEach(res.permissions, function(p) {
                    map[p.page_key] = { can_view: p.can_view, can_edit: p.can_edit };
                });
            }
            $rootScope.rolePerms.map = map;
            $rootScope.rolePerms.loaded = true;
        }).error(function() {
            $rootScope.rolePerms.loaded = true;
        });
    });

    // Guard routes: use state name as permission key
    $rootScope.$on('$stateChangeStart', function(event, toState) {
        if (!toState || !toState.name) return;
        if (toState.name === 'app.login') return;
        if (!$rootScope.rolePerms.canView(toState.name)) {
            event.preventDefault();
            $state.go('app.home');
        }
    });
}]);
angular.module("RollRock").filter("startFrom", function () {
    return function (input, start) {
        if (input != undefined) {
            return input.slice(start);
        }
        return null;
    };
});

// ---- Helpers ----
function formatDateYMD(date) {
    if (!date) return "";

    // If date already comes as string "YYYY-MM-DD", keep it
    if (typeof date === "string" && /^\d{4}-\d{2}-\d{2}$/.test(date)) {
        return date;
    }

    var d = new Date(date);

    // Handle invalid date
    if (isNaN(d.getTime())) return "";

    var year = d.getFullYear();
    var month = ("0" + (d.getMonth() + 1)).slice(-2);
    var day = ("0" + d.getDate()).slice(-2);

    return year + "-" + month + "-" + day;
}
