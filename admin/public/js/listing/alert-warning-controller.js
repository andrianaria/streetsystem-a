angular.module('RollRock')
    .controller('AlertWarningController', ['$scope', '$http', '$timeout', '$state', 'CommonService', 'DataService',
        function ($scope, $http, $timeout, $state, CommonService, DataService) {
            $scope.model = {
                outlet: null,
                period: new Date(2026, 6, 24)
            };
            $scope.dateOptions1 = CommonService.monthlyPicker();
            $scope.datepicker = { openedModel: false };
            $scope.outletList = [];
            $scope.result = null;
            $scope.loading = false;
            $scope.openedOutletId = null;

            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker.openedModel = true;
                }, 50);
            };

            function riskClass(score) {
                score = Number(score || 0);
                if (score >= 70) return 'risk-high';
                if (score >= 35) return 'risk-medium';
                return 'risk-low';
            }

            $scope.getRiskClass = riskClass;

            $scope.toggleOutlet = function (outletId) {
                $scope.openedOutletId = ($scope.openedOutletId === outletId) ? null : outletId;
            };

            $scope.reload = function () {
                if (!$scope.model.period) return;
                var month = CommonService.getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
                var access = 'all';
                if (!$scope.user) return;
                if (!CommonService.canAccessFullOutlets($scope.user)) {
                    access = $scope.user.outlet_id;
                } else if ($scope.model.outlet && $scope.model.outlet !== 'all') {
                    access = String($scope.model.outlet);
                }

                $scope.loading = true;
                var url = 'php/get_reportdata.php?f=getExpenseAlerts'
                    + '&month=' + encodeURIComponent(month)
                    + '&access=' + encodeURIComponent(access);
                $http.get(url).success(function (res) {
                    $scope.loading = false;
                    $scope.result = res;
                    if (res && res.outlets && res.outlets.length > 0 && !$scope.openedOutletId) {
                        $scope.openedOutletId = res.outlets[0].outlet_id;
                    }
                }).error(function () {
                    $scope.loading = false;
                    $scope.result = { success: 0, outlets: [], summary: {} };
                });
            };

            function activate() {
                $http.get('php/get_user.php').success(function (user) {
                    $scope.user = user;
                    if ($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                        return;
                    }

                    DataService.getOutlets(user).then(function (outlets) {
                        $scope.outletList = [];
                        if (CommonService.canAccessFullOutlets(user)) {
                            $scope.outletList.push({ id: 'all', outlet_name: 'SEMUA OUTLET', name: 'SEMUA OUTLET' });
                        }

                        angular.forEach(outlets || [], function (row) {
                            $scope.outletList.push({
                                id: row.id,
                                outlet_name: row.outlet_name || row.name,
                                name: row.name || row.outlet_name
                            });
                        });

                        if ($scope.outletList.length > 0) {
                            $scope.model.outlet = $scope.outletList[0].id;
                        }

                        $scope.reload();
                    });
                });
            }

            activate();
        }]);
