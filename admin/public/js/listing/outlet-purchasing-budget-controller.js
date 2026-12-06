angular.module('RollRock').controller('OutletPurchasingBudgetController', [
    '$scope', '$http', '$state', 'toaster', 'DataService',
    function($scope, $http, $state, toaster, DataService) {
        $scope.loading = false;
        $scope.saving = false;
        $scope.today = new Date();
        $scope.model = {
            month: new Date($scope.today.getFullYear(), $scope.today.getMonth(), 1),
            budgetPercent: 40,
            outlet: null,
            periodWeeks: 1,
            biweekly: false,
            includePb1: false
        };
        $scope.rows = [];
        $scope.outletList = [];
        $scope.expandedWeeks = {};

        function monthValue(date) {
            return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0');
        }

        function updateRemainingBudget(rows) {
            $scope.currentBudget = null;
            angular.forEach(rows, function(row) {
                var spend = Number(row.current_spend || 0);
                row.remaining_budget_last_month = row.budget_last_month === null || row.budget_last_month === undefined
                    ? null : Number(row.budget_last_month) - spend;
                row.remaining_budget_previous_week = row.budget_previous_week === null || row.budget_previous_week === undefined
                    ? null : Number(row.budget_previous_week) - spend;
                if (row.is_current) {
                    $scope.currentBudget = row;
                }
            });
        }

        function activate() {
            $http.get('php/get_user.php').success(function(user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                DataService.getOutlets(user).then(function(outlets) {
                    $scope.outletList = outlets || [];
                    if (!$scope.outletList.length) return;
                    $scope.model.outlet = $scope.outletList[0].id;
                    $scope.load();
                });
            }).error(function() { $state.go('app.login'); });
        }

        $scope.load = function() {
            if (!$scope.model.outlet) return;
            $scope.loading = true;
            var url = 'php/get_outlet_purchasing_budget.php?outlet_id=' + encodeURIComponent($scope.model.outlet)
                + '&month=' + encodeURIComponent(monthValue($scope.model.month));
            $http.get(url).success(function(res) {
                $scope.loading = false;
                if (!res || !res.success) {
                    toaster.pop('error', 'Gagal', (res && res.message) || 'Data budget tidak dapat dimuat.');
                    return;
                }
                $scope.rows = res.rows || [];
                updateRemainingBudget($scope.rows);
                $scope.expandedWeeks = {};
                // Keep the select and the response data on the exact same outlet.
                $scope.model.outlet = Number(res.outlet.id);
                $scope.budgetPercent = Number(res.budget_percent || 0);
                $scope.model.budgetPercent = $scope.budgetPercent;
                $scope.model.periodWeeks = Number(res.period_weeks) === 2 ? 2 : 1;
                $scope.model.biweekly = $scope.model.periodWeeks === 2;
                $scope.model.includePb1 = res.include_pb1 === true || Number(res.include_pb1) === 1;
                $scope.monthLabel = res.month_label;
                $scope.previousMonthLabel = res.previous_month_label;
                $scope.currentWeek = res.current_week;
                $scope.currentWeekLabel = res.current_week_label || ($scope.currentWeek ? 'Minggu ' + $scope.currentWeek : null);
                $scope.selectedOutletName = res.outlet && res.outlet.name;
            }).error(function() {
                $scope.loading = false;
                toaster.pop('error', 'Gagal', 'Data Budget Belanja Outlet tidak dapat dimuat.');
            });
        };

        $scope.changeFilter = function() { $scope.load(); };
        $scope.changeMonth = function() { $scope.load(); };
        $scope.toggleSpendDetails = function(week) {
            $scope.expandedWeeks[week] = !$scope.expandedWeeks[week];
        };
        $scope.openMonth = function($event) {
            $event.preventDefault();
            $event.stopPropagation();
            $scope.monthPickerOpen = true;
        };
        $scope.saveBudget = function() {
            var percent = Number($scope.model.budgetPercent);
            if (!isFinite(percent) || percent < 0 || percent > 300) {
                toaster.pop('warning', 'Periksa nilai', 'Persentase harus antara 0% sampai 300%.');
                return;
            }
            $scope.saving = true;
            $http({
                method: 'POST', url: 'php/get_outlet_purchasing_budget.php',
                data: { outlet_id: $scope.model.outlet, budget_percent: percent, period_weeks: $scope.model.biweekly ? 2 : 1, include_pb1: !!$scope.model.includePb1 },
                headers: { 'Content-Type': 'application/json' }
            }).success(function(res) {
                $scope.saving = false;
                if (!res || !res.success) {
                    toaster.pop('error', 'Gagal', (res && res.message) || 'Persentase gagal disimpan.');
                    return;
                }
                toaster.pop('success', 'Tersimpan', 'Persentase budget outlet berhasil diperbarui.');
                $scope.load();
            }).error(function() {
                $scope.saving = false;
                toaster.pop('error', 'Gagal', 'Persentase budget gagal disimpan.');
            });
        };

        activate();
    }
]);
