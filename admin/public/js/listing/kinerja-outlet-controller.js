angular.module('RollRock')
    .controller('KinerjaOutletController', ['$scope', '$http', '$q', '$state', '$stateParams', '$timeout', 'CommonService', 'DataService',
        function ($scope, $http, $q, $state, $stateParams, $timeout, CommonService, DataService) {
            $scope.model = { outlet: null, date_start: null, date_end: null, preset: 'current_month', exclude_recent_purchases: false };
            $scope.dateStartInput = '';
            $scope.dateEndInput = '';
            $scope.dateStartPicker = null;
            $scope.dateEndPicker = null;
            $scope.dateOptions = { formatYear: 'yy', initDate: null, startingDay: 1 };
            $scope.loading = false;
            $scope.summary = null;
            $scope.dashboardItems = [];
            $scope.riskItems = [];
            $scope.outletOverview = [];
            $scope.overviewLoading = false;
            $scope.viewMode = 'compare';

            $scope.openStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = $scope.datepicker || {};
                    $scope.datepicker.openedStart = true;
                }, 50);
            };
            $scope.openEndDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = $scope.datepicker || {};
                    $scope.datepicker.openedEnd = true;
                }, 50);
            };

            var reportUtils = window.RollRockReportUtils;
            function toYMD(date) { return reportUtils.toYMD(date); }

            function parseYMD(value) { return reportUtils.parseYMD(value); }

            function setPresetDates(preset) {
                var now = new Date();
                var start;
                var end;
                if (preset === 'previous_month') {
                    start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
                    end = new Date(now.getFullYear(), now.getMonth(), 0);
                } else if (preset === 'current_year') {
                    start = new Date(now.getFullYear(), 0, 1);
                    end = now;
                } else if (preset === 'previous_year') {
                    start = new Date(now.getFullYear() - 1, 0, 1);
                    end = new Date(now.getFullYear() - 1, 11, 31);
                } else {
                    preset = 'current_month';
                    start = new Date(now.getFullYear(), now.getMonth(), 1);
                    end = now;
                }
                $scope.model.preset = preset;
                $scope.model.date_start = toYMD(start);
                $scope.model.date_end = toYMD(end);
                $scope.dateStartInput = $scope.model.date_start;
                $scope.dateEndInput = $scope.model.date_end;
                $scope.dateStartPicker = start;
                $scope.dateEndPicker = end;
            }

            $scope.applyPreset = function () {
                setPresetDates($scope.model.preset);
                $scope.applyFilters();
            };
            $scope.manualDateChange = function () {
                $scope.model.preset = '';
                $scope.model.date_start = $scope.dateStartInput;
                $scope.model.date_end = $scope.dateEndInput;
                $scope.applyFilters();
            };

            function validDateRange(start, end) { return reportUtils.validDateRange(start, end); }

            function normalizedDate(value) {
                if (value instanceof Date) return toYMD(value);
                var text = String(value || '').trim();
                if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text;
                var parsed = new Date(text);
                return isNaN(parsed.getTime()) ? text.slice(0, 10) : toYMD(parsed);
            }

            function filterDate(inputValue, modelValue) {
                var input = String(inputValue || '').trim();
                return /^\d{4}-\d{2}-\d{2}$/.test(input) ? input : normalizedDate(modelValue);
            }

            function syncFilterState() {
                var start = filterDate($scope.dateStartInput, $scope.model.date_start);
                var end = filterDate($scope.dateEndInput, $scope.model.date_end);
                $state.go('app.kinerjaoutlet', {
                    outlet: $scope.model.outlet,
                    date_start: start,
                    date_end: end,
                    exclude_recent_purchases: $scope.model.exclude_recent_purchases ? '1' : '0'
                }, { notify: false, location: 'replace' });
            }

            $scope.applyFilters = function () {
                var start = toYMD($scope.dateStartPicker);
                var end = toYMD($scope.dateEndPicker);
                if (!validDateRange(start, end)) {
                    $scope.filterError = 'Tanggal harus berformat YYYY-MM-DD dan tanggal mulai tidak boleh melewati tanggal akhir.';
                    return;
                }
                $scope.filterError = '';
                $scope.model.date_start = start;
                $scope.model.date_end = end;
                syncFilterState();
                $scope.load();
            };

            $scope.changeOutlet = function () {
                $scope.model.date_start = toYMD($scope.dateStartPicker);
                $scope.model.date_end = toYMD($scope.dateEndPicker);
                $scope.dateStartInput = $scope.model.date_start;
                $scope.dateEndInput = $scope.model.date_end;
                syncFilterState();
                $scope.load();
            };

            function findItem(key) {
                var items = ($scope.summary && $scope.summary.items) || [];
                for (var i = 0; i < items.length; i++) {
                    if (items[i].key === key) return items[i];
                }
                return { amount: 0, percent_nett_omzet: 0 };
            }
            $scope.findItem = findItem;

            function buildDashboardItems() {
                var items = ($scope.summary && $scope.summary.items) || [];
                var meta = {
                    central_kitchen_bahan_baku: {
                        label: 'Central Kitchen - Bahan Baku',
                        source: 'SO-FHR',
                        action: 'Cek pembelian bahan baku dan stok'
                    },
                    central_kitchen_operasional: {
                        label: 'Central Kitchen - Operasional',
                        source: 'SO-FHR',
                        action: 'Cek SO-FHR operasional'
                    },
                    cash_bahan_baku: {
                        label: 'Bahan Baku dari Kas',
                        source: 'Kas',
                        action: 'Cek nota dan kategori bahan baku'
                    },
                    cash_other: {
                        label: 'Pengeluaran Lain dari Kas',
                        source: 'Kas',
                        action: 'Cek transaksi kas dan bukti'
                    }
                };
                var result = [];
                for (var i = 0; i < items.length; i++) {
                    var item = items[i];
                    var info = meta[item.key] || { label: item.key, source: '', action: 'Cek detail transaksi' };
                    var percent = Number(item.percent_nett_omzet || 0);
                    var risk = percent >= 45 ? 'high' : (percent >= 10 ? 'medium' : 'normal');
                    result.push({
                        key: item.key,
                        label: info.label,
                        source: info.source,
                        action: info.action,
                        amount: Number(item.amount || 0),
                        percent_nett_omzet: percent,
                        risk: risk,
                        barWidth: Math.min(Math.max(percent, 0), 100)
                    });
                }
                $scope.dashboardItems = result;
                $scope.riskItems = result.slice().sort(function (a, b) {
                    return b.percent_nett_omzet - a.percent_nett_omzet;
                });
            }

            $scope.load = function () {
                if (!$scope.model.outlet || !$scope.model.date_start || !$scope.model.date_end) return;
                var start = $scope.dateStartInput || formatDateYMD($scope.model.date_start);
                var end = $scope.dateEndInput || formatDateYMD($scope.model.date_end);
                $scope.loadOverview(start, end);
                if ($scope.viewMode === 'compare') {
                    $scope.summary = null;
                    $scope.dashboardItems = [];
                    $scope.riskItems = [];
                    return;
                }
                $scope.loading = true;
                var url = summaryUrl($scope.model.outlet, start, end, $scope.model.exclude_recent_purchases);
                $http.get(url).success(function (data) {
                    $scope.summary = data && data.success ? data : null;
                    buildDashboardItems();
                    $scope.loading = false;
                }).error(function () {
                    $scope.summary = null;
                    $scope.dashboardItems = [];
                    $scope.riskItems = [];
                    $scope.loading = false;
                });
            };

            $scope.bahanBaku = function () { return findItem('central_kitchen_bahan_baku').amount + findItem('cash_bahan_baku').amount; };
            $scope.operasional = function () { return findItem('central_kitchen_operasional').amount + findItem('cash_other').amount; };
            $scope.bahanBakuPercent = function () { return $scope.summary && $scope.summary.nett_omzet > 0 ? ($scope.bahanBaku() / $scope.summary.nett_omzet) * 100 : 0; };
            $scope.operasionalPercent = function () { return $scope.summary && $scope.summary.nett_omzet > 0 ? ($scope.operasional() / $scope.summary.nett_omzet) * 100 : 0; };
            $scope.hasAttention = function () { return $scope.bahanBakuPercent() > 45 || $scope.operasionalPercent() > 15; };
            $scope.totalTracked = function () { return $scope.bahanBaku() + $scope.operasional(); };
            $scope.totalTrackedPercent = function () { return $scope.summary && $scope.summary.nett_omzet > 0 ? ($scope.totalTracked() / $scope.summary.nett_omzet) * 100 : 0; };
            $scope.riskLabel = function (risk) { return risk === 'high' ? 'Tinggi' : (risk === 'medium' ? 'Pantau' : 'Normal'); };
            $scope.riskClass = function (risk) { return risk === 'high' ? 'kinerja-danger' : (risk === 'medium' ? 'kinerja-warning' : 'kinerja-ok'); };

            function summaryUrl(outlet, start, end, excludeRecentDays) {
                return 'php/get_stock_usage.php?f=getPurchaseSummary&outlet=' + encodeURIComponent(outlet) +
                    '&date_start=' + encodeURIComponent(start) + '&date_end=' + encodeURIComponent(end) +
                    '&exclude_recent_days=' + (excludeRecentDays ? '5' : '0');
            }

            function overviewRow(outlet, data) {
                var items = data && data.success ? (data.items || []) : [];
                var nett = data && data.success ? Number(data.nett_omzet || 0) : 0;
                var raw = 0;
                var operational = 0;
                for (var i = 0; i < items.length; i++) {
                    if (items[i].key === 'central_kitchen_bahan_baku' || items[i].key === 'cash_bahan_baku') raw += Number(items[i].amount || 0);
                    if (items[i].key === 'central_kitchen_operasional' || items[i].key === 'cash_other') operational += Number(items[i].amount || 0);
                }
                var rawPercent = nett > 0 ? raw / nett * 100 : 0;
                var operationalPercent = nett > 0 ? operational / nett * 100 : 0;
                var score = Math.max(rawPercent / 45, operationalPercent / 15);
                return {
                    id: String(outlet.id), name: outlet.name, nett: nett, raw: raw, operational: operational,
                    rawPercent: rawPercent, operationalPercent: operationalPercent,
                    totalPercent: rawPercent + operationalPercent,
                    risk: score >= 1 ? 'high' : (score >= 0.7 ? 'medium' : 'normal'),
                    attention: score >= 0.7
                };
            }

            $scope.overviewRiskLabel = function (risk) { return risk === 'high' ? 'Perlu segera dicek' : (risk === 'medium' ? 'Pantau' : 'Normal'); };
            $scope.overviewRiskClass = function (risk) { return risk === 'high' ? 'kinerja-danger' : (risk === 'medium' ? 'kinerja-warning' : 'kinerja-ok'); };
            $scope.setViewMode = function (mode) {
                $scope.viewMode = mode;
                if (mode === 'detail') $scope.load();
            };
            $scope.overviewAction = function (row) {
                var detailUrl = $state.href('app.kinerjaoutlet', {
                    outlet: row.id,
                    date_start: $scope.dateStartInput || $scope.model.date_start,
                    date_end: $scope.dateEndInput || $scope.model.date_end,
                    exclude_recent_purchases: $scope.model.exclude_recent_purchases ? '1' : '0'
                });
                window.open(detailUrl, '_blank');
            };

            $scope.loadOverview = function (start, end) {
                if (!$scope.outletList || !$scope.outletList.length) return;
                $scope.overviewLoading = true;
                var ids = [];
                for (var i = 0; i < $scope.outletList.length; i++) ids.push($scope.outletList[i].id);
                var url = 'php/get_stock_usage.php?f=getPurchaseOverview&outlets=' + encodeURIComponent(ids.join(',')) +
                    '&date_start=' + encodeURIComponent(start) + '&date_end=' + encodeURIComponent(end) +
                    '&exclude_recent_days=' + ($scope.model.exclude_recent_purchases ? '5' : '0');
                $http.get(url).then(function (response) {
                    var responseRows = {};
                    var rawRows = response.data && response.data.rows ? response.data.rows : [];
                    for (var k = 0; k < rawRows.length; k++) responseRows[String(rawRows[k].outlet_id)] = rawRows[k];
                    var rows = [];
                    for (var j = 0; j < $scope.outletList.length; j++) {
                        var outlet = $scope.outletList[j];
                        var row = responseRows[String(outlet.id)] || { success: 1, items: [], nett_omzet: 0 };
                        if (responseRows[String(outlet.id)]) {
                            row = {
                                success: 1,
                                nett_omzet: row.nett_omzet,
                                items: [
                                    { key: 'central_kitchen_bahan_baku', amount: row.raw, percent_nett_omzet: row.raw_percent },
                                    { key: 'central_kitchen_operasional', amount: row.operational, percent_nett_omzet: row.operational_percent }
                                ]
                            };
                        }
                        rows.push(overviewRow(outlet, row));
                    }
                    rows.sort(function (a, b) { return b.totalPercent - a.totalPercent; });
                    $scope.outletOverview = rows;
                    $scope.overviewLoading = false;
                }, function () {
                    $scope.outletOverview = [];
                    $scope.overviewLoading = false;
                });
            };

            $scope.goToStockUsage = function () { $state.go('app.stockusage'); };
            $scope.goToPerformanceReport = function () { $state.go('app.performancereport'); };

            $http.get('php/get_user.php').success(function (user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                DataService.getOutlets(user).then(function (outlets) {
                    $scope.outletList = outlets || [];
                    if (!$scope.outletList.length) return;
                    setPresetDates('current_month');
                    if ($stateParams && $stateParams.outlet) {
                        $scope.model.outlet = parseInt($stateParams.outlet, 10);
                        $scope.viewMode = 'detail';
                    } else {
                        $scope.model.outlet = parseInt($scope.outletList[0].id, 10);
                    }
                    if ($stateParams && $stateParams.date_start && $stateParams.date_end) {
                        $scope.model.date_start = $stateParams.date_start;
                        $scope.model.date_end = $stateParams.date_end;
                        $scope.dateStartInput = $stateParams.date_start;
                        $scope.dateEndInput = $stateParams.date_end;
                        $scope.dateStartPicker = parseYMD($stateParams.date_start);
                        $scope.dateEndPicker = parseYMD($stateParams.date_end);
                        $scope.model.preset = '';
                    }
                    if ($stateParams && String($stateParams.exclude_recent_purchases) === '1') {
                        $scope.model.exclude_recent_purchases = true;
                    }
                    $scope.dateStartPicker = parseYMD($scope.model.date_start) || $scope.dateStartPicker;
                    $scope.dateEndPicker = parseYMD($scope.model.date_end) || $scope.dateEndPicker;
                    $scope.load();
                });
            });
        }]);
