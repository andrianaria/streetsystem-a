angular.module("RollRock").filter("capitalize", function () {
    return function (input) {
        return !!input
            ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase()
            : "";
    };
});
angular.module("RollRock").controller("CashFlowController", [
    "$scope",
    "$http",
    "$resource",
    "$modal",
    "toaster",
    "$window",
    "$timeout",
    "$state",
    function (
        $scope,
        $http,
        $resource,
        $modal,
        toaster,
        $window,
        $timeout,
        $state,
    ) {
        $scope.suppliers = [];
            $scope.model = {
            outlet: null,
            period: new Date(),
            reportMode: "original",
        };
        $scope.downloadMenuOpen = false;
        $scope.searchCashFlow = searchCashFlow;
        $scope.dateOptions1 = {
            formatYear: "yy",
            initDate: null,
            startingDay: 1,
            minMode: "month",
            datepickerMode: "'month'",
        };
            $scope.option = 0;
            $scope.Math = Math;
            $scope.typeList = ["INCOME", "EXPENSE"];
            $scope.reportModeList = [
                { id: "original", name: "Laporan Asli" },
                { id: "adjusted", name: "Laporan Adjusted" },
            ];
            $scope.isSuperAdmin = function () {
                return $scope.user && String($scope.user.role_id) === "1";
            };
        $scope.salesDetail = {
            dateStart: null,
            dateEnd: null,
            page: 1,
            pageSize: 25,
            total: 0,
            totalPages: 1,
            periodKey: null,
        };
        $scope.openModelStartDate = function ($event) {
            $event.preventDefault();
            $event.stopPropagation();
            $timeout(function () {
                $scope.datepicker = { openedModel: true };
            }, 50);
        };

        $scope.openSalesDetailDate = function ($event, field) {
            $event.preventDefault();
            $event.stopPropagation();
            $timeout(function () {
                $scope.salesDetailDatepicker = {};
                $scope.salesDetailDatepicker[field] = true;
            }, 50);
        };

        activate();
        function activate() {
            $scope.qcksearch = {
                query: "",
                transaction: "",
            };
            $scope.input = [];
            $scope.transactions = [];
            $scope.cashFlowDetail = {
                visible: false,
                loaded: false,
                loading: false,
                error: null,
                resetCategoryId: null,
                resetSaving: false,
            };
            $scope.pettyCash = {
                summary: {},
                daily: [],
                details: [],
                loading: false,
                error: null,
                batchCategoryId: null,
                batchSaving: false,
            };
            $scope.commissionFee = {
                summary: {},
                byCategory: [],
                daily: [],
                details: [],
                loading: false,
                error: null,
            };
            $scope.flowee = {
                loading: false,
                saving: false,
                sendingPettyCash: false,
                sendingGrabFee: false,
                error: null,
                lastResult: null,
                config: {
                    api_base_url: "",
                    api_key: "",
                    has_api_key: 0,
                    api_key_masked: "",
                    petty_cash_account_code: "",
                    grab_fee_account_code: "",
                    petty_cash_category_source: "operational",
                    grab_fee_category_source: "operational",
                    petty_cash_payment_source: "petty_cash",
                    grab_fee_payment_source: "grab",
                    is_active: 1,
                    category_accounts: [],
                },
            };
            $scope.expenseCategories = [];
            $scope.cashFlowCategories = [];
            $scope.endingReconciliation = null;
            $scope.endingReconciliationLoading = false;
            $scope.endingReconciliationError = null;
            $scope.endingReconciliationCache = {};
            $scope.model.cash_date = new Date();
            //$scope.type = 'INCOME';
            $scope.user_role = [];
            $http.get("php/get_user.php").success(function (user) {
                // you will get user data only when session is valid.
                $scope.user = user;
                if ($scope.user == null || $scope.user.id == null) {
                    $state.go("app.login");
                }
                loadExpenseCategories();
                loadCashFlowCategories();
                var url = "php/get_outlet.php";
                console.log(url);
                $scope.outletList = [];
                $http.get(url).success(function (data) {
                    if ($scope.user.role_id == "1") {
                        $scope.outletList = data.records;
                    } else {
                        var res = $scope.user.outlet_id.split(",");
                        angular.forEach(res, function (outlet) {
                            angular.forEach(data.records, function (row) {
                                if (row.id == outlet) {
                                    $scope.outletList.push(row);
                                }
                            });
                        });
                    }
                    if ($scope.outletList.length) {
                        $scope.model.outlet = $scope.outletList[0].id;
                        $scope.changeOutlet();
                    }
                });
            });
        }

        function searchCashFlow(item) {
            if ($scope.qcksearch.query != null) {
                var query = $scope.qcksearch.query.toLowerCase();
                var ref_no = "";
                if (item.ref_no != null)
                    ref_no = item.ref_no.toString().toLowerCase();
                var category_name = "";
                if (item.category_name != null)
                    category_name = item.category_name.toString().toLowerCase();
                var remarks = "";
                if (item.remarks != null)
                    remarks = item.remarks.toString().toLowerCase();
                var stringSearch = ref_no + category_name + remarks;
                if (!(stringSearch.indexOf(query) != -1)) {
                    return false;
                }
            }
            return true;
        }

        function loadExpenseCategories() {
            $http.get("php/get_reportdata.php?f=readExpense").success(function (data) {
                $scope.expenseCategories = data && data.records ? data.records : [];
                ensureFloweeCategoryAccounts();
            });
        }

        function loadCashFlowCategories() {
            $http.get("php/get_reportdata.php?f=readIncomeExpense").success(function (data) {
                var categories = [];
                angular.forEach(data && data.income ? data.income : [], function (cat) {
                    categories.push({ id: parseInt(cat.id, 10), name: cat.name, type: "INCOME" });
                });
                angular.forEach(data && data.expense ? data.expense : [], function (cat) {
                    categories.push({ id: parseInt(cat.id, 10), name: cat.name, type: "EXPENSE" });
                });
                $scope.cashFlowCategories = categories;
            });
        }

        function ensureFloweeCategoryAccounts() {
            if (!$scope.flowee || !$scope.flowee.config) return;
            var existing = {};
            angular.forEach($scope.flowee.config.category_accounts || [], function (row) {
                existing[parseInt(row.category_id || row.id || 0, 10)] = row.account_code || "";
            });
            $scope.flowee.config.category_accounts = [];
            angular.forEach($scope.expenseCategories || [], function (cat) {
                var categoryId = parseInt(cat.id || cat.category_id || 0, 10);
                if (!categoryId) return;
                $scope.flowee.config.category_accounts.push({
                    category_id: categoryId,
                    category_name: cat.name || cat.category_name || "",
                    account_code: existing[categoryId] || "",
                });
            });
        }

        $scope.canEditAdjustedCashFlow = function (row) {
            return (
                getReportModeParam() === "adjusted" &&
                row &&
                row.type === "EXPENSE" &&
                row.cash_id > 0 &&
                row.category_id != 1
            );
        };

        $scope.isNotAdmin = function () {
            if ($scope.user && $scope.user.role_id != "1") {
                return true;
            } else {
                return false;
            }
        };

        $scope.changeOutlet = function () {
            if ($scope.option == 1) {
                getReportData();
            } else if ($scope.option == 2) {
                getTransactionData();
            } else if ($scope.option == 3) {
                getPettyCashFlowData();
            } else if ($scope.option == 4) {
                getCommissionFeeDetailData();
            } else if ($scope.option == 0) {
                getCashData();
            }
        };

        $scope.openOption = function (item) {
            $scope.option = item;
            $scope.downloadMenuOpen = false;
            $scope.changeOutlet();
        };

        function getStrDate(month, year) {
            var mo = month + 1;
            if (mo < 10) {
                mo = "0" + mo;
            }
            var strDate = year + "-" + mo;
            return strDate;
        }

        function getReportModeParam() {
            if (!$scope.isSuperAdmin()) {
                $scope.model.reportMode = "original";
                return "original";
            }
            return $scope.model.reportMode === "adjusted" ? "adjusted" : "original";
        }

        function getCurrentPeriodKey() {
            return getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear()
            );
        }

        function loadFloweeOutletConfig() {
            if (!$scope.isSuperAdmin() || !$scope.model || !$scope.model.outlet) {
                return;
            }
            $scope.flowee.loading = true;
            $scope.flowee.error = null;
            $http
                .get(
                    "php/get_reportdata.php?f=getFloweeOutletConfig&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id
                )
                .success(function (data) {
                    $scope.flowee.loading = false;
                    if (data && data.success && data.config) {
                        $scope.flowee.config = angular.extend($scope.flowee.config, data.config);
                        $scope.flowee.config.api_key = "";
                        ensureFloweeCategoryAccounts();
                    } else {
                        $scope.flowee.error = data && data.message ? data.message : "Konfigurasi Flowee tidak dapat dimuat.";
                    }
                })
                .error(function () {
                    $scope.flowee.loading = false;
                    $scope.flowee.error = "Konfigurasi Flowee tidak dapat dimuat.";
                });
        }

        $scope.saveFloweeOutletConfig = function () {
            if (!$scope.isSuperAdmin()) return;
            $scope.flowee.saving = true;
            $scope.flowee.error = null;
            $scope.flowee.lastResult = null;
            $http
                .post(
                    "php/get_reportdata.php?f=saveFloweeOutletConfig&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id,
                    $scope.flowee.config
                )
                .success(function (data) {
                    $scope.flowee.saving = false;
                    if (data && data.success) {
                        if (data.config) {
                            $scope.flowee.config = angular.extend($scope.flowee.config, data.config);
                            $scope.flowee.config.api_key = "";
                            ensureFloweeCategoryAccounts();
                        }
                        toaster.pop("success", "Success", data.message || "Konfigurasi Flowee tersimpan.");
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menyimpan konfigurasi Flowee.");
                    }
                })
                .error(function () {
                    $scope.flowee.saving = false;
                    toaster.pop("error", "Error", "Gagal menyimpan konfigurasi Flowee.");
                });
        };

        $scope.sendFloweeExpense = function (floweeType) {
            if (!$scope.isSuperAdmin()) return;
            var label = floweeType === "petty_cash" ? "Petty Cash" : "Fee GRAB";
            if (!confirm("Kirim " + label + " periode " + getCurrentPeriodKey() + " ke Flowee?")) {
                return;
            }
            if (floweeType === "petty_cash") {
                $scope.flowee.sendingPettyCash = true;
            } else {
                $scope.flowee.sendingGrabFee = true;
            }
            $scope.flowee.lastResult = null;
            $http
                .post(
                    "php/get_reportdata.php?f=sendFloweeExpense&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id +
                    "&date=" +
                    getCurrentPeriodKey() +
                    "&mode=" +
                    getReportModeParam(),
                    { flowee_type: floweeType }
                )
                .success(function (data) {
                    $scope.flowee.sendingPettyCash = false;
                    $scope.flowee.sendingGrabFee = false;
                    $scope.flowee.lastResult = data || null;
                    if (data && data.success) {
                        toaster.pop("success", "Success", data.message || "Data berhasil dikirim ke Flowee.");
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Gagal kirim ke Flowee.");
                    }
                })
                .error(function () {
                    $scope.flowee.sendingPettyCash = false;
                    $scope.flowee.sendingGrabFee = false;
                    toaster.pop("error", "Error", "Gagal kirim ke Flowee.");
                });
        };

        function getReportData() {
            var outlet = $scope.model.outlet;
            $scope.input = [];
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=getSummaryData&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam() +
                "&_=" + new Date().getTime();
            console.log(url);
            $http.get(url).success(function (data) {
                console.dir(data);
            $scope.income = data.income;
            $scope.expense = data.expense;
            $scope.fee = data.fee;
            $scope.sales_channel_source = data.sales_channels || [];
            computeTotal();
            });
        }

        function getCashData() {
            var outlet = $scope.model.outlet;
            $scope.input = [];
            $scope.total = 0;
            $scope.qcksearch.query = "";
            $scope.cashFlowDetail.visible = false;
            $scope.cashFlowDetail.loaded = false;
            $scope.cashFlowDetail.loading = false;
            $scope.cashFlowDetail.error = null;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            getEndingReconciliation(outlet, strDate);
            $scope.cashFlowDetail.visible = true;
            loadCashFlowRows(false);
        }

        function loadCashFlowRows(force) {
            if (!force && ($scope.cashFlowDetail.loaded || $scope.cashFlowDetail.loading)) {
                return;
            }
            var outlet = $scope.model.outlet;
            $scope.input = [];
            $scope.total = 0;
            $scope.cashFlowDetail.loading = true;
            $scope.cashFlowDetail.error = null;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=getCashFlowData&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam() +
                "&_=" + new Date().getTime();
            console.log(url);

            $http.get(url).success(function (data) {
                $scope.cashFlowDetail.loading = false;
                $scope.cashFlowDetail.loaded = true;
                var externalData = data.records;
                $scope.total = 0;

                angular.forEach(externalData, function (row) {
                    var ref_no = row["ref_no"];

                    if (row["type"] == "INCOME") {
                        $scope.total += row["amount"];
                        if (row["header_id"] != 0) {
                            ref_no = "OMZET " + row["cash_date"];
                        }
                    } else if (row["type"] == "EXPENSE") {
                        $scope.total -= row["amount"];
                    }

                    var data = {
                        no: $scope.input.length + 1,
                        cash_id: row["cash_id"],
                        header_id: row["header_id"],
                        ref_no: ref_no,
                        category_id: row["category_id"],
                        payment_id: row["payment_id"],
                        sub_amount: row["sub_amount"],
                        tax: row["tax"],
                        service_charge: row["service_charge"],
                        amount: row["amount"],
                        _savedAmount: parseFloat(row["amount"] || 0) || 0,
                        remarks: row["remarks"],
                        cash_date: row["cash_date"],
                        outlet_id: row["outlet_id"],
                        type: row["type"],
                        category_name: row["category_name"],
                        payment_name: row["payment_name"],
                        unpaid: row["unpaid"],
                        exclude_from_cashflow_profit: row["exclude_from_cashflow_profit"],
                        total: $scope.total,
                    };

                    $scope.input.push(data);
                });
            }).error(function () {
                $scope.cashFlowDetail.loading = false;
                $scope.cashFlowDetail.loaded = false;
                $scope.cashFlowDetail.error = "Detail transaksi cash flow tidak dapat dimuat.";
            });
        }

        $scope.toggleCashFlowDetail = function () {
            $scope.cashFlowDetail.visible = !$scope.cashFlowDetail.visible;
            if ($scope.cashFlowDetail.visible) {
                loadCashFlowRows(false);
            }
        };

        $scope.toggleMassCashFlowEdit = function () {
            if (!$scope.isSuperAdmin()) return;
            $scope.cashFlowDetail.massEdit = !$scope.cashFlowDetail.massEdit;
            angular.forEach($scope.input || [], function (row) {
                if (!$scope.cashFlowDetail.massEdit) return;
                row._massEditOriginalCategoryId = parseInt(row.category_id || 0, 10);
                row._massEditOriginalPaymentId = parseInt(row.payment_id || 0, 10);
                row._massEditOriginalRefNo = row.ref_no || "";
                row._massEditOriginalRemarks = row.remarks || "";
            });
        };

        $scope.saveMassCashFlowMetadata = function (row) {
            if (!$scope.isSuperAdmin() || !$scope.cashFlowDetail.massEdit || !row || !row.cash_id) return;
            var categoryId = parseInt(row.category_id || 0, 10);
            var remarks = row.remarks || "";
            var originalCategoryId = parseInt(row._massEditOriginalCategoryId || row.category_id || 0, 10);
            var originalRemarks = row._massEditOriginalRemarks == null ? "" : row._massEditOriginalRemarks;
            if (categoryId <= 0 || (categoryId === originalCategoryId && remarks === originalRemarks)) return;
            if (row.massEditSaving) return;
            row.massEditSaving = true;
            var url = "php/get_reportdata.php?f=updateCashFlowMetadata&outlet=" +
                encodeURIComponent($scope.model.outlet) +
                "&user=" + encodeURIComponent($scope.user.id) +
                "&mode=" + encodeURIComponent(getReportModeParam());
            $http.post(url, {
                cash_id: row.cash_id,
                header_id: row.header_id || 0,
                cash_date: row.cash_date || "",
                payment_id: row._massEditOriginalPaymentId || row.payment_id || 0,
                original_ref_no: row._massEditOriginalRefNo || row.ref_no || "",
                category_id: categoryId,
                original_category_id: originalCategoryId,
                remarks: remarks,
            }).success(function (data) {
                if (data && data.success) {
                    row._massEditOriginalCategoryId = categoryId;
                    row._massEditOriginalRemarks = remarks;
                    angular.forEach($scope.cashFlowCategories || [], function (cat) {
                        if (parseInt(cat.id, 10) === categoryId) row.category_name = cat.name;
                    });
                    toaster.pop("success", "Success", "Kategori dan deskripsi tersimpan.");
                } else {
                    toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menyimpan perubahan.");
                }
                row.massEditSaving = false;
            }).error(function () {
                row.massEditSaving = false;
                toaster.pop("error", "Error", "Gagal menyimpan perubahan.");
            });
        };

        function endingReconciliationCacheKey(outlet, strDate) {
            return [outlet, strDate, getReportModeParam()].join("|");
        }

        function clearEndingReconciliationCache() {
            $scope.endingReconciliationCache = {};
        }

        function getEndingReconciliation(outlet, strDate, force) {
            var cacheKey = endingReconciliationCacheKey(outlet, strDate);
            if (!force && $scope.endingReconciliationCache[cacheKey]) {
                $scope.endingReconciliation = $scope.endingReconciliationCache[cacheKey];
                $scope.endingReconciliationError = null;
                $scope.endingReconciliationLoading = false;
                return;
            }
            $scope.endingReconciliation = null;
            $scope.endingReconciliationError = null;
            $scope.endingReconciliationLoading = true;
            var url =
                "php/get_reportdata.php?f=getCashFlowEndingReconciliation&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam() +
                "&_ts=" + Date.now();
            $http.get(url, {cache: false}).success(function (data) {
                $scope.endingReconciliationLoading = false;
                $scope.endingReconciliation = data || null;
                $scope.endingReconciliationCache[cacheKey] = $scope.endingReconciliation;
                if ($scope.cashFlowDetail && $scope.cashFlowDetail.visible) {
                    recalculateCashFlowRows();
                }
            }).error(function () {
                $scope.endingReconciliationLoading = false;
                $scope.endingReconciliationError = "Rekonsiliasi saldo akhir tidak dapat dimuat.";
            });
        }

        function applyConfirmedBankMutations(ids) {
            if (!$scope.endingReconciliation || !$scope.endingReconciliation.unrecorded_bank_expense_details) {
                return;
            }
            var idMap = {};
            angular.forEach(ids || [], function (id) {
                idMap[String(id)] = true;
            });
            var removedAmount = 0;
            var removedCount = 0;
            $scope.endingReconciliation.unrecorded_bank_expense_details =
                $scope.endingReconciliation.unrecorded_bank_expense_details.filter(
                    function (detail) {
                        if (idMap[String(detail.id)]) {
                            removedAmount += parseFloat(detail.amount || 0);
                            removedCount++;
                            return false;
                        }
                        return true;
                    }
                );
            if (removedCount > 0) {
                $scope.endingReconciliation.unrecorded_bank_expense =
                    Math.max(0, parseFloat($scope.endingReconciliation.unrecorded_bank_expense || 0) - removedAmount);
                $scope.endingReconciliation.unrecorded_bank_expense_count =
                    Math.max(0, parseInt($scope.endingReconciliation.unrecorded_bank_expense_count || 0, 10) - removedCount);
                $scope.endingReconciliation.complete_ending_balance =
                    parseFloat($scope.endingReconciliation.complete_ending_balance || 0) - removedAmount;
                $scope.endingReconciliation.difference =
                    parseFloat($scope.endingReconciliation.system_ending_balance || 0) -
                    parseFloat($scope.endingReconciliation.complete_ending_balance || 0);
                $scope.endingReconciliation.selectedUnrecorded = false;
            }
        }

        function selectedUnrecordedRows() {
            var rows = [];
            angular.forEach(
                ($scope.endingReconciliation && $scope.endingReconciliation.unrecorded_bank_expense_details) || [],
                function (row) {
                    if (row._selected && row.id) rows.push(row);
                }
            );
            return rows;
        }

        $scope.selectedUnrecordedCount = function () {
            return selectedUnrecordedRows().length;
        };

        $scope.toggleSelectAllUnrecorded = function () {
            var selected = !!($scope.endingReconciliation && $scope.endingReconciliation.selectedUnrecorded);
            angular.forEach(
                ($scope.endingReconciliation && $scope.endingReconciliation.unrecorded_bank_expense_details) || [],
                function (row) {
                    if (!row.confirming && row.id) row._selected = selected;
                }
            );
        };

        $scope.confirmBankMutationReconciled = function (row) {
            var mutationId = row && (row.id || row.mutation_id);
            if (!mutationId) {
                toaster.pop(
                    "error",
                    "Error",
                    "ID mutasi tidak ditemukan. Refresh halaman lalu coba lagi."
                );
                return;
            }
            if (row.confirming) return;

            var ok = $window.confirm(
                "Tandai mutasi ini sudah dimasukkan ke cash flow?"
            );
            if (!ok) {
                return;
            }

            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear()
            );
            var url =
                "php/get_reportdata.php?f=confirmBankMutationReconciled&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&id=" +
                encodeURIComponent(mutationId);
            row.confirming = true;
            $http
                .get(url)
                .success(function (data) {
                    row.confirming = false;
                    if (data && data.success) {
                        toaster.pop(
                            "success",
                            "Success",
                            data.message || "Mutasi sudah dikonfirmasi."
                        );
                        applyConfirmedBankMutations([mutationId]);
                    } else {
                        toaster.pop(
                            "error",
                            "Error",
                            data && data.message
                                ? data.message
                                : "Gagal confirm mutasi."
                        );
                    }
                })
                .error(function () {
                    row.confirming = false;
                    toaster.pop("error", "Error", "Gagal confirm mutasi.");
                });
        };

        $scope.confirmSelectedBankMutationsReconciled = function () {
            var rows = selectedUnrecordedRows();
            if (!rows.length) {
                toaster.pop("warning", "Belum ada pilihan", "Pilih mutasi yang mau dikonfirmasi.");
                return;
            }
            var ok = $window.confirm(
                "Tandai " + rows.length + " mutasi terpilih sudah dimasukkan ke cash flow?"
            );
            if (!ok) return;

            var ids = rows.map(function (row) { return row.id; });
            angular.forEach(rows, function (row) { row.confirming = true; });
            $scope.confirmingSelectedBankMutations = true;
            var url =
                "php/get_reportdata.php?f=confirmBankMutationReconciled&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id;
            $http.post(url, { ids: ids })
                .success(function (data) {
                    $scope.confirmingSelectedBankMutations = false;
                    angular.forEach(rows, function (row) { row.confirming = false; });
                    if (data && data.success) {
                        toaster.pop(
                            "success",
                            "Success",
                            data.message || "Mutasi terpilih sudah dikonfirmasi."
                        );
                        applyConfirmedBankMutations(ids);
                    } else {
                        toaster.pop(
                            "error",
                            "Error",
                            data && data.message ? data.message : "Gagal confirm mutasi terpilih."
                        );
                    }
                })
                .error(function () {
                    $scope.confirmingSelectedBankMutations = false;
                    angular.forEach(rows, function (row) { row.confirming = false; });
                    toaster.pop("error", "Error", "Gagal confirm mutasi terpilih.");
                });
        };

        $scope.setCashFlowReportExclusion = function (row, excluded) {
            return setCashFlowReportExclusion(row, excluded, {});
        };

        $scope.setPettyCashReportExclusion = function (detail, dailyRow, excluded) {
            return setCashFlowReportExclusion(detail, excluded, {
                source: "pettyCash",
                dailyRow: dailyRow,
            });
        };

        $scope.batchSetPettyCashCategoryAdjusted = function (excluded) {
            if (getReportModeParam() !== "adjusted") {
                return;
            }
            var categoryId = parseInt($scope.pettyCash.batchCategoryId || 0, 10);
            if (!categoryId) {
                toaster.pop("warning", "Pilih kategori", "Pilih kategori petty cash dulu.");
                return;
            }
            var categoryName = "";
            angular.forEach($scope.expenseCategories || [], function (cat) {
                if (parseInt(cat.id || 0, 10) === categoryId) {
                    categoryName = cat.name;
                }
            });
            var message = excluded
                ? "Keluarkan semua petty cash kategori " + (categoryName || "ini") + " dari laporan adjusted?"
                : "Masukkan kembali semua petty cash kategori " + (categoryName || "ini") + " ke laporan adjusted?";
            if (!$window.confirm(message)) {
                return;
            }

            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear()
            );
            $scope.pettyCash.batchSaving = true;
            var url =
                "php/get_reportdata.php?f=batchSetAdjustedPettyCashExclusionByCategory&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate;
            $http
                .post(url, {
                    category_id: categoryId,
                    excluded: excluded ? 1 : 0,
                })
                .success(function (data) {
                    $scope.pettyCash.batchSaving = false;
                    if (data && data.success) {
                        toaster.pop(
                            "success",
                            "Success",
                            (data.message || "Batch adjusted berhasil.") +
                                " " +
                                (data.updated || 0) +
                                " transaksi terupdate."
                        );
                        refreshAdjustedCashFlowViews();
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Batch adjusted gagal.");
                    }
                })
                .error(function () {
                    $scope.pettyCash.batchSaving = false;
                    toaster.pop("error", "Error", "Batch adjusted gagal.");
                });
        };

        $scope.batchResetAdjustedAmountByCategory = function () {
            if (getReportModeParam() !== "adjusted") {
                return;
            }
            var categoryId = parseInt($scope.cashFlowDetail.resetCategoryId || 0, 10);
            if (!categoryId) {
                toaster.pop("warning", "Pilih kategori", "Pilih kategori yang mau di-reset amount-nya.");
                return;
            }
            var categoryName = "";
            angular.forEach($scope.expenseCategories || [], function (cat) {
                if (parseInt(cat.id || 0, 10) === categoryId) {
                    categoryName = cat.name;
                }
            });
            if (!$window.confirm("Reset amount semua transaksi kategori " + (categoryName || "ini") + " sesuai laporan asli? Transaksi manual adjusted tanpa data asli tidak ikut berubah.")) {
                return;
            }

            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear()
            );
            $scope.cashFlowDetail.resetSaving = true;
            var url =
                "php/get_reportdata.php?f=batchResetAdjustedAmountByCategory&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate;
            $http
                .post(url, {
                    category_id: categoryId,
                })
                .success(function (data) {
                    $scope.cashFlowDetail.resetSaving = false;
                    if (data && data.success) {
                        toaster.pop(
                            "success",
                            "Success",
                            (data.message || "Amount adjusted berhasil di-reset.") +
                                " " +
                                (data.updated || 0) +
                                " transaksi terupdate."
                        );
                        refreshAdjustedCashFlowViews();
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Reset amount adjusted gagal.");
                    }
                })
                .error(function () {
                    $scope.cashFlowDetail.resetSaving = false;
                    toaster.pop("error", "Error", "Reset amount adjusted gagal.");
                });
        };

        function setCashFlowReportExclusion(row, excluded, options) {
            if (!row || !row.cash_id) {
                return;
            }
            options = options || {};

            var message = excluded
                ? "Keluarkan transaksi ini dari laporan adjusted? Data asli tetap tidak berubah."
                : "Masukkan kembali transaksi ini ke laporan adjusted?";
            if (!$window.confirm(message)) {
                return;
            }

            var url =
                "php/get_reportdata.php?f=setCashFlowReportExclusion&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&mode=" +
                getReportModeParam();
            $http
                .post(url, {
                    cash_id: row.cash_id,
                    excluded: excluded ? 1 : 0,
                })
                .success(function (data) {
                    if (data && data.success) {
                        toaster.pop(
                            "success",
                            "Success",
                            data.message || "Status transaksi berhasil diubah."
                        );
                        if (options.source === "pettyCash") {
                            applyPettyCashExclusionLocally(
                                options.dailyRow,
                                row,
                                excluded
                            );
                        } else {
                            applyCashFlowExclusionLocally(row, excluded);
                        }
                    } else {
                        toaster.pop(
                            "error",
                            "Error",
                            data && data.message
                                ? data.message
                                : "Gagal mengubah status transaksi."
                        );
                    }
                })
                .error(function () {
                    toaster.pop(
                        "error",
                        "Error",
                        "Gagal mengubah status transaksi."
                    );
                });
        }

        function applyCashFlowExclusionLocally(row, excluded) {
            if (!row) {
                return;
            }
            var wasExcluded = parseInt(row.exclude_from_cashflow_profit || 0, 10) === 1;
            if ((excluded && wasExcluded) || (!excluded && !wasExcluded)) {
                return;
            }

            var amount = parseFloat(row.amount || 0) || 0;
            var systemDelta = row.type === "INCOME"
                ? (excluded ? -amount : amount)
                : (excluded ? amount : -amount);
            row.exclude_from_cashflow_profit = excluded ? 1 : 0;

            if ($scope.cashFlowDetail && $scope.cashFlowDetail.visible && excluded) {
                $scope.input = ($scope.input || []).filter(function (item) {
                    return String(item.cash_id) !== String(row.cash_id);
                });
                recalculateCashFlowRows();
            }

            if ($scope.endingReconciliation && systemDelta !== 0) {
                $scope.endingReconciliation.system_ending_balance =
                    (parseFloat($scope.endingReconciliation.system_ending_balance || 0) || 0) +
                    systemDelta;
                $scope.endingReconciliation.difference =
                    (parseFloat($scope.endingReconciliation.difference || 0) || 0) +
                    systemDelta;
            }
        }

        function applyPettyCashExclusionLocally(dailyRow, detail, excluded) {
            if (!dailyRow || !detail) {
                return;
            }
            var wasExcluded = parseInt(detail.exclude_from_cashflow_profit || 0, 10) === 1;
            if ((excluded && wasExcluded) || (!excluded && !wasExcluded)) {
                dailyRow.showDetails = false;
                return;
            }

            var amount = parseFloat(detail.amount || 0) || 0;
            var delta = excluded ? -amount : amount;
            dailyRow.total_expense_cash = (parseFloat(dailyRow.total_expense_cash || 0) || 0) + delta;
            dailyRow.expense_rows = Math.max(0, (parseInt(dailyRow.expense_rows || 0, 10) || 0) + (excluded ? -1 : 1));
            dailyRow.net_cash_flow = (parseFloat(dailyRow.net_cash_flow || 0) || 0) - delta;
            angular.forEach($scope.pettyCash.daily || [], function (row) {
                if (row.cash_date >= dailyRow.cash_date) {
                    row.running_cash_balance = (parseFloat(row.running_cash_balance || 0) || 0) - delta;
                }
            });

            if ($scope.pettyCash && $scope.pettyCash.summary) {
                $scope.pettyCash.summary.total_expense_cash = (parseFloat($scope.pettyCash.summary.total_expense_cash || 0) || 0) + delta;
                $scope.pettyCash.summary.expense_rows = Math.max(0, (parseInt($scope.pettyCash.summary.expense_rows || 0, 10) || 0) + (excluded ? -1 : 1));
                $scope.pettyCash.summary.net_cash_flow = (parseFloat($scope.pettyCash.summary.net_cash_flow || 0) || 0) - delta;
                $scope.pettyCash.summary.calculated_cash_end = (parseFloat($scope.pettyCash.summary.calculated_cash_end || 0) || 0) - delta;
                $scope.pettyCash.summary.cash_difference = (parseFloat($scope.pettyCash.summary.last_cash_end || 0) || 0) - (parseFloat($scope.pettyCash.summary.calculated_cash_end || 0) || 0);
            }

            if ($scope.endingReconciliation) {
                var systemDelta = excluded ? amount : -amount;
                $scope.endingReconciliation.system_ending_balance = (parseFloat($scope.endingReconciliation.system_ending_balance || 0) || 0) + systemDelta;
                $scope.endingReconciliation.difference = (parseFloat($scope.endingReconciliation.difference || 0) || 0) + systemDelta;
            }

            if ($scope.cashFlowDetail && $scope.cashFlowDetail.visible) {
                if (excluded) {
                    $scope.input = ($scope.input || []).filter(function (row) {
                        return String(row.cash_id) !== String(detail.cash_id);
                    });
                    recalculateCashFlowRows();
                } else {
                    loadCashFlowRows(true);
                }
            }

            detail.exclude_from_cashflow_profit = excluded ? 1 : 0;
            dailyRow.showDetails = false;
            dailyRow.detail_loaded = 0;
            dailyRow.details = [];
        }

        function recalculateCashFlowRows() {
            var runningTotal = 0;
            angular.forEach($scope.input || [], function (row, index) {
                row.no = index + 1;
                if (row.type === "INCOME") {
                    runningTotal += parseFloat(row.amount || 0) || 0;
                } else if (row.type === "EXPENSE") {
                    runningTotal -= parseFloat(row.amount || 0) || 0;
                }
                row.total = runningTotal;
            });
            $scope.total = runningTotal;
        }

        function refreshAdjustedCashFlowViews() {
            var detailWasVisible =
                $scope.cashFlowDetail && $scope.cashFlowDetail.visible;
            getPettyCashFlowData();
            getReportData();
            getCashData();
            if (detailWasVisible) {
                $scope.cashFlowDetail.visible = true;
                loadCashFlowRows(true);
            }
        }

        $scope.savePettyCashAdjustedCategory = function (detail, dailyRow) {
            if (getReportModeParam() !== "adjusted" || !detail || !detail.cash_id) {
                return;
            }
            detail.savingAdjusted = true;
            var url =
                "php/get_reportdata.php?f=updateAdjustedCashFlowItem&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id;
            $http
                .post(url, {
                    cash_id: detail.cash_id,
                    category_id: detail.category_id,
                    payment_id: detail.payment_id || 1,
                    ref_no: detail.ref_no || "",
                    amount: detail.amount,
                    remarks: detail.remarks || "",
                })
                .success(function (data) {
                    detail.savingAdjusted = false;
                    if (data && data.success) {
                        angular.forEach($scope.expenseCategories || [], function (cat) {
                            if (cat.id == detail.category_id) {
                                detail.category_name = cat.name;
                            }
                        });
                        toaster.pop("success", "Success", "Kategori petty cash adjusted tersimpan.");
                        if ($scope.cashFlowDetail && $scope.cashFlowDetail.visible) {
                            angular.forEach($scope.input || [], function (row) {
                                if (String(row.cash_id) === String(detail.cash_id)) {
                                    row.category_id = detail.category_id;
                                    row.category_name = detail.category_name;
                                }
                            });
                        }
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menyimpan kategori.");
                    }
                })
                .error(function () {
                    detail.savingAdjusted = false;
                    toaster.pop("error", "Error", "Gagal menyimpan kategori.");
                });
        };

        $scope.saveAdjustedCashFlowItem = function (row) {
            if (!$scope.canEditAdjustedCashFlow(row)) {
                return;
            }
            row.savingAdjusted = true;
            var url =
                "php/get_reportdata.php?f=updateAdjustedCashFlowItem&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id;
            $http
                .post(url, {
                    cash_id: row.cash_id,
                    category_id: row.category_id,
                    payment_id: row.payment_id || 1,
                    ref_no: row.ref_no || "",
                    sub_amount: row.sub_amount || 0,
                    tax: row.tax || 0,
                    service_charge: row.service_charge || 0,
                    amount: row.amount,
                    remarks: row.remarks || "",
                })
                .success(function (data) {
                    row.savingAdjusted = false;
                    if (data && data.success) {
                        angular.forEach($scope.expenseCategories, function (cat) {
                            if (cat.id == row.category_id) {
                                row.category_name = cat.name;
                            }
                        });
                        var oldAmount = parseFloat(row._savedAmount || 0) || 0;
                        var newAmount = parseFloat(row.amount || 0) || 0;
                        var amountDelta = newAmount - oldAmount;
                        var systemDelta = row.type === "INCOME" ? amountDelta : -amountDelta;
                        row._savedAmount = newAmount;
                        recalculateCashFlowRows();
                        if ($scope.endingReconciliation && systemDelta !== 0) {
                            $scope.endingReconciliation.system_ending_balance =
                                (parseFloat($scope.endingReconciliation.system_ending_balance || 0) || 0) +
                                systemDelta;
                            $scope.endingReconciliation.difference =
                                (parseFloat($scope.endingReconciliation.difference || 0) || 0) +
                                systemDelta;
                        }
                        toaster.pop("success", "Success", data.message || "Transaksi adjusted tersimpan.");
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menyimpan adjusted.");
                    }
                })
                .error(function () {
                    row.savingAdjusted = false;
                    toaster.pop("error", "Error", "Gagal menyimpan adjusted.");
                });
        };

        $scope.deleteAdjustedCashFlowItem = function (row) {
            if (!$scope.canEditAdjustedCashFlow(row) || !$scope.isSuperAdmin()) return;
            if (!$window.confirm("Hapus transaksi expense ini dari laporan adjusted? Saldo akan dihitung ulang.")) return;
            row.deletingAdjusted = true;
            var url =
                "php/get_reportdata.php?f=deleteAdjustedCashFlowItem&outlet=" +
                encodeURIComponent($scope.model.outlet) +
                "&user=" + encodeURIComponent($scope.user.id);
            $http.post(url, {
                cash_id: row.cash_id,
                header_id: row.header_id || 0,
                payment_id: row._massEditOriginalPaymentId || row.payment_id || 0,
                ref_no: row._massEditOriginalRefNo || row.ref_no || "",
                category_id: row._massEditOriginalCategoryId || row.category_id || 0,
            }).success(function (data) {
                row.deletingAdjusted = false;
                if (data && data.success) {
                    toaster.pop("success", "Success", data.message || "Transaksi adjusted dihapus.");
                    refreshAdjustedCashFlowViews();
                } else {
                    toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menghapus transaksi.");
                }
            }).error(function () {
                row.deletingAdjusted = false;
                toaster.pop("error", "Error", "Gagal menghapus transaksi adjusted.");
            });
        };

        function getPettyCashFlowData() {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            $scope.pettyCash.loading = true;
            $scope.pettyCash.error = null;
            $scope.pettyCash.summary = {};
            $scope.pettyCash.daily = [];
            $scope.pettyCash.details = [];
            var url =
                "php/get_reportdata.php?f=getPettyCashFlowData&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam() +
                "&_=" + new Date().getTime();
            $http.get(url).success(function (data) {
                $scope.pettyCash.loading = false;
                $scope.pettyCash.summary = data && data.summary ? data.summary : {};
                $scope.pettyCash.daily = data && data.daily ? data.daily : [];
                $scope.pettyCash.details = [];
            }).error(function () {
                $scope.pettyCash.loading = false;
                $scope.pettyCash.error = "Data petty cash tidak dapat dimuat.";
            });
        }

        $scope.togglePettyCashDailyDetail = function (row) {
            if (!row) {
                return;
            }
            row.showDetails = !row.showDetails;
            if (!row.showDetails || row.detail_loaded) {
                return;
            }

            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear()
            );
            row.detail_loading = 1;
            var url =
                "php/get_reportdata.php?f=getPettyCashFlowDetails&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&cash_date=" +
                row.cash_date +
                "&mode=" +
                getReportModeParam();
            $http
                .get(url)
                .success(function (data) {
                    row.detail_loading = 0;
                    row.detail_loaded = 1;
                    row.details = data && data.records ? data.records : [];
                })
                .error(function () {
                    row.detail_loading = 0;
                    row.detail_loaded = 1;
                    row.details = [];
                    toaster.pop(
                        "error",
                        "Error",
                        "Detail petty cash tanggal ini tidak dapat dimuat."
                    );
                });
        };

        function getCommissionFeeDetailData() {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            $scope.commissionFee.loading = true;
            $scope.commissionFee.error = null;
            $scope.commissionFee.summary = {};
            $scope.commissionFee.byCategory = [];
            $scope.commissionFee.daily = [];
            $scope.commissionFee.details = [];
            var url =
                "php/get_reportdata.php?f=getCommissionFeeDetailData&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam();
            $http.get(url).success(function (data) {
                $scope.commissionFee.loading = false;
                $scope.commissionFee.summary = data && data.summary ? data.summary : {};
                $scope.commissionFee.byCategory = data && data.by_category ? data.by_category : [];
                $scope.commissionFee.daily = data && data.daily ? data.daily : [];
                $scope.commissionFee.details = data && data.details ? data.details : [];
            }).error(function () {
                $scope.commissionFee.loading = false;
                $scope.commissionFee.error = "Detail fee komisi tidak dapat dimuat.";
            });
        }

        function getTransactionData() {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            if ($scope.salesDetail.periodKey !== strDate) {
                var year = $scope.model.period.getFullYear();
                var month = $scope.model.period.getMonth();
                $scope.salesDetail.dateStart = new Date(year, month, 1);
                $scope.salesDetail.dateEnd = new Date(year, month + 1, 0);
                $scope.salesDetail.page = 1;
                $scope.salesDetail.periodKey = strDate;
            }
            $scope.transactions = [];
            $scope.transactionLoading = true;
            $scope.transactionError = null;
            var url =
                "php/get_reportdata.php?f=getSalesTransactionData&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date_start=" +
                formatSalesDetailDate($scope.salesDetail.dateStart) +
                "&date_end=" +
                formatSalesDetailDate($scope.salesDetail.dateEnd) +
                "&page=" +
                $scope.salesDetail.page +
                "&page_size=" +
                $scope.salesDetail.pageSize;
            $http.get(url).success(function (data) {
                $scope.transactionLoading = false;
                $scope.transactions = (data && data.records) ? data.records : [];
                var pagination = (data && data.pagination) ? data.pagination : {};
                $scope.salesDetail.page = parseInt(pagination.page || 1, 10);
                $scope.salesDetail.pageSize = parseInt(pagination.page_size || $scope.salesDetail.pageSize, 10);
                $scope.salesDetail.total = parseInt(pagination.total || 0, 10);
                $scope.salesDetail.totalPages = parseInt(pagination.total_pages || 1, 10);
            }).error(function () {
                $scope.transactionLoading = false;
                $scope.transactionError = "Detail transaksi tidak dapat dimuat.";
            });
        }

        function formatSalesDetailDate(value) {
            var date = value instanceof Date ? value : new Date(value);
            if (isNaN(date.getTime())) return "";
            var month = date.getMonth() + 1;
            var day = date.getDate();
            return date.getFullYear() + "-" + (month < 10 ? "0" + month : month) + "-" + (day < 10 ? "0" + day : day);
        }

        $scope.applySalesDetailFilter = function () {
            $scope.salesDetail.page = 1;
            getTransactionData();
        };

        $scope.changeSalesDetailPage = function (page) {
            if (page < 1 || page > $scope.salesDetail.totalPages || page === $scope.salesDetail.page) return;
            $scope.salesDetail.page = page;
            getTransactionData();
        };

        $scope.downloadReport = function () {
            var outlet = $scope.model.outlet;
            $scope.input = [];
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=downloadCashFlow&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam();
            document.location.href = url;
        };

        $scope.downloadReportPb1AndServiceCharge = function () {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=downloadCashFlow&variant=pb1_sc&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam();
            document.location.href = url;
        };

        $scope.downloadReportServiceChargeOnly = function () {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=downloadCashFlow&variant=sc_only&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam();
            document.location.href = url;
        };

        $scope.downloadPettyCashFlow = function () {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=downloadPettyCashFlow&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate +
                "&mode=" +
                getReportModeParam();
            document.location.href = url;
        };

        $scope.downloadCommissionFeeDetail = function () {
            var outlet = $scope.model.outlet;
            var strDate = getStrDate(
                $scope.model.period.getMonth(),
                $scope.model.period.getFullYear(),
            );
            var url =
                "php/get_reportdata.php?f=downloadCommissionFeeDetail&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strDate;
            document.location.href = url;
        };

        $scope.refreshLastCash = function () {
            var outlet = $scope.model.outlet;
            $scope.input = [];
            var mo = $scope.model.period.getMonth() + 1;
            if (mo < 10) {
                mo = "0" + mo;
            }
            var strDate = $scope.model.period.getFullYear() + "-" + mo;
            var dtNow = $scope.model.period.getFullYear() + "-" + mo + "-01";

            //prev month

            var mo = $scope.model.period.getMonth();
            var yr = $scope.model.period.getFullYear();
            if (mo == 0) {
                mo = 12;
                yr = yr - 1;
            }
            if (mo < 10) {
                mo = "0" + mo;
            }

            var strPrev = yr + "-" + mo;

            var url =
                "php/get_reportdata.php?f=getFirstInvestment&outlet=" +
                outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                strPrev;
            console.log(url);

            $http.get(url).success(function (data) {
                var firstInvestment = data.records;
                $scope.val = [];
                angular.forEach(firstInvestment, function (row) {
                    $scope.total += row["amount"];
                    var data = {
                        //no: $scope.input.length + 1,
                        header_id: 0,
                        ref_no: "LAST AMOUNT " + strPrev,
                        category_id: 8,
                        payment_id: 1,
                        sub_amount: 0,
                        tax: 0,
                        service_charge: 0,
                        amount: row["amount"],
                        remarks: "",
                        cash_date: dtNow,
                        outlet_id: outlet,
                        type: "INCOME",
                        category_name: "INVESTMENT",
                        payment_name: "",
                        total: $scope.total,
                        unpaid: 0,
                    };

                    $scope.val.push(data);
                });
                $http({
                    method: "POST",
                    url:
                        "php/get_reportdata.php?f=saveInvestmentWithDelete&outlet=" +
                        outlet +
                        "&user=" +
                        $scope.user.id +
                        "&date=" +
                        strDate,
                    headers: {
                        "Content-Type": "application/x-www-form-urlencoded",
                    },
                    data: {
                        input: $scope.val,
                    },
                }).success(function (data) {
                    toaster.pop("success", "Success", "Data tersimpan");
                    getCashData();
                });
            });
        };

        function computeTotal() {
            $scope.gross_omzet = 0;
            $scope.discount = 0;
            $scope.pb1 = 0;
            $scope.service_charge = 0;
            $scope.nett_omzet = 0;
            $scope.total_income = 0;
            $scope.total_expense = 0;
            $scope.profit = 0;
            $scope.sales_channels = [
                { key: "grabfood", label: "GrabFood", amount: 0 },
                { key: "ufood", label: "UFood", amount: 0 },
                { key: "tiktok", label: "TikTok", amount: 0 },
                { key: "gofood", label: "GoFood", amount: 0 },
                { key: "qpon", label: "Qpon", amount: 0 },
                { key: "shopeefood", label: "ShopeeFood", amount: 0 },
                { key: "dine_cash", label: "Dine In (Cash)", amount: 0 },
                { key: "dine_qris", label: "Dine In (QRIS / Debit)", amount: 0 },
                { key: "other", label: "Lainnya", amount: 0 }
            ];
            function salesChannelKey(paymentName, paymentId) {
                paymentId = parseInt(paymentId, 10) || 0;
                if (paymentId === 1) return "dine_cash";
                if (paymentId === 2 || paymentId === 13) return "dine_qris";
                var value = String(paymentName || "").toUpperCase().replace(/\s+/g, " ").trim();
                if (value.indexOf("GRAB") >= 0) return "grabfood";
                if (value.indexOf("UFOOD") >= 0 || value.indexOf("U-FOOD") >= 0) return "ufood";
                if (value.indexOf("TIKTOK") >= 0 || value.indexOf("TIK TOK") >= 0) return "tiktok";
                if (value.indexOf("GOFOOD") >= 0 || value.indexOf("GO-FOOD") >= 0 || value.indexOf("GO-RESTO") >= 0 || value.indexOf("DIGIRESTO") >= 0) return "gofood";
                if (value.indexOf("QPON") >= 0) return "qpon";
                if (value.indexOf("SHOPEE") >= 0) return "shopeefood";
                if (value === "CASH" || value.indexOf("CASH") >= 0) return "dine_cash";
                if (value.indexOf("QRIS") >= 0 || value.indexOf("QR CODE") >= 0) return "dine_qris";
                return "other";
            }
            var channelSource = ($scope.sales_channel_source && $scope.sales_channel_source.length)
                ? $scope.sales_channel_source
                : $scope.income;
            angular.forEach(channelSource, function (row) {
                var paidAmount = parseFloat(row.amount) || 0;
                var taxAmount = parseFloat(row.tax) || 0;
                var serviceChargeAmount = parseFloat(row.service_charge) || 0;
                var grossAmount = parseFloat(row.sub_amount) || 0;
                var hasGrossAmount = row.gross_amount !== undefined && row.gross_amount !== null;
                if (hasGrossAmount) {
                    grossAmount = parseFloat(row.gross_amount) || 0;
                } else if (grossAmount <= 0 && paidAmount > 0) {
                    grossAmount = Math.max(paidAmount - taxAmount - serviceChargeAmount, 0);
                }
                $scope.gross_omzet += hasGrossAmount
                    ? grossAmount
                    : grossAmount + taxAmount + serviceChargeAmount;
                $scope.discount += parseFloat(row.discount) || 0;
                $scope.pb1 += taxAmount;
                $scope.service_charge += serviceChargeAmount;
                var channelKey = salesChannelKey(row.payment_name, row.payment_id);
                angular.forEach($scope.sales_channels, function (channel) {
                    // Keep channel totals aligned with Flowee's paid Amount (after discount).
                    if (channel.key === channelKey) channel.amount += paidAmount;
                });
            });
            var nettBeforeFee =
                $scope.gross_omzet - $scope.discount - $scope.pb1 - $scope.service_charge;
            var totalFee = 0;
            angular.forEach($scope.fee, function (row) {
                totalFee += row.amount ? row.amount : 0;
            });
            $scope.nett_omzet = nettBeforeFee - totalFee;
            $scope.total_income = $scope.nett_omzet;
            angular.forEach($scope.expense, function (row) {
                var percentage = 0;
                if ($scope.total_income > 0) {
                    percentage = row.amount / $scope.total_income;
                }
                row.percentage = percentage;
                $scope.total_expense += row.amount ? row.amount : 0;
                //-row.tax - row.service_charge;
            });
            $scope.profit = $scope.total_income - $scope.total_expense;
        }
    },
]);
