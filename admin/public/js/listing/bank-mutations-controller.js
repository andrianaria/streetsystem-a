angular.module('RollRock').controller('BankMutationsController', ['$scope', '$http', '$state', '$timeout', 'CommonService', 'DataService',
    function ($scope, $http, $state, $timeout, CommonService, DataService) {
        $scope.model = { outlet: null, period: new Date() };
        $scope.outletList = [];
        $scope.records = [];
        $scope.summary = { total: 0, debit: 0, credit: 0 };
        $scope.loading = false;
        $scope.error = '';
        $scope.qcksearch = { query: '' };
        $scope.typeFilter = '';
        $scope.reconciledFilter = '';
        $scope.dateOptions = CommonService.monthlyPicker();

        $scope.openMonth = function ($event) {
            $event.preventDefault(); $event.stopPropagation();
            $timeout(function () { $scope.datepicker = { opened: true }; }, 50);
        };
        function periodKey() {
            var m = $scope.model.period.getMonth() + 1;
            return $scope.model.period.getFullYear() + '-' + (m < 10 ? '0' + m : m);
        }
        $scope.matches = function (row) {
            var q = String($scope.qcksearch.query || '').toLowerCase();
            if (q && (String(row.description || '') + ' ' + String(row.branch_code || '')).toLowerCase().indexOf(q) === -1) return false;
            if ($scope.typeFilter && row.transaction_type !== $scope.typeFilter) return false;
            if ($scope.reconciledFilter === 'yes' && row.manual_reconciled != 1) return false;
            if ($scope.reconciledFilter === 'no' && row.manual_reconciled == 1) return false;
            return true;
        };
        $scope.reload = function () {
            if (!$scope.model.outlet) return;
            $scope.loading = true; $scope.error = '';
            $http.get('php/get_bank_mutations.php?outlet=' + encodeURIComponent($scope.model.outlet) + '&month=' + encodeURIComponent(periodKey()) + '&_ts=' + Date.now(), {cache: false})
                .success(function (data) {
                    $scope.loading = false;
                    if (!data || data.success != 1) { $scope.error = data && data.message ? data.message : 'Mutasi bank tidak dapat dimuat.'; return; }
                    $scope.records = data.records || [];
                    $scope.summary = data.summary || { total: 0, debit: 0, credit: 0 };
                }).error(function (data) {
                    $scope.loading = false;
                    $scope.error = data && data.message ? data.message : 'Mutasi bank tidak dapat dimuat.';
                });
        };
        $scope.changeOutlet = $scope.reload;

        $http.get('php/get_user.php').success(function (user) {
            $scope.user = user;
            if (!$scope.user || !$scope.user.id) { $state.go('app.login'); return; }
            DataService.getOutlets(user).then(function (outlets) {
                $scope.outletList = outlets || [];
                if ($scope.outletList.length) { $scope.model.outlet = $scope.outletList[0].id; $scope.reload(); }
            });
        });
    }]);
