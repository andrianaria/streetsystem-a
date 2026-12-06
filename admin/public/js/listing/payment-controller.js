angular.module('RollRock')
    .controller('PaymentController', ['$scope', '$http', 'toaster', '$state',
        function ($scope, $http, toaster, $state) {
            $scope.paymentRows = [];
            $scope.feeRows = [];
            $scope.outlets = [];
            $scope.payments = [];
            $scope.categories = [];
            $scope.filters = {
                paymentSearch: '',
                feeSearch: '',
                outletId: null,
                showInactiveOutlet: false
            };
            $scope.bulkFee = {
                visible: false,
                payment_id: 0,
                category_id: 0,
                percentage: 0,
                tax: 0,
                outletSearch: '',
                outlet_ids: {},
                saving: false
            };
            $scope.blankPayment = {
                payment_id: null,
                payment_name: '',
                remarks: '',
                voucher: false,
                active: true
            };
            $scope.taxOptions = [
                { id: 0, name: 'Normal (% x payment)' },
                { id: 1, name: 'Tax included (/110 x %)' },
                { id: 2, name: 'Tax + SC included (/110 x (%+10))' }
            ];

            function requireAdmin() {
                $http.get('php/get_user.php').success(function (user) {
                    $scope.user = user;
                    if ($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                        return;
                    }
                    if ($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                        $state.go('app.login');
                        return;
                    }
                    loadAll();
                });
            }

            function loadAll() {
                loadOutlets();
                loadPayments();
                loadCategories();
            }

            function toBoolean(value, defaultValue) {
                if (value == null || value === '') return defaultValue;
                if (value === true || value === 1) return true;
                var normalized = String(value).toLowerCase();
                return normalized === '1' || normalized === 'true';
            }

            function loadOutlets() {
                $http.get('php/get_outletlist.php?f=readOutlet').success(function (data) {
                    $scope.outlets = (data && data.records) ? data.records : [];
                    if (!$scope.filters.outletId) {
                        var firstActive = null;
                        angular.forEach($scope.outlets, function (outlet) {
                            if (!firstActive && String(outlet.status || '').toUpperCase() === 'ACTIVE') {
                                firstActive = outlet.id;
                            }
                        });
                        $scope.filters.outletId = firstActive || ($scope.outlets[0] ? $scope.outlets[0].id : null);
                    }
                    $scope.loadFeeRows();
                });
            }

            function loadPayments() {
                $http.get('php/get_reportdata.php?f=getPaymentAdminList').success(function (data) {
                    $scope.paymentRows = (data && data.records) ? data.records : [];
                    angular.forEach($scope.paymentRows, function (row) {
                        row.voucher = toBoolean(row.voucher, false);
                        row.active = toBoolean(row.active, true);
                    });
                    $scope.payments = angular.copy($scope.paymentRows);
                });
            }

            function loadCategories() {
                $http.get('php/get_reportdata.php?f=getCategoryList').success(function (data) {
                    var rows = (data && data.records) ? data.records : [];
                    $scope.categories = rows.filter(function (row) {
                        var isActive = (row.is_active == null || row.is_active === '') ? 1 : parseInt(row.is_active, 10);
                        return String(row.type || '').toUpperCase() === 'EXPENSE' && isActive === 1;
                    });
                });
            }

            $scope.loadFeeRows = function () {
                if (!$scope.filters.outletId) {
                    $scope.feeRows = [];
                    return;
                }
                $http.get('php/get_reportdata.php?f=getFeeSetupList&outletId=' + $scope.filters.outletId).success(function (data) {
                    $scope.feeRows = (data && data.records) ? data.records : [];
                    angular.forEach($scope.feeRows, function (row) {
                        row.payment_id = parseInt(row.payment_id || 0, 10);
                        row.category_id = parseInt(row.category_id || 0, 10);
                        row.outlet_id = parseInt(row.outlet_id || $scope.filters.outletId || 0, 10);
                        row.tax = parseInt(row.tax || 0, 10);
                        row.percentage = parseFloat(row.percentage || 0);
                    });
                });
            };

            $scope.addPaymentRow = function () {
                $scope.paymentRows.unshift(angular.copy($scope.blankPayment));
            };

            $scope.savePaymentRow = function (row, options) {
                options = options || {};
                if (!row || !row.payment_name) {
                    toaster.pop('error', 'Error', 'Nama payment wajib diisi.');
                    if (options.onError) options.onError();
                    return;
                }
                var payload = angular.copy(row);
                payload.voucher = row.voucher ? 1 : 0;
                payload.active = row.active ? 1 : 0;
                row._saving = true;
                var endpoint = row.payment_id ? 'updatePaymentAdmin' : 'createPaymentAdmin';
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=' + endpoint,
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: { row: payload }
                }).success(function (res) {
                    row._saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', options.successMessage || 'Payment tersimpan.');
                        loadPayments();
                    } else {
                        if (options.onError) options.onError();
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal simpan payment.');
                    }
                }).error(function () {
                    row._saving = false;
                    if (options.onError) options.onError();
                    toaster.pop('error', 'Error', 'Gagal simpan payment.');
                });
            };

            $scope.savePaymentStatus = function (row, previousStatus) {
                if (!row || !row.payment_id || row._saving) return;
                var statusLabel = row.active ? 'diaktifkan' : 'dinonaktifkan';
                $scope.savePaymentRow(row, {
                    successMessage: 'Status payment berhasil ' + statusLabel + '.',
                    onError: function () {
                        row.active = previousStatus;
                    }
                });
            };

            $scope.addFeeRow = function () {
                if (!$scope.filters.outletId) {
                    toaster.pop('warning', 'Pilih outlet', 'Pilih outlet dulu sebelum menambah fee.');
                    return;
                }
                $scope.feeRows.unshift({
                    fee_id: null,
                    outlet_id: parseInt($scope.filters.outletId, 10),
                    payment_id: 0,
                    category_id: 0,
                    percentage: 0,
                    tax: 0
                });
            };

            $scope.openBulkFee = function () {
                $scope.bulkFee.visible = true;
                $scope.bulkFee.outlet_ids = {};
            };

            $scope.closeBulkFee = function () {
                $scope.bulkFee.visible = false;
            };

            $scope.bulkOutletOptions = function () {
                var search = String($scope.bulkFee.outletSearch || '').toLowerCase();
                return ($scope.outlets || []).filter(function (outlet) {
                    if (!$scope.filters.showInactiveOutlet && String(outlet.status || '').toUpperCase() !== 'ACTIVE') return false;
                    return !search || String(outlet.name || '').toLowerCase().indexOf(search) !== -1;
                });
            };

            $scope.setAllBulkOutlets = function (selected) {
                angular.forEach($scope.bulkOutletOptions(), function (outlet) {
                    $scope.bulkFee.outlet_ids[outlet.id] = selected;
                });
            };

            $scope.selectedBulkOutletCount = function () {
                var count = 0;
                angular.forEach($scope.bulkFee.outlet_ids, function (selected) {
                    if (selected) count++;
                });
                return count;
            };

            $scope.saveBulkFee = function () {
                var outletIds = [];
                angular.forEach($scope.bulkFee.outlet_ids, function (selected, outletId) {
                    if (selected) outletIds.push(parseInt(outletId, 10));
                });
                var row = {
                    payment_id: parseInt($scope.bulkFee.payment_id || 0, 10),
                    category_id: parseInt($scope.bulkFee.category_id || 0, 10),
                    percentage: parseFloat($scope.bulkFee.percentage || 0),
                    tax: parseInt($scope.bulkFee.tax || 0, 10)
                };

                if (!row.payment_id || !row.category_id || outletIds.length === 0) {
                    toaster.pop('error', 'Data belum lengkap', 'Payment, kategori fee, dan minimal satu outlet wajib dipilih.');
                    return;
                }

                $scope.bulkFee.saving = true;
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=bulkUpsertFeeSetup',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: { row: row, outlet_ids: outletIds }
                }).success(function (res) {
                    $scope.bulkFee.saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Fee mapping tersimpan', (res.inserted || 0) + ' ditambahkan, ' + (res.updated || 0) + ' diperbarui.');
                        $scope.bulkFee.visible = false;
                        $scope.loadFeeRows();
                    } else {
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal simpan fee mapping bulk.');
                    }
                }).error(function () {
                    $scope.bulkFee.saving = false;
                    toaster.pop('error', 'Error', 'Gagal simpan fee mapping bulk.');
                });
            };

            $scope.saveFeeRow = function (row) {
                if (!row) return;
                row.outlet_id = parseInt(row.outlet_id || $scope.filters.outletId || 0, 10);
                row.payment_id = parseInt(row.payment_id || 0, 10);
                row.category_id = parseInt(row.category_id || 0, 10);
                row.tax = parseInt(row.tax || 0, 10);
                row.percentage = parseFloat(row.percentage || 0);

                if (!row.outlet_id || !row.payment_id || !row.category_id) {
                    toaster.pop('error', 'Error', 'Outlet, payment, dan kategori fee wajib diisi.');
                    return;
                }

                row._saving = true;
                var endpoint = row.fee_id ? 'updateFeeSetup' : 'createFeeSetup';
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=' + endpoint,
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: { row: row }
                }).success(function (res) {
                    row._saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', 'Fee outlet tersimpan.');
                        $scope.loadFeeRows();
                    } else {
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal simpan fee outlet.');
                    }
                }).error(function () {
                    row._saving = false;
                    toaster.pop('error', 'Error', 'Gagal simpan fee outlet.');
                });
            };

            $scope.deleteFeeRow = function (row) {
                if (!row || !row.fee_id) return;
                if (!confirm('Hapus mapping fee ini?')) return;
                row._saving = true;
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=deleteFeeSetup',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: { fee_id: row.fee_id }
                }).success(function (res) {
                    row._saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', 'Fee outlet terhapus.');
                        $scope.loadFeeRows();
                    } else {
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Gagal hapus fee outlet.');
                    }
                }).error(function () {
                    row._saving = false;
                    toaster.pop('error', 'Error', 'Gagal hapus fee outlet.');
                });
            };

            $scope.filteredPayments = function () {
                var search = String($scope.filters.paymentSearch || '').toLowerCase();
                return ($scope.paymentRows || []).filter(function (row) {
                    if (!search) return true;
                    return String(row.payment_name || '').toLowerCase().indexOf(search) !== -1 ||
                        String(row.remarks || '').toLowerCase().indexOf(search) !== -1;
                });
            };

            $scope.filteredFeeRows = function () {
                var search = String($scope.filters.feeSearch || '').toLowerCase();
                return ($scope.feeRows || []).filter(function (row) {
                    if (!search) return true;
                    return String(row.payment_name || '').toLowerCase().indexOf(search) !== -1 ||
                        String(row.category_name || '').toLowerCase().indexOf(search) !== -1 ||
                        String(row.percentage || '').toLowerCase().indexOf(search) !== -1;
                });
            };

            $scope.outletOptions = function () {
                return ($scope.outlets || []).filter(function (outlet) {
                    if ($scope.filters.showInactiveOutlet) return true;
                    return String(outlet.status || '').toUpperCase() === 'ACTIVE';
                });
            };

            requireAdmin();
        }]);
