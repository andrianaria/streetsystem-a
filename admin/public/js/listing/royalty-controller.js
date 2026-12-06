angular.module('RollRock')
    .controller('RoyaltyController', ['$scope', '$http', '$timeout', '$state', '$q',
        function ($scope, $http, $timeout, $state, $q) {

            $scope.model = {
                period: new Date(),
                invoiceType: 'ALL',
                managementOutlet: '',
                managementStatus: ''
            };
            $scope.rows = [];
            $scope.managementFeeRows = [];
            $scope.outletList = [];
            $scope.loading = false;
            $scope.totals = {
                gross_omzet: 0,
                pb1: 0,
                service_charge: 0,
                commission_fee: 0,
                nett_omzet: 0,
                royalty: 0,
                management_fee: 0
            };
            $scope.qcksearch = { query: "" };
            $scope.invoiceTypeList = [
                { id: 'ALL', name: 'Semua Tipe' },
                { id: 'ROYALTY', name: 'Royalty' }
            ];
            $scope.statusList = [
                { id: '', name: 'Semua Status' },
                { id: 'UNPAID', name: 'UNPAID' },
                { id: 'PAID', name: 'PAID' }
            ];

            $scope.dateOptions1 = {
                formatYear: 'yyyy',
                initDate: null,
                startingDay: 1,
                minMode: 'month',
                datepickerMode: 'month'
            };

            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = { 'openedModel': true };
                }, 50);
            };

            function getStrDate(month, year) {
                var mo = month + 1;
                if (mo < 10) mo = "0" + mo;
                return year + "-" + mo;
            }

            function formatOperatingLabel(openingDateStr) {
                if (!openingDateStr) return '-';
                var start = new Date(openingDateStr);
                if (isNaN(start.getTime())) return '-';
                var now = new Date();
                var days = Math.floor((now.getTime() - start.getTime()) / (1000 * 60 * 60 * 24));
                if (days < 0) days = 0;

                var years = Math.floor(days / 365);
                var remDays = days % 365;
                var months = Math.floor(remDays / 30);
                var d = remDays % 30;

                var parts = [];
                if (years > 0) parts.push(years + 'y');
                if (months > 0) parts.push(months + 'mo');
                if (years === 0 && months === 0) parts.push(d + 'd');
                else if (d > 0 && parts.length < 3) parts.push(d + 'd');
                return parts.join(' ');
            }

            $scope.quickSearch = function (row) {
                var q = ($scope.qcksearch && $scope.qcksearch.query) ? $scope.qcksearch.query.toLowerCase() : "";
                if (!q) return true;
                var text = (row.outlet_name || '') + ' ' + (row.outlet_id || '');
                return text.toLowerCase().indexOf(q) !== -1;
            };

            function computeTotals() {
                var t = {
                    gross_omzet: 0,
                    pb1: 0,
                    service_charge: 0,
                    commission_fee: 0,
                    nett_omzet: 0,
                    royalty: 0,
                    management_fee: 0
                };
                angular.forEach($scope.rows, function (r) {
                    t.gross_omzet += Number(r.gross_omzet || 0);
                    t.pb1 += Number(r.pb1 || 0);
                    t.service_charge += Number(r.service_charge || 0);
                    t.commission_fee += Number(r.commission_fee || 0);
                    t.nett_omzet += Number(r.nett_omzet || 0);
                    t.royalty += Number(r.royalty_final || 0);
                });
                angular.forEach($scope.managementFeeRows, function (r) {
                    t.management_fee += Number(r.amount || 0);
                });
                $scope.totals = t;
            }

            $scope.recalcRow = function(row) {
                if(!row) return;
                var base = Number(row.royalty || 0);
                row.royalty_final = row.discount50 ? (base * 0.5) : base;
                computeTotals();
            };

            function periodKey() {
                return getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
            }

            $scope.reload = function () {
                if ($scope.model.invoiceType === 'ALL') {
                    $scope.reloadAll();
                    return;
                }
                if ($scope.model.invoiceType === 'MANAGEMENT_FEE') {
                    $scope.reloadManagementFee();
                    return;
                }
                $scope.reloadRoyalty();
            };

            $scope.changeInvoiceType = function () {
                if ($scope.model.invoiceType === 'MANAGEMENT_FEE' && !$scope.canManageManagementFee()) {
                    $scope.model.invoiceType = 'ROYALTY';
                }
                $scope.reload();
            };

            $scope.canManageManagementFee = function () {
                return $scope.user && (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5');
            };

            function normalizeRoyaltyRows(data) {
                var rows = (data && data.records) ? data.records : [];
                angular.forEach(rows, function(r){
                    r._posLoading = false;
                    r._posResult = null;
                    if (r.invoice_discount50 != null && r.invoice_discount50 !== '') {
                        r.discount50 = (r.invoice_discount50 == 1);
                    } else {
                        r.discount50 = (r.discount_default == 1);
                    }
                    r.royalty_final = r.discount50 ? (Number(r.royalty || 0) * 0.5) : Number(r.royalty || 0);
                    r.operating_label = formatOperatingLabel(r.opening_date);
                });
                return rows;
            }

            $scope.reloadAll = function () {
                var strDate = periodKey();
                $scope.loading = true;
                var requests = [
                    $http.get("php/get_reportdata.php?f=getRoyaltyReport&date=" + strDate)
                ];
                if ($scope.canManageManagementFee()) {
                    requests.push($http.get('php/management_fee_invoice.php?f=list'
                        + '&outlet=' + encodeURIComponent($scope.model.managementOutlet || '')
                        + '&period=' + encodeURIComponent(strDate)
                        + '&status=' + encodeURIComponent($scope.model.managementStatus || '')));
                }
                $q.all(requests).then(function (results) {
                    $scope.loading = false;
                    $scope.rows = normalizeRoyaltyRows(results[0].data || {});
                    if ($scope.canManageManagementFee() && results[1]) {
                        var data = results[1].data || {};
                        $scope.managementFeeRows = (data.success == 1 && data.records) ? data.records : [];
                    } else {
                        $scope.managementFeeRows = [];
                    }
                    computeTotals();
                }, function () {
                    $scope.loading = false;
                    $scope.rows = [];
                    $scope.managementFeeRows = [];
                    computeTotals();
                });
            };

            $scope.reloadRoyalty = function () {
                var strDate = getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
                var url = "php/get_reportdata.php?f=getRoyaltyReport&date=" + strDate;
                $scope.loading = true;
                $http.get(url).success(function (data) {
                    $scope.loading = false;
                    $scope.rows = normalizeRoyaltyRows(data);
                    computeTotals();
                }).error(function () {
                    $scope.loading = false;
                    $scope.rows = [];
                    computeTotals();
                });
            };

            $scope.reloadManagementFee = function () {
                if (!$scope.canManageManagementFee()) {
                    $scope.managementFeeRows = [];
                    computeTotals();
                    return;
                }
                $scope.loading = true;
                var url = 'php/management_fee_invoice.php?f=list'
                    + '&outlet=' + encodeURIComponent($scope.model.managementOutlet || '')
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&status=' + encodeURIComponent($scope.model.managementStatus || '');
                $http.get(url).success(function (data) {
                    $scope.loading = false;
                    $scope.managementFeeRows = (data && data.success == 1 && data.records) ? data.records : [];
                    computeTotals();
                }).error(function () {
                    $scope.loading = false;
                    $scope.managementFeeRows = [];
                    computeTotals();
                });
            };

            $scope.tarikPosMonth = function(row) {
                if(!row || !row.outlet_id) return;
                var strMonth = getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
                if(!confirm("Tarik data POS 1 bulan untuk outlet: " + row.outlet_name + " (" + strMonth + ")?\\nINCOME (OMZET) dan fee auto calculated pada bulan ini akan di-replace per hari.")) {
                    return;
                }
                row._posLoading = true;
                row._posResult = null;
                var url = 'php/tarik_data_month.php?outlet=' + encodeURIComponent(row.outlet_id) +
                    '&month=' + encodeURIComponent(strMonth);
                $http.get(url).success(function(data){
                    row._posLoading = false;
                    row._posResult = data;
                    // refresh royalty numbers after sync
                    $scope.reload();
                }).error(function(){
                    row._posLoading = false;
                    row._posResult = {success:0};
                });
            };

            $scope.markPaid = function(row) {
                if(!row || !row.outlet_id) return;
                var strMonth = getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
                var ref = window.prompt("Paid reference (optional):", "");
                if(ref === null) return;
                if(!confirm("Mark as PAID for " + row.outlet_name + " (" + strMonth + ")?")) return;
                var url = 'php/royalty_invoice.php?f=markPaid&outlet=' + encodeURIComponent(row.outlet_id) +
                    '&month=' + encodeURIComponent(strMonth) +
                    '&discount50=' + (row.discount50 ? '1' : '0') +
                    '&paid_ref=' + encodeURIComponent(ref || '');
                $http.get(url).success(function(res) {
                    if(res && res.success == 1) {
                        $scope.reload();
                    }
                }).error(function(err) {
                    console.error(err);
                });
            };

            $scope.downloadInvoice = function(row) {
                if(!row || !row.outlet_id) return;
                var strMonth = getStrDate($scope.model.period.getMonth(), $scope.model.period.getFullYear());
                var url = 'php/download_royalty_invoice.php?outlet=' + encodeURIComponent(row.outlet_id) +
                    '&month=' + encodeURIComponent(strMonth) +
                    '&discount50=' + (row.discount50 ? '1' : '0');
                window.location.href = url;
            };

            $scope.downloadManagementFeeInvoice = function(row) {
                if (!row || !row.id) return;
                window.location.href = 'php/download_management_fee_invoice.php?id=' + encodeURIComponent(row.id);
            };

            $scope.markManagementFeePaid = function(row) {
                if (!row || !row.id) return;
                var ref = window.prompt('Paid reference (optional):', '');
                if (ref === null) return;
                if (!confirm('Mark invoice ' + row.invoice_no + ' sebagai PAID?')) return;
                row._saving = true;
                var url = 'php/management_fee_invoice.php?f=markPaid&id=' + encodeURIComponent(row.id)
                    + '&paid_ref=' + encodeURIComponent(ref || '');
                $http.get(url).success(function (data) {
                    row._saving = false;
                    if (data && data.success == 1) {
                        $scope.reloadManagementFee();
                    }
                }).error(function () {
                    row._saving = false;
                });
            };

            // Auth guard similar to other controllers
            $http.get('php/get_user.php').success(function (user) {
                $scope.user = user;
                if ($scope.user == null || $scope.user.id == null) {
                    $state.go('app.login');
                    return;
                }
                if ($scope.canManageManagementFee()) {
                    $scope.invoiceTypeList.push({ id: 'MANAGEMENT_FEE', name: 'Management Fee' });
                    if ($state.current && $state.current.name === 'app.managementfee') {
                        $scope.model.invoiceType = 'MANAGEMENT_FEE';
                    }
                } else {
                    $scope.model.invoiceType = 'ROYALTY';
                }
                $http.get('php/get_outlet.php').success(function (data) {
                    $scope.outletList = data && data.records ? data.records : [];
                });
                $scope.reload();
            });
        }]);
