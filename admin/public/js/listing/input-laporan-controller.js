angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .directive('dailyReportDateInput', ['$window', function($window) {
        return {
            require: 'ngModel',
            priority: 1,
            link: function(scope, element, attrs, model) {
                // The legacy datepicker does not parse its dd-MM-yyyy display format.
                model.$parsers.unshift(function(value) {
                    if (typeof value !== 'string' || !value) return value;
                    var parts = /^(\d{2})-(\d{2})-(\d{4})$/.exec(value);
                    var date = parts && $window.RollRockReportUtils.parseYMD(parts[3] + '-' + parts[2] + '-' + parts[1]);
                    return date || 'Invalid Date';
                });
            }
        };
    }])
    .controller('InputLaporanController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', '$filter',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, $filter) {

            $scope.suppliers = [];
            $scope.disableForm = false;
            $scope.fillLaporan = 0;
            $scope.reportMode = 'original';
            $scope.reportVisibleCount = 50;
            $scope.expenseVisibleCount = 20;
            $scope.paymentList = [];
            $scope.categoryList = [];
            $scope.somechanges = false;
            $scope.outletList = [];
            $scope.reportLoading = true;
            $scope.reportSaving = false;
            $scope.reportLoadError = '';
            var selectionStorageKey = 'RollRock.page-selection.app.laporanharian';
            var loadVersion = 0;
            $scope.managementFee = {
                percentage: 0,
                basis: 0,
                amount: 0,
                saving: false
            };
            $scope.dateOptions = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1,
            };
            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();

                $timeout(function () {
                    $scope.datepicker = {'openedModel': true};
                }, 50)
            };

            $scope.cashcount = {
                hundredthousand:0,
                fiftythousand :0,
                twentythousand:0,
                tenthousand:0,
                fivethousand:0,
                twothousand:0,
                onethousand:0,
                onethousandcoin:0,
                fivehundred:0,
                twohundred:0,
                onehundred:0
            }

            $scope.summary = {};
            $scope.total_cash = 0;
            $scope.total_cashcount = 0;
            $scope.fee_total = 0;
            $scope.nett_omset = 0;
            $scope.profit_today = 0;
            $scope.model = {
                outlet: null,
                period: defaultReportDate(),
                cash_taken : 0,
                taken_by : "",
                cash_put : 0,
                put_by : ""
            };

            activate();

            function defaultReportDate() {
                var date = new Date();
                if (date.getHours() < 7) date.setDate(date.getDate() - 1);
                date.setHours(0, 0, 0, 0);
                return date;
            }

            function selectedReportDate() {
                return formatDateYMD($scope.model.period);
            }

            function hasExpenseValue(row) {
                return row && String(row.ref_no || '').trim() !== '' && Number(row.amount || 0) !== 0;
            }

            function restoreSelection() {
                var saved = {};
                try {
                    saved = JSON.parse($window.localStorage.getItem(selectionStorageKey)) || {};
                } catch (error) {}
                var savedOutlet = $scope.outletList.find(function(outlet) {
                    return outlet.id === Number(saved.outlet);
                });
                $scope.model.outlet = (savedOutlet || $scope.outletList[0]).id;
                $scope.model.period = $window.RollRockReportUtils.parseYMD(saved.period) || defaultReportDate();
            }

            function rememberSelection(outlet, date) {
                try {
                    $window.localStorage.setItem(selectionStorageKey, JSON.stringify({ outlet: outlet, period: date }));
                } catch (error) {}
            }

            function activate() {
                $http.get('php/get_user.php').success(function(user){
                    $scope.user = user;
                    if (!user || user.id == null) {
                        $state.go('app.login');
                        return;
                    }

                    $http.get('php/get_outlet.php').success(function(data) {
                        var allowedIds = String(user.outlet_id || '').split(',').map(Number);
                        var canAccessAll = ['1', '4', '5'].indexOf(String(user.role_id)) !== -1;
                        var records = data && Array.isArray(data.records) ? data.records : [];
                        $scope.outletList = records.map(function(row) {
                            return {
                                id: Number(row.id),
                                name: String(row.name || row.outlet_name || '').trim()
                            };
                        }).filter(function(outlet) {
                            return outlet.id > 0 && outlet.name && (canAccessAll || allowedIds.indexOf(outlet.id) !== -1);
                        });
                        if (!$scope.outletList.length) {
                            $scope.reportLoading = false;
                            $scope.reportLoadError = 'Tidak ada outlet yang tersedia untuk akun ini.';
                            return;
                        }
                        restoreSelection();
                        $scope.changeOutlet();
                    }).error(function() {
                        $scope.reportLoading = false;
                        $scope.reportLoadError = 'Daftar outlet gagal dimuat. Muat ulang halaman untuk mencoba lagi.';
                    });
                }).error(function() {
                    $scope.reportLoading = false;
                    $scope.reportLoadError = 'Data akun gagal dimuat. Muat ulang halaman untuk mencoba lagi.';
                });
            }

            function moveReportDate(days) {
                var current = $scope.model.period || defaultReportDate();
                var next = new Date(current.getTime());
                next.setDate(next.getDate() + days);
                $scope.model.period = next;
                $scope.changeOutlet();
            }

            $scope.prev = function() { moveReportDate(-1); };
            $scope.next = function() { moveReportDate(1); };
            $scope.changeDate = function() {
                $scope.changeOutlet();
            };

            $scope.checkChange = function(row, field) {
                if(field != null || field != "") {
                    $scope.somechanges = true;
                   // $scope.accumulate();
                }
            }

            $scope.changeReportMode = function(mode) {
                $scope.reportMode = mode === 'adjusted' ? 'adjusted' : 'original';
                $scope.somechanges = false;
                $scope.changeOutlet();
            }

            function isAdjustedMode() {
                return $scope.reportMode === 'adjusted';
            }

            $scope.isSuperAdmin = function() {
                return $scope.user && (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5');
            };

            $scope.canAccessAdjustedReport = function() {
                return $scope.user && (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5');
            };

            $scope.canManageManagementFee = function() {
                return $scope.canAccessAdjustedReport();
            };

            function adjustedUrl(action) {
                return 'php/get_reportdata.php?f=' + action
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&user=' + encodeURIComponent($scope.user ? $scope.user.id : '')
                    + '&mode=adjusted';
            }

            function adjustedUrlWithDate(action) {
                return adjustedUrl(action)
                    + '&date=' + encodeURIComponent(selectedReportDate());
            }

            $scope.expenseProofSelected = function(row, file) {
                if (!file) {
                    row._proofFile = null;
                    return;
                }

                var maxPdfSize = 15 * 1024 * 1024;
                if ((file.type || '').toLowerCase() === 'application/pdf' && file.size > maxPdfSize) {
                    row._proofFile = null;
                    toaster.pop('error', 'File terlalu besar', 'Ukuran PDF maksimal 15 MB.');
                    return;
                }

                // Keep the original file in the browser. The server validates and
                // compresses image proofs during save, avoiding browser canvas hangs.
                row._proofFile = file;
                row.proof_original_name = file.name || '';
                row._proofProcessing = false;
                $scope.somechanges = true;
            };

            $scope.clearExpenseProof = function(row) {
                row._proofFile = null;
                row.proof_file_path = '';
                row.proof_url = '';
                row.proof_original_name = '';
                row.proof_mime_type = '';
                row.proof_file_size = 0;
                $scope.somechanges = true;
            };

            $scope.checkSpoil = function(row, index) {
                var spoilData = $filter('filter')($scope.spoilList, {ingredient_id:row.ingredient_id})[0];
                if (!spoilData || !spoilData.fraction || !spoilData.price) {
                    row.spoil_cost = 0;
                    $scope.somechanges = true;
                    return;
                }
                var cost = (spoilData.price / spoilData.fraction)* row.measurement;
                row.spoil_cost = cost;
                $scope.somechanges = true;
            }

            $scope.markStockChanged = function(row) {
                row._stockEdited = true;
                $scope.stockChanged = true;
                $scope.somechanges = true;
            };

            $scope.checkStock = function(row) {
                var fraction = Number(row.fraction);
                row.stock_cost = fraction > 0 ? (Number(row.price) || 0) / fraction * (Number(row.measurement) || 0) : 0;
                $scope.markStockChanged(row);
            };

            $scope.accumulate = function() {
                $scope.summary = {};
                $scope.sumExpense = {};
                $scope.summaryFee = {};
                $scope.fees = [];
                $scope.total_cash = 0;
                $scope.income = 0;
                $scope.gross_omzet = 0;
                $scope.discount = 0;
                $scope.tax = 0;
                $scope.sc = 0;
                $scope.cash_expense = 0;
                $scope.profit_today = 0;
                $scope.debit =0;
                $scope.fee_total = 0;
                $scope.nett_omset = 0;
                angular.forEach($scope.report, function(item) {
                    if (isAdjustedMode() && parseInt(item.exclude_from_cashflow_profit || 0, 10) === 1) {
                        return;
                    }
                    var val = 0;
                    if( $scope.summary[item.payment_id]) {
                        val =  parseFloat($scope.summary[item.payment_id]);
                    }
                    $scope.summary[item.payment_id.toString()] = val + parseFloat(item.amount);
                    if(item.type == 'INCOME') {
                        var grossAmount = parseFloat(item.sub_amount) || 0;
                        var taxAmount = parseFloat(item.tax) || 0;
                        var serviceChargeAmount = parseFloat(item.service_charge) || 0;
                        var paidAmount = parseFloat(item.amount) || 0;
                        if (grossAmount <= 0 && paidAmount > 0) {
                            grossAmount = Math.max(paidAmount - taxAmount - serviceChargeAmount, 0);
                        }
                        var discountAmount = parseFloat(item.discount);
                        if (isNaN(discountAmount)) {
                            discountAmount = Math.max(grossAmount + taxAmount + serviceChargeAmount - paidAmount, 0);
                        }
                        $scope.tax += taxAmount;
                        $scope.sc += serviceChargeAmount;
                        $scope.gross_omzet += grossAmount + taxAmount + serviceChargeAmount;
                        $scope.discount += discountAmount;
                        $scope.income += paidAmount;

                        if (item.payment_id !=1) {
                            $scope.debit  += parseFloat(item.amount);
                        }
                    }
                })

                angular.forEach($scope.paymentList, function(payment) {
                    if($scope.feeList.length > 0) {
                        angular.forEach($scope.feeList, function (item) {
                            if(item.payment_id == payment.id) {
                                var percentage = item.percentage;
                                var tax = item.tax;
                                var category_id = item.category_id;
                                var percentageVal;
                                var fee = $scope.summary[payment.id] ? $scope.summary[payment.id] : 0;
                                //tax deducted
                                if (tax == 1) {
                                    percentageVal = ((fee / 110) * percentage);
                                }
                                //tax included
                                else if(tax == 2) {
                                    percentageVal = ((fee / 110) * (percentage+10));
                                }
                                // no tax
                                else {
                                    percentageVal = (fee * percentage) / 100;
                                }
                                var data = {
                                    ref_no: item.name + " - " + selectedReportDate(),
                                    category_id: category_id,
                                    payment_id: payment.id,
                                    sub_amount:0,
                                    tax: 0,
                                    service_charge: 0,
                                    amount: percentageVal,
                                    remarks: "fee auto calculated",
                                    type: "EXPENSE",
                                    unpaid: 0
                                }
                                $scope.fees.push(data);
                                $scope.summaryFee[category_id.toString()] = parseFloat(percentageVal);
                                $scope.fee_total += parseFloat(percentageVal);
                            }
                        });
                    }
                });

                angular.forEach($scope.expense, function(item) {
                        if (!isAdjustedMode() && !hasExpenseValue(item)) return;
                        if (isAdjustedMode() && parseInt(item.exclude_from_cashflow_profit || 0, 10) === 1) {
                            return;
                        }
                        var val = 0;
                        if( $scope.sumExpense[item.category_id]) {
                            val =  parseFloat($scope.sumExpense[item.category_id]);
                        }
                        $scope.sumExpense[item.category_id.toString()] = val + parseFloat(item.amount);
                        $scope.cash_expense += parseFloat(item.amount);
                })
                $scope.total_cash = $scope.cash_begin + $scope.income - $scope.cash_expense - $scope.model.cash_taken - $scope.debit + $scope.model.cash_put;
                $scope.nett_omset = $scope.gross_omzet - $scope.discount - $scope.tax - $scope.sc - $scope.fee_total;
                $scope.profit_today = $scope.nett_omset - $scope.cash_expense;
                calculateManagementFee();
            }

            function getManagementFeeCategory() {
                var found = null;
                angular.forEach($scope.categoryList || [], function(category) {
                    if (found || !category) return;
                    var name = String(category.name || category.category_name || '').toUpperCase().trim();
                    if (name === 'MANAGEMENT FEE') {
                        found = category;
                    }
                });
                return found;
            }

            function findManagementFeeExpenseRow() {
                var managementCategory = getManagementFeeCategory();
                var managementCategoryId = managementCategory ? String(managementCategory.id || managementCategory.category_id) : '';
                var found = null;
                angular.forEach($scope.expense || [], function(row) {
                    if (found || !row) return;
                    var refNo = String(row.ref_no || '').toUpperCase();
                    var categoryId = String(row.category_id || '');
                    if (refNo.indexOf('MANAGEMENT FEE') >= 0 || (managementCategoryId && categoryId === managementCategoryId)) {
                        found = row;
                    }
                });
                return found;
            }

            function calculateManagementFee() {
                if (!$scope.managementFee) return;
                var percentage = parseFloat($scope.managementFee.percentage || 0);
                var basis = parseFloat($scope.nett_omset || 0);
                if (isNaN(percentage)) percentage = 0;
                if (isNaN(basis)) basis = 0;
                $scope.managementFee.basis = basis;
                $scope.managementFee.amount = Math.max(0, (basis * percentage) / 100);
            }

            $scope.calculateManagementFee = calculateManagementFee;

            function offerCreateManagementFeeInvoice(row) {
                var invoiceCashId = row ? (row.adjusted_cash_id || row.cash_id) : null;
                if (!invoiceCashId) return;
                if (!confirm('Management Fee sudah tersimpan. Buat invoice juga?')) return;
                $http.post('php/management_fee_invoice.php?f=create', {
                    cash_id: invoiceCashId
                }).success(function(data) {
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal buat invoice', data && data.message ? data.message : 'Invoice management fee tidak dibuat.');
                        return;
                    }
                    toaster.pop('success', 'Invoice dibuat', 'Invoice ' + data.invoice_no + ' berhasil dibuat.');
                }).error(function(data) {
                    toaster.pop('error', 'Gagal buat invoice', data && data.message ? data.message : 'Invoice management fee tidak dibuat.');
                });
            }

            $scope.applyManagementFeeOriginal = function() {
                if (isAdjustedMode() || !$scope.canManageManagementFee()) {
                    return;
                }
                $scope.accumulate();
                calculateManagementFee();

                var percentage = parseFloat($scope.managementFee.percentage || 0);
                var amount = Math.round((parseFloat($scope.managementFee.amount || 0) + Number.EPSILON) * 100) / 100;
                var managementCategory = getManagementFeeCategory();
                if (!managementCategory) {
                    toaster.pop('error', 'Kategori tidak ditemukan', 'Kategori MANAGEMENT FEE belum ada di setup kategori expense.');
                    return;
                }
                if (!percentage || percentage <= 0 || !amount || amount <= 0) {
                    toaster.pop('warning', 'Management fee belum valid', 'Isi persentase management fee lebih dari 0%.');
                    return;
                }

                var row = findManagementFeeExpenseRow();
                if (!row) {
                    row = {
                        no: $scope.expense.length + 1,
                        cash_id: null,
                        ref_no: '',
                        category_id: managementCategory.id || managementCategory.category_id,
                        payment_id: 1,
                        sub_amount: 0,
                        tax: 0,
                        service_charge: 0,
                        amount: 0,
                        remarks: '',
                        type: 'EXPENSE',
                        unpaid: 0,
                        exclude_from_cashflow_profit: 0,
                        _isNewAdjusted: true
                    };
                    $scope.expense.push(row);
                }

                row.ref_no = 'Management Fee ' + percentage + '%';
                row.category_id = managementCategory.id || managementCategory.category_id;
                row.payment_id = row.payment_id || 1;
                row.sub_amount = 0;
                row.tax = 0;
                row.service_charge = 0;
                row.amount = amount;
                row.remarks = 'Auto management fee: ' + percentage + '% x nett omzet setelah diskon, PB1, service charge, dan fee';

                $scope.managementFee.saving = true;
                var finish = function() {
                    $scope.managementFee.saving = false;
                };

                if (row.cash_id) {
                    row._adjustedSaving = true;
                    $http.post(adjustedUrlWithDate('saveManagementFeeItem'), {
                        cash_id: row.cash_id,
                        ref_no: row.ref_no,
                        category_id: row.category_id,
                        payment_id: row.payment_id,
                        sub_amount: row.sub_amount || 0,
                        tax: row.tax || 0,
                        service_charge: row.service_charge || 0,
                        amount: row.amount,
                        remarks: row.remarks
                    }).success(function(data) {
                        row._adjustedSaving = false;
                        finish();
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal simpan management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                            return;
                        }
                        row.cash_id = data.original_cash_id || row.cash_id;
                        row.adjusted_cash_id = data.adjusted_cash_id || row.adjusted_cash_id;
                        row._isNewAdjusted = false;
                        toaster.pop('success', 'Management fee tersimpan', data.message || 'Management fee berhasil disimpan ke laporan asli dan adjusted.');
                        $scope.accumulate();
                        offerCreateManagementFeeInvoice(row);
                    }).error(function(data) {
                        row._adjustedSaving = false;
                        finish();
                        toaster.pop('error', 'Gagal simpan management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                    });
                    return;
                }

                row._adjustedSaving = true;
                $http.post(adjustedUrlWithDate('saveManagementFeeItem'), {
                    ref_no: row.ref_no,
                    category_id: row.category_id,
                    payment_id: row.payment_id || 1,
                    sub_amount: row.sub_amount || 0,
                    tax: row.tax || 0,
                    service_charge: row.service_charge || 0,
                    amount: row.amount,
                    remarks: row.remarks || ''
                }).success(function(data) {
                    row._adjustedSaving = false;
                    finish();
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal tambah management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                        return;
                    }
                    row.cash_id = data.original_cash_id || data.cash_id;
                    row.adjusted_cash_id = data.adjusted_cash_id || null;
                    row._isNewAdjusted = false;
                    row.exclude_from_cashflow_profit = 0;
                    toaster.pop('success', 'Management fee tersimpan', data.message || 'Management fee berhasil ditambahkan ke laporan asli dan adjusted.');
                    $scope.accumulate();
                    offerCreateManagementFeeInvoice(row);
                }).error(function(data) {
                    row._adjustedSaving = false;
                    finish();
                    toaster.pop('error', 'Gagal tambah management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                });
            };

            $scope.changeOutlet = function () {
                var version = ++loadVersion;
                var outlet = $scope.model.outlet;
                var date = selectedReportDate();
                $scope.reportReady = false;
                if (!outlet || !date || !$scope.user) {
                    $scope.reportLoading = false;
                    return;
                }

                rememberSelection(outlet, date);
                if (!$scope.canAccessAdjustedReport() && $scope.reportMode === 'adjusted') {
                    $scope.reportMode = 'original';
                }
                var earliestEditableDate = new Date();
                earliestEditableDate.setDate(earliestEditableDate.getDate() - 2);
                $scope.disableForm = date < formatDateYMD(earliestEditableDate) &&
                    ['1', '2', '5'].indexOf(String($scope.user.role_id)) === -1;
                $scope.reportLoading = true;
                $scope.reportLoadError = '';
                $scope.somechanges = false;

                $scope.report = [];
                $scope.reportRevision = null;
                $scope.reportVisibleCount = 50;
                $scope.expense = [];
                $scope.expenseVisibleCount = 20;
                $scope.fees = [];
                $scope.feeList = [];
                $scope.spoilList = [];
                $scope.spoilToday = [];
                $scope.lastStock = [];
                $scope.stockChanged = false;
                $scope.cashcount = {
                    hundredthousand: 0,
                    fiftythousand: 0,
                    twentythousand:0,
                    tenthousand:0,
                    fivethousand:0,
                    twothousand:0,
                    onethousand:0,
                    onethousandcoin:0,
                    fivehundred:0,
                    twohundred:0,
                    onehundred:0
                };

                var pending = 0;
                function readReport(url, apply, options) {
                    pending++;
                    $http.get(url, options).then(function(response) {
                        if (version === loadVersion) apply(response.data);
                    }).catch(function() {
                        if (version === loadVersion) {
                            $scope.reportLoadError = 'Data laporan gagal dimuat. Pilih ulang tanggal atau outlet untuk mencoba lagi.';
                        }
                    }).finally(function() {
                        pending--;
                        if (version !== loadVersion || pending !== 0) return;
                        $scope.reportLoading = false;
                        if ($scope.reportLoadError) return;
                        finishSpoilRows();
                        if (!isAdjustedMode()) {
                            addReportRows($scope.reportVisibleCount);
                            addExpenseRows($scope.expenseVisibleCount);
                        }
                        $scope.accumulate();
                        $scope.reportReady = true;
                    });
                }

                readReport('php/get_reportdata.php?f=readPayment', function(data) {
                    $scope.paymentList = data.records;
                }, { cache: true });
                readReport('php/get_reportdata.php?f=readExpense', function(data) {
                    $scope.categoryList = data.records;
                }, { cache: true });
                readReport('php/get_reportdata.php?f=readFee&outletId=' + outlet, function(data) {
                    $scope.feeList = data;
                });
                readReport('php/get_product.php?f=getSpoilOutlet&outlet=' + outlet, function(data) {
                    $scope.spoilList = data.records || [];
                });

                var yesterday = new Date($scope.model.period.getTime());
                yesterday.setDate(yesterday.getDate() - 1);
                readReport('php/get_reportdata.php?f=checktoday&outlet=' + outlet + '&date=' + date + '&mode=' + $scope.reportMode, function(data) {
                    var record = data.records;
                    var cashcount = data.cashcount;
                    $scope.reportRevision = data.revision;
                    var proofs = data.proofs || [];
                    var proofMap = {};
                    angular.forEach(proofs, function (proof) {
                        proofMap[String(proof.row_no)] = proof;
                    });
                    if(cashcount.length > 0) {
                        var savedCashCount = cashcount[0]['json_cashcount'];
                        if (savedCashCount && angular.isObject(savedCashCount)) {
                            $scope.cashcount = savedCashCount;
                        } else if (angular.isString(savedCashCount) && savedCashCount.trim() !== '') {
                            try {
                                var parsedCashCount = JSON.parse(savedCashCount);
                                if (parsedCashCount && angular.isObject(parsedCashCount)) {
                                    $scope.cashcount = parsedCashCount;
                                }
                            } catch (error) {
                                console.warn('Invalid saved cash count JSON, using empty cash count.', error);
                            }
                        }
                        $scope.model.cash_taken = cashcount[0]['cash_taken'];
                        $scope.model.taken_by = cashcount[0]['taken_by'];
                        $scope.model.cash_put = cashcount[0]['cash_put'];
                        $scope.model.put_by = cashcount[0]['put_by'];
                    } else {
                        $scope.model.cash_taken = 0;
                        $scope.model.taken_by = '';
                        $scope.model.cash_put = 0;
                        $scope.model.put_by = '';
                    }

                    $scope.count(false);
                    if(record.length > 0) {
                        angular.forEach(record, function(row) {
                            if(row['category_id'] == 1) {
                                var x = {
                                    no:$scope.report.length+1,
                                    cash_id: row['cash_id'],
                                    ref_no:row['ref_no'],
                                    category_id:row['category_id'],
                                    payment_id : row['payment_id'],
                                    sub_amount: row['sub_amount'],
                                    discount: Math.max((parseFloat(row['sub_amount']) || 0) + (parseFloat(row['tax']) || 0) + (parseFloat(row['service_charge']) || 0) - (parseFloat(row['amount']) || 0), 0),
                                    tax: row['tax'],
                                    service_charge: row['service_charge'],
                                    amount : row['amount'],
                                    remarks :row['remarks'],
                                    type:row['type'],
                                    unpaid:0,
                                    exclude_from_cashflow_profit: parseInt(row['exclude_from_cashflow_profit'] || 0, 10)
                                }
                                $scope.report.push(x);
                            } else if(row['remarks'] != 'fee auto calculated') {
                                var rowNo = $scope.expense.length+1;
                                var proof = proofMap[String(rowNo)] || {};
                                var x = {
                                    no:rowNo,
                                    cash_id: row['cash_id'],
                                    ref_no:row['ref_no'],
                                    category_id:row['category_id'],
                                    payment_id : row['payment_id'],
                                    sub_amount:0,
                                    tax: 0,
                                    service_charge: 0,
                                    amount : row['amount'],
                                    remarks :row['remarks'],
                                    type:row['type'],
                                    unpaid:0,
                                    exclude_from_cashflow_profit: parseInt(row['exclude_from_cashflow_profit'] || 0, 10),
                                    proof_file_path: proof.file_path || '',
                                    proof_url: proof.proof_url || '',
                                    proof_original_name: proof.original_name || '',
                                    proof_mime_type: proof.mime_type || '',
                                    proof_file_size: proof.file_size || 0
                                }
                                $scope.expense.push(x);
                            }
                        })
                    }
                });

                readReport('php/get_reportdata.php?f=getCashBeginning&outlet=' + outlet + '&date=' + formatDateYMD(yesterday), function(data) {
                    $scope.cash_begin = data.records.length ? data.records[0].cash_end : 0;
                });

                readReport('php/get_product.php?f=getSpoilToday&outlet=' + outlet + '&date=' + date, function(data) {
                    var record = data.records;
                    angular.forEach(record, function(row) {
                        var x = {
                            no:$scope.spoilToday.length+1,
                            ingredient_id: row['ingredient_id'],
                            measurement:row['measurement'],
                            remarks:row['remarks'],
                            spoil_cost:row['spoil_cost']
                        }
                        $scope.spoilToday.push(x);
                    });
                });

                function finishSpoilRows() {
                    // Keep existing spoil items selectable even when no longer in the outlet list.
                    angular.forEach($scope.spoilToday, function(s) {
                        var found = $filter('filter')($scope.spoilList, {ingredient_id: s.ingredient_id})[0];
                        if (!found && s.ingredient_id) {
                            $scope.spoilList.push({
                                ingredient_id: s.ingredient_id,
                                ingredient_name: 'Unknown (' + s.ingredient_id + ')',
                                fraction: 1,
                                price: 0,
                                fraction_unit: ''
                            });
                        }
                    });
                    addSpoilRow();
                }

                readReport('php/get_product.php?f=getStockToday&outlet=' + outlet + '&date=' + date, function(data) {
                    var record = data.records;
                    if(record.length > 0) {
                        $scope.lastStock = [];
                        angular.forEach(record, function(row) {
                            var x = {
                                no:$scope.lastStock.length+1,
                                ingredient_id: row['ingredient_id'],
                                ingredient_name: row['ingredient_name'],
                                measurement:row['measurement'],
                                remarks:row['remarks'],
                                stock_cost:row['stock_cost'],
                                _stockRecorded: true,
                                price: row['price'],
                                fraction: row['fraction'],
                                unit: row['fraction_unit']
                            }
                            $scope.lastStock.push(x);
                        });
                    } else {
                        readReport('php/get_product.php?f=getLastStock&outlet=' + outlet, function(data) {
                            var record = data.records;
                            $scope.lastStock = [];
                            angular.forEach(record, function(row) {
                                var x = {
                                    no:$scope.lastStock.length+1,
                                    ingredient_id: row['ingredient_id'],
                                    ingredient_name: row['ingredient_name'],
                                    measurement:0,
                                    remarks:row['remarks'],
                                    stock_cost:0,
                                    price: row['price'],
                                    fraction: row['fraction'],
                                    unit: row['fraction_unit']
                                }
                                $scope.lastStock.push(x);
                            });
                        });
                    }
                });
            }

            function addSpoilRow()
            {
                //loop data
                for(var i = $scope.spoilToday.length+1;i<=20; i++) {
                    var data = {
                        no:i,
                        ingredient_id:3289,
                        measurement:0,
                        remarks:""
                    }
                    $scope.spoilToday.push(data);
                }
                syncSpoilSelectedObjects();
            }

            function syncSpoilSelectedObjects() {
                // Ensure each row._spoil_item is the ingredient object (for uib-typeahead display)
                if (!$scope.spoilList || !$scope.spoilToday) return;
                angular.forEach($scope.spoilToday, function (row) {
                    if (!row) return;
                    var id = row.ingredient_id;
                    if (!id) return;
                    var obj = $filter('filter')($scope.spoilList, {ingredient_id: id})[0];
                    if (obj) {
                        row._spoil_item = obj;
                    }
                });
            }

            function addReportRows(targetCount) {
                for(var i = $scope.report.length + 1; i <= targetCount; i++) {
                    var data = {
                        no:i,
                        ref_no:"",
                        category_id:1,
                        payment_id : 1,
                        sub_amount:0,
                        tax: 0,
                        service_charge: 0,
                        amount : 0,
                        remarks :"",
                        type:"INCOME",
                        unpaid:0
                    }
                    $scope.report.push(data);
                }
            }

            $scope.expandReportRows = function () {
                var nextCount = $scope.reportVisibleCount + 50;
                addReportRows(nextCount);
                $scope.reportVisibleCount = nextCount;
            }

            function addExpenseRows(targetCount) {
                for (var i = $scope.expense.length + 1; i <= targetCount; i++) {
                    $scope.expense.push({
                        no: i,
                        ref_no: '',
                        category_id: 3,
                        payment_id: 1,
                        sub_amount: 0,
                        tax: 0,
                        service_charge: 0,
                        amount: 0,
                        remarks: '',
                        type: 'EXPENSE',
                        unpaid: 0,
                        proof_file_path: '',
                        proof_url: '',
                        proof_original_name: '',
                        proof_mime_type: '',
                        proof_file_size: 0
                    });
                }
            }

            $scope.expandExpenseRows = function () {
                if (!$scope.reportReady || $scope.disableForm || isAdjustedMode() || $scope.reportSaving) return;
                addExpenseRows($scope.expense.length + 10);
                $scope.showAllExpenseRows();
            };

            $scope.showAllExpenseRows = function() {
                $scope.expenseVisibleCount = $scope.expense.length;
            };

            $scope.removeExpenseRow = function(row) {
                if (!$scope.reportReady || $scope.disableForm || isAdjustedMode() || $scope.reportSaving || $scope.refreshMonthLoading) return;
                var index = $scope.expense.indexOf(row);
                if (index === -1) return;
                var name = String(row.ref_no || '').trim();
                var label = name ? '“' + name + '”' : 'di baris ' + row.no;
                if (!$window.confirm('Hapus pengeluaran ' + label + '?\n\n' +
                    'Perubahan berlaku setelah kamu klik Simpan.')) return;
                $scope.expense.splice(index, 1);
                angular.forEach($scope.expense, function(expense, currentIndex) {
                    expense.no = currentIndex + 1;
                });
                $scope.somechanges = true;
                $scope.accumulate();
            };

            $scope.createLaporan = function (val) {
                $scope.fillLaporan = val;
                var outlet = $scope.model.outlet;

                if($scope.fillLaporan >=2) {
                    $scope.accumulate();
                }
            }

            $scope.emailOwner = function() {
                var outlet = $scope.model.outlet;
                var url = 'php/get_stocklist.php?f=emailOwner&outlet=' + outlet+"&user="+$scope.user.id+"&id="+$scope.stockId;
                console.log(url);
                $http.get(url).success(function (data) {
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Email Terkirim');
                    } else {
                        toaster.pop('error', 'Error', 'Something Wrong. Hubungi Admin');
                    }
                    $scope.changeOutlet();
                });
            }

            $scope.saveAdjustedRow = function(row) {
                if (!isAdjustedMode() || !row) {
                    toaster.pop('error', 'Gagal menyimpan', 'Transaksi adjusted tidak valid.');
                    return;
                }
                if (!row.cash_id) {
                    $scope.insertAdjustedTransaction(row);
                    return;
                }

                row._adjustedSaving = true;
                $http.post(adjustedUrl('updateAdjustedCashFlowItem'), {
                    cash_id: row.cash_id,
                    ref_no: row.ref_no,
                    category_id: row.category_id,
                    payment_id: row.payment_id,
                    sub_amount: row.sub_amount || 0,
                    tax: row.tax || 0,
                    service_charge: row.service_charge || 0,
                    amount: row.amount,
                    remarks: row.remarks
                }).success(function(data) {
                    row._adjustedSaving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal menyimpan adjusted', data && data.message ? data.message : 'Data adjusted tidak tersimpan.');
                        return;
                    }
                    toaster.pop('success', 'Adjusted tersimpan', data.message || 'Transaksi adjusted berhasil disimpan.');
                    $scope.somechanges = false;
                    $scope.changeOutlet();
                }).error(function(data) {
                    row._adjustedSaving = false;
                    toaster.pop('error', 'Gagal menyimpan adjusted', data && data.message ? data.message : 'Data adjusted tidak tersimpan.');
                });
            };

            $scope.addAdjustedIncome = function() {
                if (!isAdjustedMode() || !$scope.isSuperAdmin()) {
                    return;
                }
                var row = {
                    no: $scope.report.length + 1,
                    cash_id: null,
                    ref_no: '',
                    category_id: 1,
                    payment_id: 1,
                    sub_amount: 0,
                    tax: 0,
                    service_charge: 0,
                    amount: 0,
                    remarks: '',
                    type: 'INCOME',
                    unpaid: 0,
                    exclude_from_cashflow_profit: 0,
                    _isNewAdjusted: true
                };
                $scope.report.push(row);
            };

            $scope.addAdjustedExpense = function() {
                if (!isAdjustedMode() || !$scope.isSuperAdmin()) {
                    return;
                }
                var row = {
                    no: $scope.expense.length + 1,
                    cash_id: null,
                    ref_no: '',
                    category_id: $scope.categoryList && $scope.categoryList.length ? $scope.categoryList[0].id : 3,
                    payment_id: 1,
                    sub_amount: 0,
                    tax: 0,
                    service_charge: 0,
                    amount: 0,
                    remarks: '',
                    type: 'EXPENSE',
                    unpaid: 0,
                    exclude_from_cashflow_profit: 0,
                    _isNewAdjusted: true
                };
                $scope.expense.push(row);
            };

            $scope.insertAdjustedTransaction = function(row) {
                if (!isAdjustedMode() || !row) {
                    return;
                }
                var rowType = String(row.type || '').toUpperCase() === 'INCOME' ? 'INCOME' : 'EXPENSE';
                if (!row.ref_no || !row.category_id || !row.amount || parseFloat(row.amount) <= 0) {
                    toaster.pop('warning', 'Data belum lengkap', rowType === 'INCOME'
                        ? 'Isi no nota/keterangan, pembayaran, dan total income adjusted dulu.'
                        : 'Isi belanja, kategori, dan harga expense adjusted dulu.');
                    return;
                }

                row._adjustedSaving = true;
                $http.post(adjustedUrlWithDate('insertAdjustedCashFlowItem'), {
                    type: rowType,
                    ref_no: row.ref_no,
                    category_id: row.category_id,
                    payment_id: row.payment_id || 1,
                    sub_amount: row.sub_amount || 0,
                    tax: row.tax || 0,
                    service_charge: row.service_charge || 0,
                    amount: row.amount,
                    remarks: row.remarks || ''
                }).success(function(data) {
                    row._adjustedSaving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal tambah adjusted', data && data.message ? data.message : 'Transaksi adjusted tidak tersimpan.');
                        return;
                    }
                    row.cash_id = data.cash_id;
                    row._isNewAdjusted = false;
                    row.exclude_from_cashflow_profit = 0;
                    toaster.pop('success', 'Adjusted tersimpan', data.message || 'Transaksi adjusted berhasil ditambahkan.');
                    $scope.accumulate();
                }).error(function(data) {
                    row._adjustedSaving = false;
                    toaster.pop('error', 'Gagal tambah adjusted', data && data.message ? data.message : 'Transaksi adjusted tidak tersimpan.');
                });
            };

            $scope.insertAdjustedExpense = $scope.insertAdjustedTransaction;

            $scope.setAdjustedRowExcluded = function(row, excluded) {
                if (!isAdjustedMode() || !row || !row.cash_id) {
                    toaster.pop('error', 'Gagal update adjusted', 'Transaksi adjusted tidak valid.');
                    return;
                }

                row._adjustedSaving = true;
                $http.post(adjustedUrl('setCashFlowReportExclusion'), {
                    cash_id: row.cash_id,
                    excluded: excluded ? 1 : 0
                }).success(function(data) {
                    row._adjustedSaving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal update adjusted', data && data.message ? data.message : 'Status adjusted tidak tersimpan.');
                        return;
                    }
                    toaster.pop('success', 'Adjusted diperbarui', data.message || 'Status adjusted berhasil diperbarui.');
                    $scope.changeOutlet();
                }).error(function(data) {
                    row._adjustedSaving = false;
                    toaster.pop('error', 'Gagal update adjusted', data && data.message ? data.message : 'Status adjusted tidak tersimpan.');
                });
            };

            $scope.saveData = function() {
                if (!$scope.reportReady || $scope.disableForm || $scope.reportSaving || $scope.salesLoading || $scope.refreshMonthLoading) return;
                if (isAdjustedMode()) {
                    toaster.pop('warning', 'Mode adjusted', 'Gunakan tombol Simpan adjusted pada masing-masing baris.');
                    return;
                }
                $scope.accumulate();
                var outlet = $scope.model.outlet;
                var date = selectedReportDate();
                var version = loadVersion;
                var reportPayload = angular.copy($scope.report || []);
                var expenseRows = ($scope.expense || []).filter(hasExpenseValue);
                var expensePayload = angular.copy(expenseRows);
                var feesPayload = angular.copy($scope.fees || []);
                var spoilPayload = angular.copy($scope.spoilToday || []);

                angular.forEach(expensePayload, function(row) {
                    delete row._proofFile;
                });

                var formData = new FormData();
                formData.append('report', angular.toJson(reportPayload));
                formData.append('expense', angular.toJson(expensePayload));
                formData.append('fees', angular.toJson(feesPayload));
                formData.append('cash_count', JSON.stringify($scope.cashcount));
                formData.append('cash', $scope.cash_begin || 0);
                formData.append('total_cash', $scope.total_cash || 0);
                formData.append('cash_taken', angular.toJson($scope.model || {}));
                formData.append('total_cashcount', $scope.total_cashcount || 0);
                formData.append('spoil', angular.toJson(spoilPayload));
                if ($scope.stockChanged) {
                    var stockRows = ($scope.lastStock || []).filter(function(row) {
                        return row._stockRecorded || row._stockEdited;
                    });
                    formData.append('stock', angular.toJson(stockRows));
                }
                if ($scope.reportRevision) formData.append('revision', $scope.reportRevision);

                angular.forEach(expenseRows, function(row) {
                    if (row._proofFile) {
                        formData.append('expense_proof_' + row.no, row._proofFile);
                    }
                });

                $scope.reportSaving = true;
                $http({
                    method: 'POST',
                    url: "php/get_reportdata.php?f=save&outlet=" + outlet + "&date=" + date + "&user=" + $scope.user.id,
                    headers: {'Content-Type': undefined},
                    transformRequest: angular.identity,
                    data: formData
                })
                    .success(function (data) {
                        $scope.reportSaving = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal menyimpan', data && data.message ? data.message : 'Data gagal disimpan.');
                            return;
                        }
                        toaster.pop('success', 'Success', 'Data tersimpan');
                        if (version !== loadVersion) return;
                        $scope.somechanges = false;
                        $scope.changeOutlet();
                    })
                    .error(function(data, status) {
                        $scope.reportSaving = false;
                        if (status === 413) {
                            toaster.pop('error', 'Upload terlalu besar', 'Ukuran total lampiran melebihi batas server.');
                            return;
                        }
                        var message = data && data.message ? data.message : 'Data gagal disimpan. Silakan coba kembali.';
                        toaster.pop('error', 'Gagal menyimpan', message);
                    });
            }

            $scope.getSalesData = function() {
                if (!$scope.reportReady || $scope.disableForm || $scope.reportSaving || $scope.salesLoading || $scope.refreshMonthLoading) return;
                if(confirm("Yakin untuk menarik data? Data sebelumnya akan dihapus.")) {
                    var outlet = $scope.model.outlet;
                    var version = loadVersion;
                    var url = 'php/get_salesdata.php?f=salesdata&outlet=' + outlet + "&user=" + $scope.user.id + "&date=" + selectedReportDate();
                    $scope.salesLoading = true;
                    $http.get(url).success(function (data) {
                        $scope.salesLoading = false;
                        if (version !== loadVersion) return;
                        $scope.report = [];
                        $scope.reportVisibleCount = 50;
                        $scope.expenseVisibleCount = 20;
                        angular.forEach(data.records, function (row) {
                            var x = {
                                no: $scope.report.length + 1,
                                ref_no: row['code'],
                                category_id: 1,
                                payment_id: row['sync_id'],
                                sub_amount: row['amount'],
                                discount: row['discount'] || 0,
                                tax: row['tax'],
                                service_charge: row['sc'],
                                amount: row['total_bill'],
                                remarks: '',
                                type: 'INCOME',
                                unpaid: 0
                            }
                            $scope.report.push(x);
                        });
                        addReportRows($scope.reportVisibleCount);
                        $scope.accumulate();
                        $scope.somechanges = true;
                    }).error(function() {
                        $scope.salesLoading = false;
                        if (version === loadVersion) toaster.pop('error', 'Gagal menarik data', 'Coba tarik data lagi.');
                    });
                }
            }

            $scope.refreshOutletMonth = function() {
                if (!$scope.reportReady || $scope.refreshMonthLoading || $scope.reportSaving || $scope.salesLoading || !$scope.canAccessAdjustedReport()) return;

                var monthString = selectedReportDate().slice(0, 7);
                var version = loadVersion;
                var outletName = '';
                angular.forEach($scope.outletList || [], function(outlet) {
                    if (String(outlet.id) === String($scope.model.outlet)) outletName = outlet.name;
                });

                if (!confirm('Refresh seluruh laporan harian ' + monthString + ' untuk ' + (outletName || 'outlet ini') + '?\n\nOmzet dari POS dan fee otomatis pada setiap tanggal akan ditarik ulang. Pengeluaran dan data manual lainnya tidak dihapus.')) {
                    return;
                }

                $scope.refreshMonthLoading = true;
                $scope.refreshMonthResult = null;
                var url = 'php/tarik_data_month.php?outlet=' + encodeURIComponent($scope.model.outlet) + '&month=' + encodeURIComponent(monthString);
                $http.get(url).success(function(data) {
                    $scope.refreshMonthLoading = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Refresh gagal', data && data.message ? data.message : 'Laporan harian tidak dapat direfresh.');
                        return;
                    }
                    $scope.refreshMonthResult = data.stats || null;
                    toaster.pop('success', 'Refresh selesai', (data.stats.days || 0) + ' tanggal diproses, ' + (data.stats.income_rows_inserted || 0) + ' transaksi omzet dan ' + (data.stats.fee_rows_inserted || 0) + ' fee tersimpan.');
                    if (version === loadVersion) $scope.changeOutlet();
                }).error(function(data) {
                    $scope.refreshMonthLoading = false;
                    toaster.pop('error', 'Refresh gagal', data && data.message ? data.message : 'Laporan harian tidak dapat direfresh.');
                });
            };

            $scope.count = function(markChanged) {
                var cash = $scope.cashcount;
                var total = (cash.hundredthousand * 100000) + (cash.fiftythousand *50000) + (cash.twentythousand*20000) +
                    (cash.tenthousand *10000)+(cash. fivethousand*5000)+ (cash.twothousand*2000)+
                    (cash.onethousand *1000)+  (cash.onethousandcoin *1000)+ (cash.fivehundred *500)+(cash.twohundred*200)
                        +(cash.onehundred*100)
                ;
                $scope.total_cashcount = total;
                if (markChanged !== false) $scope.somechanges = true;
            }
        }]);
