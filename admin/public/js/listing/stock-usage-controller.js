angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('StockUsageController', ['$scope', '$http', '$state', '$timeout', 'CommonService', 'DataService',
        function ($scope, $http, $state, $timeout, CommonService, DataService) {
            $scope.model = {
                outlet: {},
                date_start: null,
                date_end: null,
                exclude_recent_purchases: false,
            };
            $scope.dateOptions = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1,
            };
            $scope.option  = 0;
            $scope.activeTab = 'summary';
            $scope.stockDetailLoading = false;
            $scope.menuIngredientLoading = false;
            $scope.purchaseSummary = { loading: false, data: null, expanded: {} };
            $scope.purchaseStockAudit = { loading: false, data: null };
            $scope.setTab = function(tab) {
                $scope.activeTab = tab;
                if (tab === 'detail' && !$scope.stockDetailLoaded && angular.isFunction($scope.loadStockDetail)) {
                    $scope.loadStockDetail();
                } else if (tab === 'menu' && !$scope.menuIngredientLoaded && angular.isFunction($scope.loadMenuIngredientUsage)) {
                    $scope.loadMenuIngredientUsage();
                } else if (tab === 'purchase' && !$scope.purchaseSummaryLoaded && angular.isFunction($scope.loadPurchaseSummary)) {
                    $scope.loadPurchaseSummary();
                }
            };

            $scope.isAdmin = CommonService.isAdmin($scope.user);
            $scope.openStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = $scope.datepicker || {};
                    $scope.datepicker.openedStart = true;
                }, 50)
            };
            $scope.openEndDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = $scope.datepicker || {};
                    $scope.datepicker.openedEnd = true;
                }, 50)
            };
            activate();

            function activate() {
                $scope.new = $scope.blank;
                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;

                    if($scope.user == null || $scope.user.id == null ) {
                        $state.go('app.login');
                    }

                    DataService.getOutlets(user).then(function(outlets) {
                        $scope.outletList = outlets;
                        $scope.model.outlet = String($scope.outletList[0].id);

                        var now = new Date();
                        $scope.model.date_start = new Date(now.getFullYear(), now.getMonth(), 1);
                        $scope.model.date_end = now;

                        $scope.changeOutlet();
                    });
                });
            }

            $scope.changeOutlet = function () {
                if ($scope.model.outlet !== null && $scope.model.outlet !== undefined && $scope.model.outlet !== '') {
                    $scope.model.outlet = String($scope.model.outlet);
                }
                var outlet = $scope.model.outlet;
                var dStart = formatDateYMD($scope.model.date_start);
                var dEnd = formatDateYMD($scope.model.date_end);
                var url = 'php/get_stock_usage.php?f=getStockUsage&outlet='+outlet+'&date_start='+encodeURIComponent(dStart)+'&date_end='+encodeURIComponent(dEnd);
                console.log(url);

                $scope.stockUsage = [];
                $scope.stockDetail = [];
                $scope.berasBreakdown = [];
                $scope.menuIngredientUsage = [];
                $scope.stockDetailLoaded = false;
                $scope.menuIngredientLoaded = false;
                $scope.purchaseSummaryLoaded = false;
                $scope.stockDetailLoading = false;
                $scope.menuIngredientLoading = false;
                $scope.purchaseSummary = { loading: false, data: null, expanded: {} };
                $scope.purchaseStockAudit = { loading: false, data: null };

                $http.get(url).success(function(data){
                    $scope.stockUsage = data.records;
                    console.dir($scope.stockUsage);
                });

                $scope.loadStockDetail = function() {
                    if ($scope.stockDetailLoaded || $scope.stockDetailLoading) return;
                    $scope.stockDetailLoading = true;
                    var urlDetail = 'php/get_stock_usage.php?f=getStockUsageDetail&outlet='+outlet+'&date_start='+encodeURIComponent(dStart)+'&date_end='+encodeURIComponent(dEnd);
                    $http.get(urlDetail).success(function(data){
                    $scope.stockDetail = data.records;
                    $scope.stockDetailMeta = data.meta || null;
                    $scope.stockDetailExtra = data.extra || null;
                    $scope.stockDetailTotals = {
                        penggunaan_value: 0,
                        aktual_value: 0,
                        selisih_value: 0,
                        penggunaan_qty: 0,
                        aktual_qty: 0,
                        selisih_qty: 0,
                    };
                    if ($scope.stockDetail && $scope.stockDetail.length > 0) {
                        angular.forEach($scope.stockDetail, function(r){
                            $scope.stockDetailTotals.penggunaan_value += (r.penggunaan_value || 0);
                            $scope.stockDetailTotals.aktual_value += (r.aktual_value || 0);
                            $scope.stockDetailTotals.selisih_value += (r.selisih_value || 0);
                            $scope.stockDetailTotals.penggunaan_qty += (r.penggunaan_qty || 0);
                            $scope.stockDetailTotals.aktual_qty += (r.aktual_resep || 0);
                            $scope.stockDetailTotals.selisih_qty += (r.selisih_qty || 0);
                        });
                    }
                    if ($scope.stockDetail && $scope.stockDetail.length > 0) {
                        $scope.detailStockStartDate = $scope.stockDetail[0].tanggal_stok_awal;
                        $scope.detailStockEndDate = $scope.stockDetail[0].tanggal_stok_akhir;
                    } else {
                        $scope.detailStockStartDate = null;
                        $scope.detailStockEndDate = null;
                    }

                        $scope.stockDetailLoaded = true;
                        $scope.stockDetailLoading = false;
                    }).error(function(){
                        $scope.stockDetailLoaded = true;
                        $scope.stockDetailLoading = false;
                    });
                };

                $scope.loadMenuIngredientUsage = function() {
                    if ($scope.menuIngredientLoaded || $scope.menuIngredientLoading) return;
                    $scope.menuIngredientLoading = true;
                    var urlMenu = 'php/get_stock_usage.php?f=getMenuIngredientUsage&outlet='+outlet+'&date_start='+encodeURIComponent(dStart)+'&date_end='+encodeURIComponent(dEnd);
                    $http.get(urlMenu).success(function(res){
                        $scope.menuIngredientUsage = res.records || [];
                        $scope.menuIngredientLoaded = true;
                        $scope.menuIngredientLoading = false;
                    }).error(function(){
                        $scope.menuIngredientLoaded = true;
                        $scope.menuIngredientLoading = false;
                    });
                };

                $scope.loadPurchaseSummary = function() {
                    if ($scope.purchaseSummaryLoaded || $scope.purchaseSummary.loading) return;
                    $scope.purchaseSummary.loading = true;
                    var urlPurchaseSummary = 'php/get_stock_usage.php?f=getPurchaseSummary&outlet='+outlet+'&date_start='+encodeURIComponent(dStart)+'&date_end='+encodeURIComponent(dEnd)+'&exclude_recent_days='+($scope.model.exclude_recent_purchases ? '5' : '0');
                    $http.get(urlPurchaseSummary).success(function(res){
                        $scope.purchaseSummary.loading = false;
                        $scope.purchaseSummary.data = res && res.success ? res : null;
                        if ($scope.purchaseSummary.data && $scope.purchaseSummary.data.central_kitchen_bahan_baku_orders) {
                            var excludedKey = 'stockUsageExcludedSofhr:' + outlet + ':' + dStart + ':' + dEnd;
                            var excludedMap = {};
                            try {
                                excludedMap = JSON.parse(window.localStorage.getItem(excludedKey) || '{}') || {};
                            } catch (e) {
                                excludedMap = {};
                            }
                            angular.forEach($scope.purchaseSummary.data.central_kitchen_bahan_baku_orders, function(order) {
                                order.excluded = !!excludedMap[order.so_no + '|' + order.date];
                            });
                        }
                        $scope.purchaseSummaryLoaded = true;
                    }).error(function(){
                        $scope.purchaseSummary.loading = false;
                        $scope.purchaseSummary.data = null;
                        $scope.purchaseSummaryLoaded = true;
                    });
                };

                $scope.loadPurchaseStockAudit = function() {
                    if (!$scope.purchaseSummary.data) return;
                    var latestIncludedDate = dEnd;
                    var orders = $scope.purchaseSummary.data.central_kitchen_bahan_baku_orders || [];
                    var includedDates = orders.filter(function(order) { return !order.excluded; }).map(function(order) { return order.date; });
                    if (includedDates.length > 0) latestIncludedDate = includedDates.sort().pop();
                    $scope.purchaseStockAudit.loading = true;
                    var urlAudit = 'php/get_stock_usage.php?f=getPurchaseStockAudit&outlet='+outlet+'&date_start='+encodeURIComponent(dStart)+'&date_end='+encodeURIComponent(dEnd)+'&effective_end='+encodeURIComponent(latestIncludedDate);
                    $http.get(urlAudit).success(function(res){
                        $scope.purchaseStockAudit.data = res && res.success ? res : null;
                        $scope.purchaseStockAudit.loading = false;
                    }).error(function(){
                        $scope.purchaseStockAudit.data = null;
                        $scope.purchaseStockAudit.loading = false;
                    });
                };

                // Define the loaders with the current filters before invoking the active tab.
                if ($scope.activeTab === 'detail') {
                    $scope.loadStockDetail();
                } else if ($scope.activeTab === 'menu') {
                    $scope.loadMenuIngredientUsage();
                } else if ($scope.activeTab === 'purchase') {
                    $scope.loadPurchaseSummary();
                }
            }

            $scope.togglePurchaseSummary = function (section) {
                section = section || 'cash_other';
                $scope.purchaseSummary.expanded[section] = !$scope.purchaseSummary.expanded[section];
            };

            $scope.togglePurchaseOrderExclude = function (order) {
                var outlet = $scope.model.outlet;
                var dStart = formatDateYMD($scope.model.date_start);
                var dEnd = formatDateYMD($scope.model.date_end);
                var key = 'stockUsageExcludedSofhr:' + outlet + ':' + dStart + ':' + dEnd;
                var map = {};
                try {
                    map = JSON.parse(window.localStorage.getItem(key) || '{}') || {};
                } catch (e) {
                    map = {};
                }
                map[order.so_no + '|' + order.date] = !!order.excluded;
                window.localStorage.setItem(key, JSON.stringify(map));
            };

            $scope.getPurchaseBahanBakuExcludedTotal = function () {
                var data = $scope.purchaseSummary.data;
                var total = 0;
                if (!data) return total;
                angular.forEach(data.central_kitchen_bahan_baku_orders || [], function(order) {
                    if (order.excluded) total += Number(order.total || 0);
                });
                return total;
            };

            $scope.getPurchaseBahanBakuTotal = function () {
                var data = $scope.purchaseSummary.data;
                if (!data) return 0;
                return $scope.getPurchaseCentralBahanBakuTotal() + $scope.getPurchaseCashBahanBakuTotal();
            };

            $scope.getPurchaseCentralBahanBakuTotal = function () {
                var data = $scope.purchaseSummary.data;
                if (!data) return 0;
                var central = 0;
                angular.forEach(data.central_kitchen_bahan_baku_orders || [], function(order) {
                    if (!order.excluded) central += Number(order.total || 0);
                });
                return central;
            };

            $scope.getPurchaseCashBahanBakuTotal = function () {
                var data = $scope.purchaseSummary.data;
                if (!data) return 0;
                var cash = 0;
                angular.forEach(data.items || [], function(item) {
                    if (item.key === 'cash_bahan_baku') cash = Number(item.amount || 0);
                });
                return cash;
            };

            $scope.getPurchaseBahanBakuPercent = function () {
                var data = $scope.purchaseSummary.data;
                if (!data || Number(data.nett_omzet || 0) <= 0) return 0;
                return ($scope.getPurchaseBahanBakuTotal() / Number(data.nett_omzet)) * 100;
            };

            $scope.getPurchaseOperationalTotal = function () {
                var data = $scope.purchaseSummary.data;
                if (!data) return 0;
                var total = 0;
                angular.forEach(data.items || [], function(item) {
                    if (item.key === 'central_kitchen_operasional' || item.key === 'cash_other') {
                        total += Number(item.amount || 0);
                    }
                });
                return total;
            };

            $scope.getPurchaseOperationalPercent = function () {
                var data = $scope.purchaseSummary.data;
                if (!data || Number(data.nett_omzet || 0) <= 0) return 0;
                return ($scope.getPurchaseOperationalTotal() / Number(data.nett_omzet)) * 100;
            };

            $scope.downloadDetailStokXls = function () {
                var outlet = $scope.model.outlet;
                var dStart = formatDateYMD($scope.model.date_start);
                var dEnd = formatDateYMD($scope.model.date_end);
                var url = 'php/get_stock_usage.php?f=downloadStockUsageDetail&outlet=' + encodeURIComponent(outlet) +
                    '&date_start=' + encodeURIComponent(dStart) +
                    '&date_end=' + encodeURIComponent(dEnd);
                document.location.href = url;
            };
        }]);
