angular.module('RollRock').controller('DashboardMonitoringController', [
    '$scope', '$http', '$state', 'toaster',
    function($scope, $http, $state, toaster) {
        $scope.loading = false;
        $scope.saving = false;
        $scope.today = new Date();
        $scope.model = { month: new Date($scope.today.getFullYear(), $scope.today.getMonth(), 1), targetPercent: 150 };
        $scope.rows = [];
        $scope.activeTab = 'snapshot';
        $scope.salesTotal = null;
        $scope.salesWeekly = [];

        function monthValue(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0'); }
        $scope.load = function() {
            $scope.loading = true;
            var url = 'php/get_dashboard_monitoring.php?month=' + encodeURIComponent(monthValue($scope.model.month));
            $http.get(url).success(function(res) {
                $scope.loading = false;
                if (!res || !res.success) { toaster.pop('error', 'Gagal', (res && res.message) || 'Snapshot tidak dapat dimuat.'); return; }
                $scope.rows = res.rows || [];
                $scope.targetPercent = Number(res.target_percent || 0);
                $scope.model.targetPercent = $scope.targetPercent;
                $scope.currentWeek = res.current_week;
                $scope.salesTotal = res.sales_total || null;
                $scope.salesWeekly = res.sales_weekly || [];
            }).error(function() { $scope.loading = false; toaster.pop('error', 'Gagal', 'Dashboard Monitoring tidak dapat dimuat.'); });
        };

        $scope.changeMonth = function() { $scope.load(); };
        $scope.openMonth = function(event) { event.preventDefault(); event.stopPropagation(); $scope.monthPickerOpen = true; };
        $scope.setTab = function(tab) { $scope.activeTab = tab; };
        $scope.toggleSalesDetails = function(row) { row.expanded = !row.expanded; };
        $scope.toggleDetails = function(row, type) {
            if (row.detailType === type) { row.detailType = null; return; }
            row.detailType = type;
            row.detailRows = [];
            row.detailLoading = true;
            var detailDate = row.is_current ? row.data_as_of : row.review_date;
            $http.get('php/get_dashboard_monitoring.php?action=detail&review_date=' + encodeURIComponent(detailDate) + '&type=' + encodeURIComponent(type))
                .success(function(res) {
                    row.detailLoading = false;
                    row.detailRows = (res && res.success) ? (res.rows || []) : [];
                }).error(function() { row.detailLoading = false; toaster.pop('error', 'Gagal', 'Detail utang supplier tidak dapat dimuat.'); });
        };
        $scope.saveTarget = function() {
            var target = Number($scope.model.targetPercent);
            if (!isFinite(target) || target < 0 || target > 1000) { toaster.pop('warning', 'Periksa nilai', 'Target rasio harus antara 0% sampai 1000%.'); return; }
            $scope.saving = true;
            $http({ method: 'POST', url: 'php/get_dashboard_monitoring.php', data: { target_percent: target }, headers: { 'Content-Type': 'application/json' } }).success(function(res) {
                $scope.saving = false;
                if (!res || !res.success) { toaster.pop('error', 'Gagal', (res && res.message) || 'Target gagal disimpan.'); return; }
                toaster.pop('success', 'Tersimpan', 'Target monitoring berhasil diperbarui.'); $scope.load();
            }).error(function() { $scope.saving = false; toaster.pop('error', 'Gagal', 'Target monitoring gagal disimpan.'); });
        };

        $http.get('php/get_user.php').success(function(user) {
            if (!user || !user.id) { $state.go('app.login'); return; }
            $scope.load();
        }).error(function() { $state.go('app.login'); });
    }
]);
