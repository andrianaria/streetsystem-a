angular.module('RollRock')
    .controller('CategoryController', ['$scope', '$http', 'toaster', '$state',
        function ($scope, $http, toaster, $state) {
            $scope.rows = [];
            $scope.payments = [];
            $scope.filters = {
                search: '',
                showInactive: false
            };

            function toBoolean(value, defaultValue) {
                if (value == null || value === '') return defaultValue;
                if (value === true || value === 1) return true;
                var normalized = String(value).toLowerCase();
                return normalized === '1' || normalized === 'true';
            }

            function loadPayments() {
                $http.get('php/get_reportdata.php?f=readPayment').success(function (data) {
                    $scope.payments = (data && data.records) ? data.records : [];
                });
            }

            $scope.reload = function () {
                $http.get('php/get_reportdata.php?f=getCategoryList').success(function (data) {
                    $scope.rows = (data && data.records) ? data.records : [];
                    // Normalize
                    angular.forEach($scope.rows, function (r) {
                        r.payment_id = parseInt(r.payment_id || 0, 10);
                        r.is_fee = toBoolean(r.is_fee, false);
                        r.is_active = toBoolean(r.is_active, true);
                        r.include_in_profit = toBoolean(r.include_in_profit, true);
                        r.usage_count = parseInt(r.usage_count || 0, 10);
                        r.fee_usage_count = parseInt(r.fee_usage_count || 0, 10);
                        if (!r.type) r.type = 'EXPENSE';
                    });
                });
            };

            $scope.addRow = function () {
                $scope.rows.unshift({
                    category_id: null,
                    category_name: '',
                    type: 'EXPENSE',
                    outlet_id: 0,
                    payment_id: 0,
                    is_fee: false,
                    is_active: true,
                    include_in_profit: true,
                    usage_count: 0,
                    fee_usage_count: 0,
                    remarks: ''
                });
            };

            $scope.saveRow = function (row, options) {
                options = options || {};
                if (!row || !row.category_name) {
                    toaster.pop('error', 'Error', 'Nama category wajib diisi.');
                    if (options.onError) options.onError();
                    return;
                }
                var payloadRow = angular.copy(row);
                payloadRow.payment_id = parseInt(row.payment_id || 0, 10);
                payloadRow.is_fee = row.is_fee ? 1 : 0;
                payloadRow.is_active = row.is_active ? 1 : 0;
                payloadRow.include_in_profit = row.include_in_profit ? 1 : 0;
                row._saving = true;
                var payload = { row: payloadRow };
                var f = row.category_id ? 'updateCategory' : 'createCategory';
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=' + f,
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: payload
                }).success(function (res) {
                    row._saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', options.successMessage || 'Category tersimpan.');
                        $scope.reload();
                    } else {
                        if (options.onError) options.onError();
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal simpan.');
                    }
                }).error(function () {
                    row._saving = false;
                    if (options.onError) options.onError();
                    toaster.pop('error', 'Error', 'Gagal simpan.');
                });
            };

            $scope.deleteRow = function (row) {
                if (!row || !row.category_id) return;
                if ((parseInt(row.usage_count || 0, 10) + parseInt(row.fee_usage_count || 0, 10)) > 0) {
                    toaster.pop('warning', 'Tidak bisa dihapus', 'Category sudah dipakai transaksi atau fee. Jadikan inactive saja.');
                    return;
                }
                if (!confirm('Hapus category ini?')) return;
                row._saving = true;
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=deleteCategory',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: { category_id: row.category_id }
                }).success(function (res) {
                    row._saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', 'Category terhapus.');
                        $scope.reload();
                    } else {
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal hapus.');
                    }
                }).error(function () {
                    row._saving = false;
                    toaster.pop('error', 'Error', 'Gagal hapus.');
                });
            };

            $scope.toggleFee = function (row, previousValue) {
                if (!row || !row.category_id || row._saving) return;
                $scope.saveRow(row, {
                    successMessage: 'Status fee category berhasil ' + (row.is_fee ? 'diaktifkan.' : 'dinonaktifkan.'),
                    onError: function () {
                        row.is_fee = previousValue;
                    }
                });
            };

            $scope.toggleActive = function (row, previousValue) {
                if (!row || !row.category_id || row._saving) return;
                $scope.saveRow(row, {
                    successMessage: 'Status category berhasil ' + (row.is_active ? 'diaktifkan.' : 'dinonaktifkan.'),
                    onError: function () {
                        row.is_active = previousValue;
                    }
                });
            };

            $scope.toggleIncludeInProfit = function (row, previousValue) {
                if (!row || !row.category_id || row._saving) return;
                $scope.saveRow(row, {
                    successMessage: row.include_in_profit ? 'Category masuk ke laporan profit.' : 'Category hanya mengurangi cash flow.',
                    onError: function () {
                        row.include_in_profit = previousValue;
                    }
                });
            };

            $scope.filteredRows = function () {
                var search = String($scope.filters.search || '').toLowerCase();
                return ($scope.rows || []).filter(function (row) {
                    var isActive = row.is_active === true;
                    if (!$scope.filters.showInactive && !isActive) return false;
                    if (!search) return true;

                    var haystacks = [
                        row.category_name,
                        row.type,
                        row.remarks,
                        row.category_id
                    ];
                    return haystacks.some(function (value) {
                        return String(value || '').toLowerCase().indexOf(search) !== -1;
                    });
                });
            };

            // init
            loadPayments();
            $scope.reload();
        }]);
