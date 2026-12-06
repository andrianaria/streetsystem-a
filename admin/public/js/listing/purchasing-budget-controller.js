angular.module('RollRock').controller('PurchasingBudgetController', [
    '$scope', '$http', '$state', 'toaster',
    function($scope, $http, $state, toaster) {
        $scope.loading = false;
        $scope.saving = false;
        $scope.today = new Date();
        $scope.model = {
            month: new Date($scope.today.getFullYear(), $scope.today.getMonth(), 1),
            budgetPercent: 100
        };
        $scope.rows = [];
        $scope.total = null;

        function monthValue(date) {
            return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0');
        }

        function updateRemainingBudget(rows) {
            $scope.currentBudget = null;
            angular.forEach(rows, function(row) {
                var spend = Number(row.current_po || 0);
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
                $scope.load();
            }).error(function() {
                $state.go('app.login');
            });
        }

        $scope.load = function() {
            $scope.loading = true;
            $http.get('php/get_purchasing_budget.php?month=' + encodeURIComponent(monthValue($scope.model.month)))
                .success(function(res) {
                    $scope.loading = false;
                    if (!res || !res.success) {
                        toaster.pop('error', 'Gagal', (res && res.message) || 'Data budget tidak dapat dimuat.');
                        return;
                    }
                    $scope.rows = res.rows || [];
                    $scope.total = res.total || null;
                    updateRemainingBudget($scope.rows);
                    $scope.budgetPercent = Number(res.budget_percent || 0);
                    $scope.model.budgetPercent = $scope.budgetPercent;
                    $scope.monthLabel = res.month_label;
                    $scope.previousMonthLabel = res.previous_month_label;
                    $scope.currentWeek = res.current_week;
                    $scope.updatedAt = res.updated_at;
                }).error(function() {
                    $scope.loading = false;
                    toaster.pop('error', 'Gagal', 'Data Purchasing Budget tidak dapat dimuat.');
                });
        };

        $scope.changeMonth = function() {
            $scope.load();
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
                method: 'POST',
                url: 'php/get_purchasing_budget.php',
                data: { budget_percent: percent },
                headers: { 'Content-Type': 'application/json' }
            }).success(function(res) {
                $scope.saving = false;
                if (!res || !res.success) {
                    toaster.pop('error', 'Gagal', (res && res.message) || 'Persentase gagal disimpan.');
                    return;
                }
                toaster.pop('success', 'Tersimpan', 'Persentase budget berhasil diperbarui.');
                $scope.load();
            }).error(function() {
                $scope.saving = false;
                toaster.pop('error', 'Gagal', 'Persentase budget gagal disimpan.');
            });
        };

        $scope.percentOf = function(value, target) {
            if (value === null || value === undefined || !target) return null;
            return Number(value) / Number(target) * 100;
        };

        activate();
    }
]);
