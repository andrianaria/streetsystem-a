angular.module('RollRock')
    .controller('ManagementFeeController', ['$scope', '$http', '$state', 'toaster',
        function ($scope, $http, $state, toaster) {
            $scope.model = {
                outlet: '',
                period: new Date(),
                status: ''
            };
            $scope.outletList = [];
            $scope.records = [];
            $scope.loading = false;
            $scope.statusList = [
                { id: '', name: 'Semua' },
                { id: 'UNPAID', name: 'UNPAID' },
                { id: 'PAID', name: 'PAID' }
            ];
            $scope.dateOptions = {
                formatYear: 'yy',
                startingDay: 1,
                minMode: 'month',
                datepickerMode: "'month'"
            };

            function periodKey() {
                var m = $scope.model.period.getMonth() + 1;
                return $scope.model.period.getFullYear() + '-' + (m < 10 ? '0' + m : m);
            }

            $scope.openMonth = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $scope.datepicker = { opened: true };
            };

            $scope.reload = function () {
                $scope.loading = true;
                var url = 'php/management_fee_invoice.php?f=list'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet || '')
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&status=' + encodeURIComponent($scope.model.status || '');
                $http.get(url).success(function (data) {
                    $scope.loading = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal memuat invoice', data && data.message ? data.message : 'Data tidak dapat dimuat.');
                        return;
                    }
                    $scope.records = data.records || [];
                }).error(function (data, status) {
                    $scope.loading = false;
                    var message = data && data.message ? data.message : ('Data tidak dapat dimuat. Status: ' + status);
                    toaster.pop('error', 'Gagal memuat invoice', message);
                });
            };

            $scope.downloadInvoice = function (row) {
                if (!row || !row.id) return;
                window.location.href = 'php/download_management_fee_invoice.php?id=' + encodeURIComponent(row.id);
            };

            $scope.markPaid = function (row) {
                if (!row || !row.id) return;
                var ref = window.prompt('Paid reference (optional):', '');
                if (ref === null) return;
                if (!confirm('Mark invoice ' + row.invoice_no + ' sebagai PAID?')) return;
                row._saving = true;
                var url = 'php/management_fee_invoice.php?f=markPaid&id=' + encodeURIComponent(row.id)
                    + '&paid_ref=' + encodeURIComponent(ref || '');
                $http.get(url).success(function (data) {
                    row._saving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal mark paid', data && data.message ? data.message : 'Invoice tidak terupdate.');
                        return;
                    }
                    toaster.pop('success', 'Invoice PAID', 'Invoice management fee ditandai lunas.');
                    $scope.reload();
                }).error(function (data) {
                    row._saving = false;
                    toaster.pop('error', 'Gagal mark paid', data && data.message ? data.message : 'Invoice tidak terupdate.');
                });
            };

            $http.get('php/get_user.php').success(function (user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                if (String($scope.user.role_id) !== '1' && String($scope.user.role_id) !== '5') {
                    toaster.pop('error', 'Akses ditolak', 'Management Fee hanya untuk Super Admin / FinanceOps.');
                    return;
                }
                $http.get('php/get_outlet.php').success(function (data) {
                    $scope.outletList = data && data.records ? data.records : [];
                    $scope.reload();
                });
            });
        }]);
