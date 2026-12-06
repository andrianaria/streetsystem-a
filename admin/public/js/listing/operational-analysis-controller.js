angular.module('RollRock').controller('OperationalAnalysisController', ['$scope', '$http', '$state', 'DataService', 'toaster', function($scope, $http, $state, DataService, toaster) {
    var now = new Date();
    function pad(n) { return ('0' + n).slice(-2); }
    function dateValue(value) {
        if (typeof value === 'string') return value;
        return value.getFullYear() + '-' + pad(value.getMonth() + 1) + '-' + pad(value.getDate());
    }
    $scope.filters = { startDate: dateValue(new Date(now.getFullYear(), now.getMonth(), 1)), endDate: dateValue(new Date(now.getFullYear(), now.getMonth(), now.getDate())) };
    $scope.outlets = []; $scope.items = []; $scope.filteredItems = []; $scope.channelGroups = []; $scope.summary = {};
    $scope.searchText = ''; $scope.loading = false; $scope.dropdownOpen = false; $scope.allSelected = false;

    $scope.selectedOutletLabel = function() {
        var selected = $scope.outlets.filter(function(o) { return o.selected; });
        if (selected.length === $scope.outlets.length) return 'Semua outlet (' + selected.length + ')';
        if (!selected.length) return 'Pilih outlet';
        return selected.length + ' outlet dipilih';
    };
    $scope.selectedOutlets = function() { return $scope.outlets.filter(function(o) { return o.selected; }); };
    $scope.syncAll = function() { $scope.allSelected = $scope.outlets.length > 0 && $scope.outlets.every(function(o) { return o.selected; }); };
    $scope.toggleAll = function() { angular.forEach($scope.outlets, function(o) { o.selected = $scope.allSelected; }); };
    $scope.applyFilters = function() {
        var q = String($scope.searchText || '').toLowerCase();
        $scope.filteredItems = $scope.items.filter(function(item) { return !q || String(item.name).toLowerCase().indexOf(q) >= 0 || String(item.outlet_name).toLowerCase().indexOf(q) >= 0 || String(item.channel).toLowerCase().indexOf(q) >= 0; });
        var groups = {};
        $scope.filteredItems.forEach(function(item) {
            var key = String(item.channel || 'Lainnya');
            if (!groups[key]) groups[key] = { channel: key, items: [], total: 0, totalHpp: 0, net: 0 };
            groups[key].items.push(item); groups[key].totalHpp += Number(item.total_hpp || 0); groups[key].net += Number(item.net_after_commission || 0);
        });
        $scope.channelGroups = Object.keys(groups).map(function(key) {
            var group = groups[key]; group.hpp_percent = group.net > 0 ? (group.totalHpp / group.net) * 100 : 0; return group;
        }).sort(function(a, b) { return b.hpp_percent - a.hpp_percent; });
    };
    $scope.hppClass = function(value) { value = Number(value || 0); return value <= 40 ? 'oa-hpp-safe' : (value <= 45 ? 'oa-hpp-warning' : 'oa-hpp-danger'); };
    $scope.downloadExcelUrl = function() {
        var selected = $scope.outlets.filter(function(o) { return o.selected; }).map(function(o) { return o.id; });
        if (!selected.length) return '';
        var outletParam = selected.length === $scope.outlets.length ? 'all' : selected.join(',');
        var params = [
            'download=xlsx',
            'date_start=' + encodeURIComponent(dateValue($scope.filters.startDate)),
            'date_end=' + encodeURIComponent(dateValue($scope.filters.endDate)),
            'outlets=' + encodeURIComponent(outletParam)
        ];
        return 'php/get_operational_analysis.php?' + params.join('&');
    };
    $scope.load = function() {
        var selected = $scope.outlets.filter(function(o) { return o.selected; }).map(function(o) { return o.id; });
        if (!selected.length) { toaster.pop('warning', 'Outlet', 'Pilih minimal satu outlet.'); return; }
        $scope.loading = true;
        var outletParam = selected.length === $scope.outlets.length ? 'all' : selected.join(',');
        $http.get('php/get_operational_analysis.php', { params: { date_start: dateValue($scope.filters.startDate), date_end: dateValue($scope.filters.endDate), outlets: outletParam } }).then(function(response) {
            var data = response.data || {};
            if (!data.success) { toaster.pop('error', 'Operational Analysis', data.message || 'Gagal memuat data.'); return; }
            $scope.items = data.items || []; $scope.summary = data.summary || {}; $scope.applyFilters();
        }, function() { toaster.pop('error', 'Operational Analysis', 'Gagal memuat data.'); }).finally(function() { $scope.loading = false; });
    };
    $http.get('php/get_user.php').then(function(response) {
        var user = response.data;
        if (!user || !user.id) { $state.go('app.login'); return null; }
        return DataService.getOutlets(user);
    }).then(function(outlets) {
        if (!outlets) return;
        $scope.outlets = (outlets || []).map(function(o, index) {
            return angular.extend ? angular.extend({}, o, { selected: index === 0 })
                : Object.assign({}, o, { selected: index === 0 });
        });
        $scope.syncAll(); $scope.load();
    });
}]);
