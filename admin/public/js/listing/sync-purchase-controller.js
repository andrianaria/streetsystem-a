angular.module('RollRock')
    .controller('SyncPurchaseController', ['$scope', '$http', '$timeout', '$state', 'CommonService', 'DataService', 'toaster',
        function ($scope, $http, $timeout, $state, CommonService, DataService, toaster) {
            $scope.model = {
                outlet: null,
                period: new Date(),
            };
            $scope.dateOptions1 = CommonService.monthlyPicker();
            $scope.notification = "";
            $scope.lastResult = null;

            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = { openedModel: true };
                }, 50);
            };

            activate();

            function activate() {
                $http.get('php/get_user.php').success(function (user) {
                    $scope.user = user;
                    if ($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                        return;
                    }
                    DataService.getOutlets(user).then(function (outlets) {
                        $scope.outletList = outlets;
                        if (outlets && outlets.length > 0) {
                            $scope.model.outlet = outlets[0].id;
                        }
                    });
                });
            }

            $scope.syncPurchase = function () {
                // Reverted to non-stream sync (progress shown after finished)
                $scope.syncPurchaseOnce();
            };

            $scope.syncPurchaseOnce = function () {
                if (!$scope.model.outlet) return;
                var period = $scope.model.period || new Date();
                var strMonth = CommonService.getStrDate(period.getMonth(), period.getFullYear());
                $scope.notification = "Sync running...";
                $scope.lastResult = null;
                $scope.isSyncing = true;

                var url = 'php/sync_purchase_data.php?outlet=' + encodeURIComponent($scope.model.outlet) + '&month=' + encodeURIComponent(strMonth);
                $http.get(url).success(function (res) {
                    $scope.lastResult = res;
                    $scope.progressLines = res && res.details ? res.details : null;
                    $scope.notification = "Sync selesai!";
                    $scope.isSyncing = false;
                    toaster.pop('success', 'Success', 'Sync purchase selesai');
                }).error(function (err) {
                    $scope.lastResult = err;
                    $scope.notification = "Sync gagal!";
                    $scope.isSyncing = false;
                    toaster.pop('error', 'Error', 'Sync purchase gagal');
                });
            }
        }]);
