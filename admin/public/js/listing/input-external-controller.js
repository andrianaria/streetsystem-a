angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('InputExternalController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', '$q',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, $q) {

            $scope.suppliers = [];
            $scope.model = {
                outlet: null,
                period: new Date(),
                reportMode: 'original'
            };

            $scope.dateOptions = {
                //dateDisabled: disabled,
                formatYear: 'yy',
                initDate: null,
                startingDay: 1
            };

            $scope.dateOptions1 = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1,
                minMode: 'month',
                datepickerMode : "'month'"
            };

            $scope.mode = 'month';

            $scope.blank = {
                header_id:0,
                ref_no:'',
                payment_id:1,
                category_id:1,
                cash_date:'',
                outlet_id:1,
                sub_amount: 0,
                tax: 0,
                service_charge: 0,
                amount:0,
                remarks:'',
                type: 'INCOME'

            };

            $scope.typeList = [
                'INCOME',
                'EXPENSE'
            ];

            $scope.blankRowBatch = 25;
            $scope.rowNumber = $scope.blankRowBatch;

            $scope.openUploadStartDate = function ($event, row) {
                $event.preventDefault();
                $event.stopPropagation();

                $timeout(function () {
                    row.openedUpload = true;
                   // $scope.datepicker = {'openedUpload': true};
                }, 50)
            };

            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();

                $timeout(function () {
                    $scope.datepicker = {'openedModel': true};
                }, 50)
            };

            $scope.somechanges = false;
            $scope.bankOnly = $state.includes('app.bankreconciliation') || $state.current.name === 'app.bankreconciliation';
            $scope.tab = $scope.bankOnly ? 2 : 0; // 0 = non-FHR external, 1 = SO-FHR, 2 = rekonsiliasi pendapatan bank
            $scope.bcaImport = {
                file: null,
                uploading: false,
                summary: null,
                account: null,
                reconciliation: [],
                expensesReady: false
            };
            $scope.statementClose = { loading: false, closed: false, closedBy: null, closedAt: null };
            $scope.bcaSoReconciliation = {
                loading: false,
                error: null,
                records: []
            };
            $scope.bankRevenue = {
                loading: false,
                error: null,
                data: null,
                pendingDayOne: 0
            };
            $scope.unrecordedBankMutations = {
                loading: false,
                error: null,
                records: [],
                selectedAll: false,
                confirming: false
            };
            $scope.managementFee = {
                percentage: 0,
                basis: 0,
                amount: 0,
                loading: false,
                saving: false
            };
            $scope.expenseCategories = [];
            $scope.incomeCategories = [];
            $scope.externalLoading = false;
            $scope.externalError = '';
            $scope.externalSaving = false;
            var categoryPromise = null;

            activate();

            function activate() {

                $scope.new = $scope.blank;
                $scope.input = [];
                $scope.inputFhr = [];

                $scope.unpaidList = [];
                var x = {id: 0, name:'PAID'};
                var y ={id: 1, name:'UNPAID'};
                $scope.unpaidList.push(x);
                $scope.unpaidList.push(y);

                $scope.model.cash_date = new Date();

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }

                    var url = 'php/get_outlet.php';
                    console.log(url);
                    $scope.outletList=[];

                    $http.get(url).success(function(data){
                        var records = data && data.records ? data.records : [];
                        // Keep select values stable across PHP/JSON numeric types
                        // and tolerate older endpoint payloads using outlet_name.
                        records = records.map(function(row) {
                            return angular.extend({}, row, {
                                // ng-options compares values by type. This page's
                                // legacy API consumers use numeric outlet IDs, so
                                // normalize both old and new payloads to integers.
                                id: parseInt(row.id, 10),
                                name: String(row.name || row.outlet_name || '').trim()
                            });
                        }).filter(function(row) {
                            return row.id > 0 && row.name !== '';
                        });
                        if($scope.user.role_id == '1' || $scope.user.role_id == '4' || $scope.user.role_id == '5') {
                            $scope.outletList = records;
                        } else {
                            var assignedOutlet = String($scope.user.outlet_id || '');
                            var res = assignedOutlet ? assignedOutlet.split(",") : [];
                            angular.forEach(res, function(outlet) {
                                angular.forEach(records, function (row) {
                                    if (row.id == outlet) {
                                        $scope.outletList.push(row);
                                    }
                                })
                            })
                            if ($scope.outletList.length === 0) {
                                $scope.outletList = records;
                            }
                        }

                        if ($scope.outletList.length > 0) {
                            var firstOutletId = parseInt($scope.outletList[0].id, 10);
                            $scope.model.outlet = firstOutletId;
                            $scope.tab = $scope.bankOnly ? 2 : 0;
                            // AngularJS 1.2 needs one render cycle before the
                            // ng-options values are available for model matching.
                            $timeout(function () {
                                $scope.model.outlet = firstOutletId;
                                $scope.changeOutlet();
                            }, 0);
                        } else {
                            $scope.externalError = 'Outlet tidak tersedia untuk user ini.';
                        }
                    });
                });
            }

            $scope.openTab = function(tab) {
                $scope.tab = tab;
                $scope.changeOutlet();
            };

            $scope.isSuperAdmin = function() {
                if (!$scope.user) return false;
                var roleId = String($scope.user.role_id);
                return roleId === '1' || roleId === '4';
            };

            $scope.canUseAdjustedReport = function() {
                return $scope.user && String($scope.user.role_id) === '1';
            };

            $scope.canManageManagementFee = function() {
                return $scope.user && (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5');
            };

            $scope.canManageBcaStatementClosing = function() {
                return $scope.user && (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5');
            };

            function loadBcaStatementClosing() {
                if (!$scope.model.outlet || !$scope.model.period) return;
                var outlet = $scope.model.outlet;
                var period = selectedPeriodString();
                $scope.statementClose.loading = true;
                $scope.statementClose.closed = false;
                $http.get('php/get_reportdata.php?f=getBcaStatementCloseStatus&outlet=' + encodeURIComponent(outlet) + '&period=' + encodeURIComponent(period))
                    .success(function(data) {
                        if ($scope.model.outlet !== outlet || selectedPeriodString() !== period) return;
                        $scope.statementClose.loading = false;
                        $scope.statementClose.closed = !!(data && data.closed);
                        $scope.statementClose.closedBy = data && data.closed_by ? data.closed_by : null;
                        $scope.statementClose.closedAt = data && data.closed_at ? data.closed_at : null;
                    })
                    .error(function() {
                        if ($scope.model.outlet === outlet && selectedPeriodString() === period) {
                            $scope.statementClose.loading = false;
                        }
                    });
            }

            $scope.toggleBcaStatementClosing = function() {
                if (!$scope.canManageBcaStatementClosing() || !$scope.model.outlet) return;
                var nextClosed = $scope.statementClose.closed ? 0 : 1;
                var action = nextClosed ? 'menutup' : 'membuka kembali';
                if (!window.confirm('Yakin ' + action + ' periode mutasi BCA ini?')) return;
                $scope.statementClose.loading = true;
                $http({
                    method: 'POST',
                    url: 'php/get_reportdata.php?f=setBcaStatementCloseStatus',
                    data: { outlet: $scope.model.outlet, period: selectedPeriodString(), closed: nextClosed }
                }).success(function(data) {
                    $scope.statementClose.loading = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal mengubah status', data && data.message ? data.message : 'Status periode gagal diubah.');
                        return;
                    }
                    $scope.statementClose.closed = !!data.closed;
                    toaster.pop('success', $scope.statementClose.closed ? 'Periode ditutup' : 'Periode dibuka kembali', $scope.statementClose.closed ? 'Upload statement untuk outlet dan bulan ini dinonaktifkan.' : 'Upload statement diaktifkan kembali.');
                }).error(function(data) {
                    $scope.statementClose.loading = false;
                    toaster.pop('error', 'Gagal mengubah status', data && data.message ? data.message : 'Status periode gagal diubah.');
                });
            };

            $scope.changeReportMode = function(mode) {
                $scope.model.reportMode = (mode === 'adjusted' && $scope.canUseAdjustedReport()) ? 'adjusted' : 'original';
                $scope.somechanges = false;
                $scope.changeOutlet();
            };

            function reportModeParam() {
                if (!$scope.canUseAdjustedReport()) {
                    $scope.model.reportMode = 'original';
                    return 'original';
                }
                return $scope.model.reportMode === 'adjusted' ? 'adjusted' : 'original';
            }

            function calculateManagementFee() {
                var percentage = parseFloat($scope.managementFee.percentage || 0);
                var basis = parseFloat($scope.managementFee.basis || 0);
                if (!isFinite(percentage)) percentage = 0;
                if (!isFinite(basis)) basis = 0;
                $scope.managementFee.amount = Math.max(0, (basis * percentage) / 100);
            }

            $scope.calculateManagementFee = calculateManagementFee;

            function getManagementFeeCategory() {
                var found = null;
                angular.forEach($scope.expenseCategories || [], function(category) {
                    if (found || !category) return;
                    var name = String(category.name || category.category_name || '').toUpperCase().trim();
                    if (name === 'MANAGEMENT FEE') {
                        found = category;
                    }
                });
                return found;
            }

            function refreshManagementFeeBasis(outlet, strDate) {
                if (!$scope.canManageManagementFee()) return;
                $scope.managementFee.loading = true;
                $http.get('php/get_reportdata.php?f=getManagementFeeBasis&outlet=' + outlet
                    + '&user=' + ($scope.user ? $scope.user.id : '')
                    + '&date=' + strDate
                    + '&mode=original')
                    .success(function(data) {
                        $scope.managementFee.loading = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal hitung management fee', data && data.message ? data.message : 'Basis management fee tidak bisa dihitung.');
                            return;
                        }
                        $scope.managementFee.basis = parseFloat(data.basis || 0);
                        $scope.managementFee.detail = data;
                        calculateManagementFee();
                    })
                    .error(function(data) {
                        $scope.managementFee.loading = false;
                        toaster.pop('error', 'Gagal hitung management fee', data && data.message ? data.message : 'Basis management fee tidak bisa dihitung.');
                    });
            }

            function offerCreateManagementFeeInvoice(adjustedCashId) {
                if (!adjustedCashId) return;
                if (!confirm('Management Fee sudah tersimpan. Buat invoice juga?')) return;
                $http.post('php/management_fee_invoice.php?f=create&cash_id=' + encodeURIComponent(adjustedCashId), {
                    cash_id: adjustedCashId
                }).success(function(data) {
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal buat invoice', data && data.message ? data.message : 'Invoice management fee tidak dibuat.');
                        return;
                    }
                    toaster.pop('success', 'Invoice dibuat', 'Invoice ' + data.invoice_no + ' berhasil dibuat.');
                }).error(function(data, status) {
                    var message = data && data.message ? data.message : ('Invoice management fee tidak dibuat. Status: ' + status);
                    toaster.pop('error', 'Gagal buat invoice', message);
                });
            }

            $scope.applyManagementFeeOriginal = function() {
                if (!$scope.canManageManagementFee() || reportModeParam() !== 'original') return;
                calculateManagementFee();
                var percentage = parseFloat($scope.managementFee.percentage || 0);
                var amount = Math.round((parseFloat($scope.managementFee.amount || 0) + Number.EPSILON) * 100) / 100;
                var category = getManagementFeeCategory();
                if (!category) {
                    toaster.pop('error', 'Kategori tidak ditemukan', 'Kategori MANAGEMENT FEE belum ada di setup kategori expense.');
                    return;
                }
                if (!percentage || percentage <= 0 || !amount || amount <= 0) {
                    toaster.pop('warning', 'Management fee belum valid', 'Isi persentase management fee lebih dari 0%.');
                    return;
                }

                var outlet = $scope.model.outlet;
                var strDate = selectedPeriodString();
                $scope.managementFee.saving = true;
                $http.post('php/get_reportdata.php?f=saveManagementFeeItem&outlet=' + outlet
                    + '&user=' + ($scope.user ? $scope.user.id : '')
                    + '&date=' + strDate
                    + '&mode=adjusted', {
                    ref_no: 'Management Fee ' + percentage + '%',
                    category_id: category.id || category.category_id,
                    payment_id: 1,
                    sub_amount: 0,
                    tax: 0,
                    service_charge: 0,
                    amount: amount,
                    remarks: 'Auto management fee: ' + percentage + '% x nett omzet setelah diskon, PB1, service charge, dan fee'
                }).success(function(data) {
                    $scope.managementFee.saving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal simpan management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                        return;
                    }
                    toaster.pop('success', 'Management fee tersimpan', data.message || 'Management fee berhasil disimpan ke laporan asli dan adjusted.');
                    $scope.changeOutlet();
                    offerCreateManagementFeeInvoice(data.adjusted_cash_id);
                }).error(function(data) {
                    $scope.managementFee.saving = false;
                    toaster.pop('error', 'Gagal simpan management fee', data && data.message ? data.message : 'Management fee tidak tersimpan.');
                });
            };

            $scope.checkChange = function(row, field) {
                if(field != null || field != "") {
                    $scope.somechanges = true;
                }
            }

            $scope.changeOutlet = function() {
                if ($scope.bankOnly) {
                    $scope.model.reportMode = 'original';
                }
                reportModeParam();
                var outlet = $scope.model.outlet;
                if (!outlet || !$scope.model.period) return;

                var mo = $scope.model.period.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var strDate = $scope.model.period.getFullYear() +"-"+mo;
                loadBcaStatementClosing();
                if($scope.bankOnly) {
                    loadBcaSoReconciliation(outlet, strDate);
                    loadBankRevenueReconciliation(outlet, strDate);
                    loadUnrecordedBankMutations(outlet, strDate);
                    syncImportedBcaExpenses(outlet, strDate);
                } else if($scope.tab === 1) {
                    loadExternalFhr(outlet, strDate);
                    loadBcaSoReconciliation(outlet, strDate);
                } else if($scope.tab === 2) {
                    loadBankRevenueReconciliation(outlet, strDate);
                } else {
                    loadExternalNonFhr(outlet, strDate);
                }
            }

            function loadCategoryLists() {
                if (categoryPromise) return categoryPromise;
                categoryPromise = $http.get('php/get_reportdata.php?f=readIncomeExpense').then(function(result) {
                    var data = result.data || {};
                    $scope.incomeCategories = normalizeCategoryOptions(data.income || []);
                    $scope.expenseCategories = normalizeCategoryOptions(data.expense || []);
                    if ($scope.bankRevenue && $scope.bankRevenue.data && $scope.bankRevenue.data.other_transactions) {
                        angular.forEach($scope.bankRevenue.data.other_transactions, function(transaction) {
                            if (!transaction.refund_category_id) transaction.refund_category_id = defaultExpenseCategoryId();
                        });
                    }
                    return {
                        income: $scope.incomeCategories,
                        expense: $scope.expenseCategories
                    };
                }, function(err) {
                    categoryPromise = null;
                    return $q.reject(err);
                });
                return categoryPromise;
            }

            function normalizeCategoryOptions(rows) {
                angular.forEach(rows || [], function(category) {
                    category.category_id = parseInt(category.category_id || category.id, 10);
                    category.category_name = category.category_name || category.name;
                    category.id = category.category_id;
                    category.name = category.name || category.category_name;
                });
                return rows || [];
            }

            function makeBlankExternalRow(no, outlet, categoryList) {
                var categories = categoryList || $scope.expenseCategories || [];
                var defaultCategory = categories.length ? (categories[0].category_id || categories[0].id || '') : '';
                return {
                    no: no,
                    header_id: 0,
                    ref_no: '',
                    payment_id: 1,
                    category_id: defaultCategory,
                    cash_date: selectedPeriodString() + '-01',
                    outlet_id: outlet || $scope.model.outlet,
                    sub_amount: 0,
                    tax: 0,
                    service_charge: 0,
                    amount: 0,
                    remarks: '',
                    type: 'EXPENSE',
                    categoryList: categories,
                    unpaid: 0,
                    include_adjusted: true,
                    exclude_from_cashflow_profit: 0
                };
            }

            function appendExternalBlankRows(count, outlet, categoryList) {
                count = parseInt(count || 0, 10);
                if (!count || count < 1) return;
                for (var i = 0; i < count; i++) {
                    $scope.input.push(makeBlankExternalRow($scope.input.length + 1, outlet, categoryList));
                }
            }

            $scope.canAddExternalRows = function() {
                return !$scope.bankOnly && $scope.tab === 0 && !!$scope.model.outlet && !!$scope.model.period
                    && !$scope.externalLoading && !$scope.externalError && !$scope.externalSaving;
            };

            $scope.addExternalRows = function(count) {
                if (!$scope.canAddExternalRows()) return;
                var firstNewIndex = $scope.input.length;
                appendExternalBlankRows(count || $scope.blankRowBatch, $scope.model.outlet, $scope.expenseCategories);
                $scope.somechanges = true;
                if (reportModeParam() !== 'adjusted') return;
                var row = $scope.input[firstNewIndex];
                $timeout(function() {
                    if (!row || $scope.input.indexOf(row) < 0) return;
                    var field = $window.document.getElementById('external-description-' + row.no);
                    if (field) field.focus();
                });
            };

            function loadBcaSoReconciliation(outlet, strDate) {
                $scope.bcaSoReconciliation.loading = true;
                $scope.bcaSoReconciliation.error = null;
                $http.get('php/get_bca_so_reconciliation.php?outlet=' + outlet + '&month=' + strDate + '&_ts=' + Date.now(), {cache: false})
                    .success(function(data) {
                        $scope.bcaSoReconciliation.loading = false;
                        if (!data || data.success != 1) {
                            $scope.bcaSoReconciliation.error = data && (data.message || data.error) ? (data.message || data.error) : 'Rekonsiliasi SO-FHR tidak dapat dimuat.';
                            return;
                        }
                        $scope.bcaSoReconciliation.records = data.records || [];
                    })
                    .error(function(data) {
                        $scope.bcaSoReconciliation.loading = false;
                        $scope.bcaSoReconciliation.error = data && (data.message || data.error) ? (data.message || data.error) : 'Rekonsiliasi SO-FHR tidak dapat dimuat.';
                    });
            }

            $scope.refreshBcaSoReconciliation = function() {
                loadBcaSoReconciliation($scope.model.outlet, selectedPeriodString());
            };

            $scope.downloadBcaSoReconciliation = function() {
                var rows = $scope.bcaSoReconciliation.records || [];
                if (!rows.length) {
                    toaster.pop('warning', 'Tidak ada data', 'Belum ada data rekonsiliasi SO-FHR untuk diunduh.');
                    return;
                }

                function csvCell(value) {
                    var text = value === null || value === undefined ? '' : String(value);
                    return '"' + text.replace(/"/g, '""') + '"';
                }

                var csvRows = [
                    ['Nomor SO-FHR', 'Jenis', 'Nilai Bank', 'Nilai Sistem', 'Selisih', 'Status']
                ];
                angular.forEach(rows, function(row) {
                    csvRows.push([
                        row.so_fhr_ref || '',
                        row.transaction_label || '',
                        row.bank_amount || 0,
                        row.system_amount || 0,
                        row.difference || 0,
                        $scope.bcaReconciliationLabel(row.status)
                    ]);
                });

                var csv = '\ufeff' + csvRows.map(function(row) {
                    return row.map(csvCell).join(';');
                }).join('\r\n');
                var blob = new Blob([csv], {type: 'text/csv;charset=utf-8;'});
                var url = ($window.URL || $window.webkitURL).createObjectURL(blob);
                var link = $window.document.createElement('a');
                link.href = url;
                link.download = 'rekonsiliasi-so-fhr-' + selectedPeriodString() + '.csv';
                link.style.display = 'none';
                $window.document.body.appendChild(link);
                link.click();
                $window.document.body.removeChild(link);
                ($window.URL || $window.webkitURL).revokeObjectURL(url);
            };

            function loadBankRevenueReconciliation(outlet, strDate) {
                $scope.bankRevenue.loading = true;
                $scope.bankRevenue.error = null;
                $scope.bankRevenue.data = null;
                loadCategoryLists();
                $http.get('php/get_bank_revenue_reconciliation.php?outlet=' + outlet + '&month=' + strDate)
                    .success(function(data) {
                        $scope.bankRevenue.loading = false;
                        if (!data || data.success != 1) {
                            $scope.bankRevenue.error = data && (data.message || data.error) ? (data.message || data.error) : 'Rekonsiliasi tidak dapat dimuat.';
                            return;
                        }
                        angular.forEach(data.other_transactions || [], function(transaction) {
                            transaction.is_cash_deposit = transaction.is_cash_deposit == 1;
                            transaction._saving = false;
                            transaction.refund_category_id = transaction.refund_category_id || defaultExpenseCategoryId();
                        });
                        data.other_system_sales = data.other_system_sales || [];
                        data.other_transactions = data.other_transactions || [];
                        angular.forEach(data.platforms || [], function(platform) {
                            platform.system_transactions = platform.system_transactions || [];
                            platform.bank_transaction_details = platform.bank_transaction_details || [];
                            platform._open = false;
                        });
                        $scope.bankRevenue.data = data;
                        loadPendingDayOne(outlet, strDate);
                        if (data.bank_import && data.bank_import.bank_end_date_uploaded) {
                            $scope.bankRevenue.pendingDayOne = 0;
                        }
                    })
                    .error(function(data) {
                        $scope.bankRevenue.loading = false;
                        $scope.bankRevenue.error = data && (data.message || data.error) ? (data.message || data.error) : 'Rekonsiliasi tidak dapat dimuat.';
                    });
            }

            $scope.refreshBankRevenue = function() {
                loadBankRevenueReconciliation($scope.model.outlet, selectedPeriodString());
            };

            function syncImportedBcaExpenses(outlet, period) {
                if (!$scope.bankOnly || !outlet || !period) return;
                $http.post('php/sync_bca_expenses.php?outlet=' + outlet
                    + '&period=' + encodeURIComponent(period)
                    + '&user=' + ($scope.user ? $scope.user.id : ''), {})
                    .success(function(data) {
                        if (data && data.success == 1 && parseInt(data.inserted || 0, 10) > 0) {
                            toaster.pop('success', 'Expense mutasi disinkronkan', data.inserted + ' transaksi debit BCA ditambahkan ke Income/Expense.');
                            loadUnrecordedBankMutations(outlet, period);
                        }
                    });
            }

            function loadUnrecordedBankMutations(outlet, strDate) {
                $scope.unrecordedBankMutations.loading = true;
                $scope.unrecordedBankMutations.error = null;
                $http.get('php/get_reportdata.php?f=getCashFlowEndingReconciliation&outlet=' + outlet
                    + '&user=' + ($scope.user ? $scope.user.id : '')
                    + '&date=' + strDate
                    + '&mode=original&_ts=' + Date.now(), {cache: false})
                    .success(function(data) {
                        $scope.unrecordedBankMutations.loading = false;
                        if (!data || data.success === 0) {
                            $scope.unrecordedBankMutations.error = data && data.message ? data.message : 'Detail mutasi belum tercatat tidak dapat dimuat.';
                            $scope.unrecordedBankMutations.records = [];
                            return;
                        }
                        $scope.unrecordedBankMutations.records = (data.unrecorded_bank_expense_details || []).map(function(row) {
                            row._selected = false;
                            row.confirming = false;
                            return row;
                        });
                        $scope.unrecordedBankMutations.selectedAll = false;
                    })
                    .error(function(data) {
                        $scope.unrecordedBankMutations.loading = false;
                        $scope.unrecordedBankMutations.error = data && data.message ? data.message : 'Detail mutasi belum tercatat tidak dapat dimuat.';
                    });
            }

            $scope.refreshUnrecordedBankMutations = function() {
                loadUnrecordedBankMutations($scope.model.outlet, selectedPeriodString());
            };

            $scope.toggleAllUnrecordedBankMutations = function() {
                var selected = !!$scope.unrecordedBankMutations.selectedAll;
                angular.forEach($scope.unrecordedBankMutations.records, function(row) {
                    if (!row.confirming && row.id) row._selected = selected;
                });
            };

            $scope.selectedUnrecordedBankMutationCount = function() {
                return ($scope.unrecordedBankMutations.records || []).filter(function(row) {
                    return row._selected && row.id;
                }).length;
            };

            function confirmUnrecordedBankMutations(ids, rows) {
                if (!ids.length || $scope.unrecordedBankMutations.confirming) return;
                angular.forEach(rows, function(row) { row.confirming = true; });
                $scope.unrecordedBankMutations.confirming = true;
                $http.post('php/get_reportdata.php?f=confirmBankMutationReconciled&outlet=' + $scope.model.outlet
                    + '&user=' + ($scope.user ? $scope.user.id : ''), {ids: ids})
                    .success(function(data) {
                        $scope.unrecordedBankMutations.confirming = false;
                        if (!data || data.success != 1) {
                            angular.forEach(rows, function(row) { row.confirming = false; });
                            toaster.pop('error', 'Gagal konfirmasi', data && data.message ? data.message : 'Mutasi belum dapat dikonfirmasi.');
                            return;
                        }
                        toaster.pop('success', 'Berhasil dikonfirmasi', data.message || 'Mutasi sudah ditandai tercatat di Income/Expense.');
                        loadUnrecordedBankMutations($scope.model.outlet, selectedPeriodString());
                    })
                    .error(function(data) {
                        $scope.unrecordedBankMutations.confirming = false;
                        angular.forEach(rows, function(row) { row.confirming = false; });
                        toaster.pop('error', 'Gagal konfirmasi', data && data.message ? data.message : 'Mutasi belum dapat dikonfirmasi.');
                    });
            }

            $scope.confirmUnrecordedBankMutation = function(row) {
                if (!row || !row.id || row.confirming) return;
                if (!$window.confirm('Tandai mutasi ini sudah tercatat di Income/Expense?')) return;
                confirmUnrecordedBankMutations([row.id], [row]);
            };

            $scope.confirmSelectedUnrecordedBankMutations = function() {
                var rows = ($scope.unrecordedBankMutations.records || []).filter(function(row) {
                    return row._selected && row.id;
                });
                if (!rows.length) {
                    toaster.pop('warning', 'Belum ada pilihan', 'Pilih mutasi yang sudah tercatat terlebih dahulu.');
                    return;
                }
                if (!$window.confirm('Tandai ' + rows.length + ' mutasi terpilih sudah tercatat di Income/Expense?')) return;
                confirmUnrecordedBankMutations(rows.map(function(row) { return row.id; }), rows);
            };

            $scope.setCashDeposit = function(transaction) {
                if (!transaction || transaction._saving) return;
                transaction._saving = true;
                $http.post('php/get_bank_revenue_reconciliation.php', {
                    action: 'cash_deposit',
                    id: transaction.id,
                    outlet: $scope.model.outlet,
                    is_cash_deposit: transaction.is_cash_deposit ? 1 : 0
                }).success(function(data) {
                    transaction._saving = false;
                    if (!data || data.success != 1) {
                        transaction.is_cash_deposit = !transaction.is_cash_deposit;
                        toaster.pop('error', 'Gagal menyimpan', data && (data.message || data.error) ? (data.message || data.error) : 'Penanda setoran cash tidak dapat disimpan.');
                        return;
                    }
                    if (!transaction.is_cash_deposit) {
                        transaction.cashflow_action = '';
                        transaction.cash_id = null;
                    }
                    toaster.pop('success', 'Berhasil disimpan', transaction.is_cash_deposit ? 'Transaksi dikeluarkan dari rekonsiliasi.' : 'Transaksi dimasukkan kembali ke rekonsiliasi.');
                    loadBankRevenueReconciliation($scope.model.outlet, selectedPeriodString());
                }).error(function(data) {
                    transaction._saving = false;
                    transaction.is_cash_deposit = !transaction.is_cash_deposit;
                    toaster.pop('error', 'Gagal menyimpan', data && (data.message || data.error) ? (data.message || data.error) : 'Penanda setoran cash tidak dapat disimpan.');
                });
            };

            function defaultExpenseCategoryId() {
                if ($scope.expenseCategories && $scope.expenseCategories.length) {
                    return $scope.expenseCategories[0].category_id || $scope.expenseCategories[0].id || '';
                }
                return '';
            }

            function markBankRevenueTransaction(transaction, action, categoryId) {
                if (!transaction || transaction._saving) return;
                transaction._saving = true;
                $http.post('php/get_bank_revenue_reconciliation.php', {
                    action: action,
                    id: transaction.id,
                    outlet: $scope.model.outlet,
                    user: $scope.user ? $scope.user.id : '',
                    category_id: categoryId || ''
                }).success(function(data) {
                    transaction._saving = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal menyimpan', data && (data.message || data.error) ? (data.message || data.error) : 'Transaksi bank tidak dapat ditandai.');
                        return;
                    }
                    transaction.is_cash_deposit = true;
                    transaction.cash_id = data.cash_id;
                    if (action === 'topup_investment') {
                        transaction.cashflow_action = 'TOPUP_INVESTMENT';
                    } else if (action === 'refund_negative_expense') {
                        transaction.cashflow_action = 'REFUND_NEGATIVE_EXPENSE';
                    } else if (action === 'setoran_kas') {
                        transaction.cashflow_action = 'SETORAN_KAS';
                    }
                    toaster.pop('success', 'Berhasil', data.message || 'Transaksi bank berhasil ditandai.');
                    loadBankRevenueReconciliation($scope.model.outlet, selectedPeriodString());
                }).error(function(data) {
                    transaction._saving = false;
                    toaster.pop('error', 'Gagal menyimpan', data && (data.message || data.error) ? (data.message || data.error) : 'Transaksi bank tidak dapat ditandai.');
                });
            }

            $scope.markBankRevenueTopupInvestment = function(transaction) {
                markBankRevenueTransaction(transaction, 'topup_investment');
            };

            $scope.markBankRevenueRefund = function(transaction) {
                if (!transaction.refund_category_id) {
                    toaster.pop('warning', 'Kategori belum dipilih', 'Pilih kategori expense untuk refund.');
                    return;
                }
                markBankRevenueTransaction(transaction, 'refund_negative_expense', transaction.refund_category_id);
            };

            $scope.markBankRevenueCashDeposit = function(transaction) {
                markBankRevenueTransaction(transaction, 'setoran_kas');
            };

            $scope.bankRevenueActionLabel = function(transaction) {
                if (!transaction || !transaction.cashflow_action) return '';
                if (transaction.cashflow_action === 'TOPUP_INVESTMENT') return 'Topup Investment';
                if (transaction.cashflow_action === 'REFUND_NEGATIVE_EXPENSE') return 'Refund (-Expense)';
                if (transaction.cashflow_action === 'SETORAN_KAS') return 'Setoran Kas';
                return '';
            };

            function pendingDayOneStorageKey(outlet, month) {
                return 'bank_reconciliation_pending_day_one_' + outlet + '_' + month;
            }

            function loadPendingDayOne(outlet, month) {
                var saved = $window.localStorage.getItem(pendingDayOneStorageKey(outlet, month));
                $scope.bankRevenue.pendingDayOne = saved !== null && !isNaN(parseFloat(saved)) ? parseFloat(saved) : 0;
            }

            $scope.savePendingDayOne = function() {
                var amount = parseFloat($scope.bankRevenue.pendingDayOne || 0);
                if (!isFinite(amount) || amount < 0) amount = 0;
                $scope.bankRevenue.pendingDayOne = amount;
                $window.localStorage.setItem(pendingDayOneStorageKey($scope.model.outlet, selectedPeriodString()), String(amount));
            };

            $scope.adjustedBankTransfer = function() {
                var received = $scope.bankRevenue.data && $scope.bankRevenue.data.totals ? parseFloat($scope.bankRevenue.data.totals.bank_transfer || 0) : 0;
                var hasBankEndDate = $scope.bankRevenue.data && $scope.bankRevenue.data.bank_import && $scope.bankRevenue.data.bank_import.bank_end_date_uploaded;
                var pendingDayOne = hasBankEndDate ? 0 : parseFloat($scope.bankRevenue.pendingDayOne || 0);
                return received + pendingDayOne;
            };

            $scope.adjustedBankDifference = function() {
                var expected = $scope.bankRevenue.data && $scope.bankRevenue.data.totals ? parseFloat($scope.bankRevenue.data.totals.expected_transfer || 0) : 0;
                return $scope.adjustedBankTransfer() - expected;
            };

            $scope.bankRevenueStatusLabel = function(status) {
                return status === 'MATCHED' ? 'Sesuai' : 'Ada selisih';
            };

            $scope.bankRevenueStatusColor = function(status) {
                return status === 'MATCHED' ? '#15803d' : '#b91c1c';
            };

            function loadExternalNonFhr(outlet, strDate) {
                var mode = reportModeParam();
                var url = "php/get_reportdata.php?f=getExternalData&outlet=" + outlet+"&user="+$scope.user.id+"&date="+strDate+"&mode="+mode;
                console.log(url);

                $scope.externalLoading = true;
                $scope.externalError = '';
                $scope.input = [];

                $q.all([
                    $http.get(url),
                    loadCategoryLists()
                ]).then(function(results) {
                    if ($scope.model.outlet !== outlet || selectedPeriodString() !== strDate || reportModeParam() !== mode || $scope.tab !== 0) return;
                    var data = results[0].data || {};
                    var externalData = data.records || [];
                    var catList = results[1].income || [];
                    var catExp = results[1].expense || [];
                    $scope.new = $scope.blank;
                    $scope.input = [];
                    $scope.expenseCategories = catExp;
                    $scope.incomeCategories = catList;
                    refreshManagementFeeBasis(outlet, strDate);
                            angular.forEach(externalData, function(row) {
                                var category = catList;
                                if(row['type'] == 'EXPENSE') {
                                    category = catExp;
                                }

                                var data = {
                                    no:$scope.input.length+1,
                                    header_id:0,
                                    ref_no:row['ref_no'],
                                    category_id:parseInt(row['category_id'], 10),
                                    payment_id : row['payment_id'],
                                    sub_amount: 0,
                                    tax: 0,
                                    service_charge: 0,
                                    amount : row['amount'],
                                    remarks :row['remarks'],
                                    cash_date:row['cash_date'],
                                    outlet_id:row['outlet_id'],
                                    type: row['type'],
                                    categoryList : category,
                                    unpaid:row['unpaid'],
                                    cash_id: row['cash_id'],
                                    is_bca_mutation: parseInt(row['is_bca_mutation'] || 0, 10),
                                    bca_transaction_hash: row['bca_transaction_hash'] || '',
                                    exclude_from_cashflow_profit: parseInt(row['exclude_from_cashflow_profit'] || 0, 10),
                                    include_adjusted: parseInt(row['exclude_from_cashflow_profit'] || 0, 10) !== 1
                                }
                                $scope.input.push(data);

                            })

                            if (mode === 'original') {
                                appendExternalBlankRows($scope.blankRowBatch, outlet, catExp);
                            }
                    $scope.externalLoading = false;
                }, function(data) {
                    if ($scope.model.outlet !== outlet || selectedPeriodString() !== strDate || reportModeParam() !== mode || $scope.tab !== 0) return;
                    $scope.externalLoading = false;
                    $scope.externalError = data && data.message ? data.message : 'Data income/expense tidak dapat dimuat.';
                });
            }

            $scope.bcaFileSelected = function(file) {
                $scope.bcaImport.file = file || null;
                $scope.bcaImport.summary = null;
                $scope.bcaImport.expensesReady = false;
            };

            function selectedPeriodString() {
                if (!$scope.model.period) return '';
                var month = $scope.model.period.getMonth() + 1;
                if (month < 10) month = '0' + month;
                return $scope.model.period.getFullYear() + '-' + month;
            }

            function nextMonthString(month) {
                var parts = String(month || '').split('-');
                if (parts.length !== 2) return '';
                var date = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10), 1);
                var nextMonth = date.getMonth() + 1;
                if (nextMonth < 10) nextMonth = '0' + nextMonth;
                return date.getFullYear() + '-' + nextMonth;
            }

            function appendBcaExpenses(expenses) {
                var populatedRows = [];
                var existingKeys = {};
                angular.forEach($scope.input || [], function(row) {
                    if (!row || !row.ref_no) return;
                    var key = row.bca_transaction_hash || [formatDateYMD(row.cash_date), row.ref_no, parseFloat(row.amount || 0)].join('|');
                    existingKeys[key] = true;
                    populatedRows.push(row);
                });

                var added = 0;
                angular.forEach(expenses || [], function(row) {
                    var key = row.bca_transaction_hash || [formatDateYMD(row.cash_date), row.ref_no, parseFloat(row.amount || 0)].join('|');
                    if (existingKeys[key]) return;
                    existingKeys[key] = true;
                    row.categoryList = row.type === 'INCOME' ? $scope.incomeCategories : $scope.expenseCategories;
                    row._bcaImported = true;
                    row._categoryMatched = parseInt(row.category_id || 0, 10) > 0;
                    populatedRows.push(row);
                    added++;
                });

                var targetRows = Math.max($scope.blankRowBatch, populatedRows.length + $scope.blankRowBatch);
                for (var index = populatedRows.length; index < targetRows; index++) {
                    populatedRows.push({
                        header_id: 0,
                        ref_no: '',
                        payment_id: 1,
                        category_id: 0,
                        cash_date: $scope.model.period,
                        outlet_id: $scope.model.outlet,
                        sub_amount: 0,
                        tax: 0,
                        service_charge: 0,
                        amount: 0,
                        remarks: '',
                        type: 'EXPENSE',
                        categoryList: $scope.expenseCategories,
                        unpaid: 0
                    });
                }
                angular.forEach(populatedRows, function(row, index) {
                    row.no = index + 1;
                });
                $scope.input = populatedRows;
                return added;
            }

            $scope.uploadBcaCsv = function() {
                if (!$scope.bcaImport.file) {
                    toaster.pop('warning', 'Pilih file', 'Pilih file CSV/PDF mutasi rekening BCA terlebih dahulu.');
                    return;
                }
                if (!$scope.model.outlet) {
                    toaster.pop('warning', 'Pilih outlet', 'Outlet wajib dipilih.');
                    return;
                }
                if ($scope.statementClose.closed) {
                    toaster.pop('warning', 'Periode sudah ditutup', 'Statement BCA untuk outlet dan bulan ini tidak dapat di-upload lagi.');
                    return;
                }

                var formData = new FormData();
                formData.append('file', $scope.bcaImport.file);
                formData.append('outlet', $scope.model.outlet);
                formData.append('user', $scope.user ? $scope.user.id : '');
                formData.append('period', selectedPeriodString());
                formData.append('import_mode', $scope.bankOnly ? 'reconciliation' : 'income_expense');
                $scope.bcaImport.uploading = true;

                $http({
                    method: 'POST',
                    url: 'php/import_bca_csv.php',
                    headers: { 'Content-Type': undefined },
                    transformRequest: angular.identity,
                    data: formData
                }).success(function(data) {
                    $scope.bcaImport.uploading = false;
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Import gagal', data && (data.message || data.error) ? (data.message || data.error) : 'File tidak dapat diproses.');
                        return;
                    }

                    $scope.bcaImport.summary = data.summary;
                    $scope.bcaImport.account = data.account;
                    $scope.bcaImport.reconciliation = data.reconciliation || [];
                    $scope.bcaSoReconciliation.records = data.reconciliation || [];

                    var selectedPeriod = selectedPeriodString();
                    var csvPeriod = data.account && data.account.period_start ? String(data.account.period_start).substr(0, 7) : '';
                    var isNextMonthForRevenueReconciliation = csvPeriod && csvPeriod === nextMonthString(selectedPeriod);
                    if (csvPeriod && csvPeriod !== selectedPeriod && !isNextMonthForRevenueReconciliation) {
                        toaster.pop('warning', 'Periode berbeda', 'Data lengkap sudah disimpan, tetapi pilih periode ' + csvPeriod + ' sebelum memasukkan expense.');
                        return;
                    }

                    loadBcaSoReconciliation($scope.model.outlet, selectedPeriod);
                    if ($scope.tab === 2 || isNextMonthForRevenueReconciliation) {
                        loadBankRevenueReconciliation($scope.model.outlet, selectedPeriod);
                    }

                    if (isNextMonthForRevenueReconciliation) {
                        var skippedNext = parseInt(data.summary.so_fhr_skipped || 0, 10);
                        var existingNext = parseInt(data.summary.staging_existing || 0, 10);
                        toaster.pop('success', 'Mutasi BCA diproses', 'Data bulan berikutnya tersimpan untuk rekonsiliasi H+1. Untuk periode ' + selectedPeriod + ', sistem akan memakai tanggal 1 saja. ' + existingNext + ' transaksi duplikat dilewati, ' + skippedNext + ' transaksi SO-FHR direkonsiliasi.');
                        return;
                    }

                    var skipped = parseInt(data.summary.so_fhr_skipped || 0, 10);
                    if ($scope.bankOnly) {
                        var autoInserted = parseInt(data.summary.auto_saved_inserted || 0, 10);
                        var autoExisting = parseInt(data.summary.auto_saved_existing || 0, 10);
                        $scope.bcaImport.expensesReady = false;
                        $scope.somechanges = false;
                        toaster.pop('success', 'Mutasi BCA diproses', autoInserted + ' expense baru ditambahkan ke Income/Expense, ' + autoExisting + ' expense yang sudah tercatat dipertahankan, dan ' + skipped + ' SO-FHR direkonsiliasi.');
                        return;
                    }

                    var added = appendBcaExpenses(data.cash_flow_rows || data.expenses || []);
                    $scope.bcaImport.expensesReady = false;
                    $scope.somechanges = added > 0 || $scope.somechanges;
                    var existing = parseInt(data.summary.staging_existing || 0, 10);
                    toaster.pop('success', 'Mutasi BCA diproses', added + ' transaksi Income/Expense ditambahkan, ' + existing + ' transaksi duplikat dilewati, dan ' + skipped + ' transaksi SO-FHR direkonsiliasi.');
                }).error(function(data) {
                    $scope.bcaImport.uploading = false;
                    toaster.pop('error', 'Import gagal', data && (data.message || data.error) ? (data.message || data.error) : 'File tidak dapat di-upload.');
                });
            };

            $scope.bcaReconciliationLabel = function(status) {
                if (status === 'MATCHED') return 'Sesuai';
                if (status === 'MISMATCH') return 'Selisih';
                if (status === 'NOT_FOUND') return 'Belum ada di sistem';
                return 'Nomor SO tidak terbaca';
            };

            $scope.bcaReconciliationColor = function(status) {
                if (status === 'MATCHED') return '#15803d';
                if (status === 'MISMATCH') return '#b45309';
                return '#b91c1c';
            };

            function loadExternalFhr(outlet, strDate) {
                var url = "php/get_reportdata.php?f=getExternalFhrData&outlet=" + outlet+"&user="+$scope.user.id+"&date="+strDate;
                console.log(url);

                $http.get(url).success(function(data) {
                    var externalData = data.records;
                    $scope.inputFhr = [];

                    var url = 'php/get_reportdata.php?f=readIncome';
                    var catList = [];

                    $http.get(url).success(function(data) {
                        catList = data.records;
                        var url = 'php/get_reportdata.php?f=readExpense';
                        var catExp = [];

                        $http.get(url).success(function(data) {
                            catExp = data.records;
                            angular.forEach(externalData, function(row) {
                                var category = catList;
                                if(row['type'] == 'EXPENSE') {
                                    category = catExp;
                                }

                                var data = {
                                    no:$scope.inputFhr.length+1,
                                    cash_id: row['cash_id'],
                                    header_id:0,
                                    ref_no:row['ref_no'],
                                    category_id:row['category_id'],
                                    payment_id : row['payment_id'],
                                    sub_amount: 0,
                                    tax: 0,
                                    service_charge: 0,
                                    amount : row['amount'],
                                    remarks :row['remarks'],
                                    cash_date:row['cash_date'],
                                    outlet_id:row['outlet_id'],
                                    type: row['type'],
                                    categoryList : category,
                                    unpaid:row['unpaid']
                                }
                                $scope.inputFhr.push(data);
                            })
                        });
                    });
                });
            }

            $scope.changeType = function(row) {
                var type = row.type;
                row.category_id = type === 'EXPENSE' ? 2 : 1;
                loadCategoryLists().then(function(categories) {
                    if (row.type === type) row.categoryList = type === 'EXPENSE' ? categories.expense : categories.income;
                });
            }

            $scope.toggleFhrDetails = function(row) {
                if(!row) return;
                row._expanded = !row._expanded;
                if(!row._expanded) return;
                if(row._breakdownLoaded || row._breakdownLoading) return;

                row._breakdownLoading = true;
                row._breakdownError = null;
                row._breakdown = null;

                var outlet = $scope.model.outlet;
                var url = "php/get_reportdata.php?f=getExternalFhrBreakdown&outlet=" + outlet +
                    "&cash_id=" + (row.cash_id || 0) +
                    "&ref_no=" + encodeURIComponent(row.ref_no || '');

                $http.get(url).success(function(data) {
                    row._breakdown = data;
                    row._breakdownLoaded = true;
                    row._breakdownLoading = false;
                    if(!data || data.success !== 1) {
                        row._breakdownError = (data && (data.message || data.error)) ? (data.message || data.error) : 'Gagal load detail.';
                    }
                }).error(function() {
                    row._breakdownLoading = false;
                    row._breakdownError = 'Gagal load detail.';
                });
            };

            $scope.saveData = function () {
                var outlet = $scope.model.outlet;
                var tab = $scope.tab;
                var mode = reportModeParam();
                if (!outlet || !$scope.model.period || $scope.externalSaving || (tab === 0 && ($scope.externalLoading || $scope.externalError))) return;

                var mo = $scope.model.period.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var strDate = $scope.model.period.getFullYear() +"-"+mo;
                var endpoint = "saveExternal";
                var payload = { input: $scope.input };
                if (tab === 0 && mode === 'adjusted') {
                    endpoint = "saveExternalAdjusted";
                    angular.forEach($scope.input, function(row) {
                        row.exclude_from_cashflow_profit = row.include_adjusted ? 0 : 1;
                    });
                }
                if($scope.tab === 0 || $scope.bankOnly) {
                    var missingCategory = false;
                    angular.forEach($scope.input, function(row) {
                        if (row && row.ref_no && row.type === 'EXPENSE' && !parseInt(row.category_id || 0, 10)) {
                            missingCategory = true;
                        }
                    });
                    if (missingCategory) {
                        toaster.pop('warning', 'Kategori belum lengkap', 'Pilih kategori untuk semua transaksi expense sebelum menyimpan.');
                        return;
                    }
                }
                if($scope.tab === 1) {
                    endpoint = "saveExternalFhrEdits";
                    payload = { input: $scope.inputFhr };
                }

                var isAdjustedInput = endpoint === 'saveExternalAdjusted';
                payload.input = payload.input.filter(function(row) {
                    return row && (row.cash_id || String(row.ref_no || '').trim()
                        || (isAdjustedInput && (Number(row.amount || 0) !== 0 || String(row.remarks || '').trim())));
                }).map(function(row) {
                    return angular.extend({}, row, { cash_date: formatDateYMD(row.cash_date) });
                });
                if (isAdjustedInput) {
                    var invalidDateRow = payload.input.find(function(row) {
                        return !row.cash_id && row.cash_date.slice(0, 7) !== strDate;
                    });
                    if (invalidDateRow) {
                        toaster.pop('warning', 'Tanggal belum sesuai',
                            'Tanggal transaksi baru di baris ' + invalidDateRow.no + ' harus berada dalam periode yang dipilih.');
                        return;
                    }
                }
                $scope.externalSaving = true;
                $http({
                    method: 'POST',
                    url: "php/get_reportdata.php?f=" + endpoint + "&outlet=" + outlet+"&user="+$scope.user.id+"&date="+strDate,
                    headers: {'Content-Type': 'application/json;charset=utf-8'},
                    data: payload
                })
                    .success(function (data) {
                        $scope.externalSaving = false;
                        if (!data || data.success !== 1) {
                            toaster.pop(
                                'error',
                                'Gagal menyimpan',
                                data && (data.message || data.error)
                                    ? (data.message || data.error)
                                    : 'Perubahan tidak tersimpan. Silakan coba lagi.'
                            );
                            return;
                        }
                        toaster.pop('success', 'Success', 'Data tersimpan');
                        if ($scope.model.outlet !== outlet || selectedPeriodString() !== strDate || $scope.tab !== tab || reportModeParam() !== mode) return;
                        $scope.somechanges = false;
                        if ($scope.bankOnly) {
                            $scope.bcaImport.expensesReady = false;
                            $scope.input = [];
                        }
                        $scope.changeOutlet();
                })
                    .error(function (data, status) {
                        $scope.externalSaving = false;
                        toaster.pop(
                            'error',
                            'Gagal menyimpan',
                            data && (data.message || data.error)
                                ? (data.message || data.error)
                                : 'Server gagal menyimpan perubahan (HTTP ' + status + ').'
                        );
                });

            }



        }]);
