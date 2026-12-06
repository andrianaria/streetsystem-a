angular.module('RollRock')
    .controller('StockOpnameHistoryController', ['$scope', '$http', '$state', '$timeout', 'DataService',
        function ($scope, $http, $state, $timeout, DataService) {
            $scope.model = {
                outlet: {},
                date_start: null,
                date_end: null,
                page: 1,
                pageSize: 20,
                total: 0,
                totalPages: 1
            };
            $scope.dateOptions = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1
            };
            $scope.pageSizeList = [10, 20, 50, 100];
            $scope.history = [];
            $scope.activities = [];
            $scope.selected = null;
            $scope.loading = false;
            $scope.activityLoading = false;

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

            activate();

            function activate() {
                $http.get('php/get_user.php').success(function (user) {
                    $scope.user = user;
                    if (!$scope.user || !$scope.user.id) {
                        $state.go('app.login');
                        return;
                    }
                    if ($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                        $state.go('app.home');
                        return;
                    }

                    DataService.getOutlets(user).then(function (outlets) {
                        $scope.outletList = outlets || [];
                        if (!$scope.outletList.length) {
                            return;
                        }
                        $scope.model.outlet = $scope.outletList[0].id;
                        var now = new Date();
                        $scope.model.date_start = new Date(now.getFullYear(), now.getMonth(), 1);
                        $scope.model.date_end = now;
                        $scope.loadHistory(1);
                    });
                });
            }

            function formatDateYMD(value) {
                if (!value) return '';
                var date = new Date(value);
                var month = date.getMonth() + 1;
                var day = date.getDate();
                return date.getFullYear() + '-' + (month < 10 ? '0' + month : month) + '-' + (day < 10 ? '0' + day : day);
            }

            $scope.loadHistory = function (page) {
                if (!$scope.model.outlet) return;
                $scope.model.page = page || $scope.model.page || 1;
                $scope.loading = true;
                $scope.selected = null;
                $scope.activities = [];

                var url = 'php/get_stocklist.php?f=history'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&user=' + encodeURIComponent($scope.user.id)
                    + '&date_start=' + encodeURIComponent(formatDateYMD($scope.model.date_start))
                    + '&date_end=' + encodeURIComponent(formatDateYMD($scope.model.date_end))
                    + '&page=' + encodeURIComponent($scope.model.page)
                    + '&page_size=' + encodeURIComponent($scope.model.pageSize);

                $http.get(url).success(function (data) {
                    $scope.loading = false;
                    $scope.history = data && data.records ? data.records : [];
                    $scope.model.total = data && data.total ? data.total : 0;
                    $scope.model.totalPages = Math.max(1, Math.ceil($scope.model.total / $scope.model.pageSize));
                }).error(function (data) {
                    $scope.loading = false;
                    $scope.error = data && data.message ? data.message : 'History stock opname tidak dapat dimuat.';
                });
            };

            $scope.changeFilter = function () {
                $scope.loadHistory(1);
            };

            $scope.openDetail = function (row) {
                if (!row || !row.stock_id) return;
                $state.go('app.stockopnamedetail', {
                    id: row.stock_id,
                    outlet: $scope.model.outlet
                });
            };

            $scope.prevPage = function () {
                if ($scope.model.page <= 1) return;
                $scope.loadHistory($scope.model.page - 1);
            };

            $scope.nextPage = function () {
                if ($scope.model.page >= $scope.model.totalPages) return;
                $scope.loadHistory($scope.model.page + 1);
            };

            $scope.loadActivities = function (row) {
                if (!row || !row.stock_id) return;
                if ($scope.selected && $scope.selected.stock_id == row.stock_id) {
                    $scope.selected = null;
                    $scope.activities = [];
                    return;
                }
                $scope.selected = row;
                $scope.activityLoading = true;
                $scope.activities = [];
                var url = 'php/get_stocklist.php?f=activities'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&user=' + encodeURIComponent($scope.user.id)
                    + '&id=' + encodeURIComponent(row.stock_id);
                $http.get(url).success(function (data) {
                    $scope.activityLoading = false;
                    $scope.activities = data && data.records ? data.records : [];
                }).error(function () {
                    $scope.activityLoading = false;
                    $scope.activities = [];
                });
            };
        }]);
