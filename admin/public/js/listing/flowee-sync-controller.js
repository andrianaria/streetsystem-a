angular.module("RollRock").controller("FloweeSyncController", [
    "$scope",
    "$http",
    "$state",
    "$timeout",
    "toaster",
    function ($scope, $http, $state, $timeout, toaster) {
        $scope.model = {
            outlet: null,
            period: new Date(),
            reportMode: "original",
            // Cash flow is the complete sync mode so expense transactions are visible by default.
            floweeType: "cashflow",
            syncStatusFilter: "all",
        };
        $scope.syncStatusFilterList = [
            { id: "all", name: "Semua" },
            { id: "not_success", name: "Belum Sukses" },
            { id: "pending", name: "Pending" },
            { id: "need_resync", name: "Butuh Resync" },
            { id: "not_synced", name: "Not Synced" },
            { id: "success", name: "Sukses" },
            { id: "failed", name: "Gagal" },
            { id: "deleted", name: "Deleted" },
            { id: "missing_account", name: "Missing Account" },
        ];
        $scope.reportModeList = [
            { id: "original", name: "Laporan Asli" },
            { id: "adjusted", name: "Laporan Adjusted" },
        ];
        $scope.floweeTypeList = [
            { id: "revenue", name: "Pendapatan / Penjualan per Kanal" },
            { id: "expense", name: "Expense Saja" },
            { id: "cashflow", name: "Cash Flow (Income + Expense)" },
        ];
        $scope.floweeSalesChannelList = [
            { channel_key: "grabfood", channel_name: "GrabFood" },
            { channel_key: "ufood", channel_name: "UFood" },
            { channel_key: "tiktok", channel_name: "TikTok" },
            { channel_key: "gofood", channel_name: "GoFood" },
            { channel_key: "qpon", channel_name: "Qpon" },
            { channel_key: "shopeefood", channel_name: "ShopeeFood" },
            { channel_key: "dine-in-cash", channel_name: "Dine In (Cash)" },
            { channel_key: "dine-in-qris", channel_name: "Dine In (QRIS)" },
            { channel_key: "dine-in-debit", channel_name: "Dine In (Debit)" },
            { channel_key: "lainnya", channel_name: "Lainnya" },
        ];
        $scope.dateOptions = {
            formatYear: "yy",
            initDate: null,
            startingDay: 1,
            minMode: "month",
            datepickerMode: "'month'",
        };
        $scope.outletList = [];
        $scope.cashFlowCategories = [];
        $scope.loading = false;
        $scope.statusLoading = false;
        $scope.sending = false;
        $scope.summary = {};
        $scope.records = [];
        $scope.syncProgress = {
            active: false,
            total: 0,
            done: 0,
            percent: 0,
            success: 0,
            failed: 0,
            skipped: 0,
            current: null,
            message: "",
        };
        $scope.flowee = {
            saving: false,
            allowApiKeyEdit: false,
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
                petty_cash_payment_source: "cashflow",
                grab_fee_payment_source: "grab",
                closing_bank_account_id: null,
                is_active: 1,
                category_accounts: [],
                channel_accounts: [],
            },
        };
        $scope.closingSummary = {
            loading: false,
            sending: false,
            error: null,
            data: null,
        };

        $scope.openMonth = function ($event) {
            $event.preventDefault();
            $event.stopPropagation();
            $timeout(function () {
                $scope.datepicker = { opened: true };
            }, 50);
        };

        function isSuperAdmin() {
            return $scope.user && String($scope.user.role_id) === "1";
        }

        $scope.isSuperAdmin = isSuperAdmin;

        function periodKey() {
            var month = $scope.model.period.getMonth() + 1;
            return $scope.model.period.getFullYear() + "-" + (month < 10 ? "0" + month : month);
        }

        $scope.floweeStatusFilter = function (row) {
            var filter = $scope.model.syncStatusFilter || "all";
            var status = row && row.sync_status ? row.sync_status : "NOT_SYNCED";
            if (filter === "all") return true;
            if (filter === "missing_account") return !row.account_code;
            if (filter === "not_success") return status !== "SUCCESS";
            if (filter === "pending") return status === "PENDING";
            if (filter === "need_resync") return status === "NEED_RESYNC";
            if (filter === "not_synced") return status === "NOT_SYNCED";
            if (filter === "success") return status === "SUCCESS";
            if (filter === "failed") return status === "FAILED";
            if (filter === "deleted") return status === "DELETED";
            return true;
        };

        $scope.selectedFloweeCount = function () {
            var count = 0;
            angular.forEach($scope.records || [], function (row) {
                if (row && row.selected) count++;
            });
            return count;
        };

        $scope.toggleFilteredFloweeSelection = function () {
            var rows = $scope.filteredFloweeRecords || [];
            if (!rows.length) return;
            var shouldSelect = false;
            angular.forEach(rows, function (row) {
                if (!row.selected) shouldSelect = true;
            });
            angular.forEach(rows, function (row) {
                row.selected = shouldSelect;
            });
        };

        function chunkRows(rows, size) {
            var chunks = [];
            for (var i = 0; i < rows.length; i += size) {
                chunks.push(rows.slice(i, i + size));
            }
            return chunks;
        }

        function findFloweeRow(externalId) {
            var found = null;
            angular.forEach($scope.records || [], function (row) {
                if (!found && row && row.external_id === externalId) found = row;
            });
            return found;
        }

        function refreshSummaryFromRows() {
            var summary = {
                total_rows: 0,
                success: 0,
                failed: 0,
                pending: 0,
                missing_account: 0,
                total_amount: 0,
            };
            angular.forEach($scope.records || [], function (row) {
                if (!row) return;
                summary.total_rows++;
                summary.total_amount += parseFloat(row.amount || 0) || 0;
                if (!row.account_code) summary.missing_account++;
                var status = row.sync_status || "NOT_SYNCED";
                if (status === "SUCCESS") summary.success++;
                if (status === "FAILED") summary.failed++;
                if (status === "NOT_SYNCED" || status === "PENDING") summary.pending++;
            });
            $scope.summary = summary;
        }

        function ensureFloweeCategoryAccounts() {
            var existing = {};
            angular.forEach($scope.flowee.config.category_accounts || [], function (row) {
                existing[parseInt(row.category_id || row.id || 0, 10)] = row.account_code || "";
            });
            $scope.flowee.config.category_accounts = [];
            angular.forEach($scope.cashFlowCategories || [], function (cat) {
                var categoryId = parseInt(cat.id || cat.category_id || 0, 10);
                if (!categoryId) return;
                $scope.flowee.config.category_accounts.push({
                    category_id: categoryId,
                    category_name: cat.name || cat.category_name || "",
                    category_type: cat.type || "",
                    account_code: existing[categoryId] || "",
                });
            });
        }

        function floweeChannelKey(value) {
            return String(value || "").toLowerCase().replace(/[^a-z0-9]+/g, "");
        }

        function ensureFloweeChannelAccounts() {
            var existing = {};
            angular.forEach($scope.flowee.config.channel_accounts || [], function (row) {
                existing[floweeChannelKey(row.channel_key)] = row;
            });
            $scope.flowee.config.channel_accounts = [];
            angular.forEach($scope.floweeSalesChannelList, function (channel) {
                var saved = existing[floweeChannelKey(channel.channel_key)] || {};
                $scope.flowee.config.channel_accounts.push({
                    channel_key: channel.channel_key,
                    channel_name: channel.channel_name,
                    account_code: saved.account_code || "",
                    account_name: saved.account_name || "",
                    suggested_account_code: saved.suggested_account_code || "",
                    suggested_account_name: saved.suggested_account_name || "",
                    account_options: saved.account_options || [],
                });
            });
        }

        function loadCashFlowCategories() {
            $scope.cashFlowCategories = [];
            $http.get("php/get_reportdata.php?f=readIncome").success(function (incomeData) {
                angular.forEach(incomeData && incomeData.records ? incomeData.records : [], function (cat) {
                    var categoryId = parseInt(cat.id || cat.category_id || 0, 10);
                    if (!categoryId) return;
                    $scope.cashFlowCategories.push({
                        category_id: categoryId,
                        category_name: cat.name || cat.category_name || "",
                        type: "INCOME",
                    });
                });
                $http.get("php/get_reportdata.php?f=readExpense").success(function (expenseData) {
                    angular.forEach(expenseData && expenseData.records ? expenseData.records : [], function (cat) {
                        var categoryId = parseInt(cat.id || cat.category_id || 0, 10);
                        if (!categoryId) return;
                        $scope.cashFlowCategories.push({
                            category_id: categoryId,
                            category_name: cat.name || cat.category_name || "",
                            type: "EXPENSE",
                        });
                    });
                    ensureFloweeCategoryAccounts();
                    ensureFloweeChannelAccounts();
                });
            });
        }

        function loadFloweeConfig(attempt, done) {
            if (!isSuperAdmin() || !$scope.model.outlet) {
                if (typeof done === "function") done();
                return;
            }
            attempt = parseInt(attempt || 0, 10);
            var requestedOutlet = $scope.model.outlet;
            $scope.flowee.error = null;
            $http
                .get(
                    "php/get_reportdata.php?f=getFloweeOutletConfig&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id +
                    "&_=" +
                    new Date().getTime()
                )
                .success(function (data) {
                    if (String(requestedOutlet) !== String($scope.model.outlet)) return;
                    if (data && data.success && data.config) {
                        $scope.flowee.config = angular.extend($scope.flowee.config, data.config);
                        $scope.flowee.config.api_key = "";
                        $scope.flowee.allowApiKeyEdit = false;
                        ensureFloweeCategoryAccounts();
                        ensureFloweeChannelAccounts();
                        if (!$scope.flowee.config.has_api_key && attempt < 2) {
                            $timeout(function () {
                                loadFloweeConfig(attempt + 1, done);
                            }, 300);
                        } else if (typeof done === "function") {
                            done();
                        }
                    } else {
                        $scope.flowee.error = data && data.message ? data.message : "Konfigurasi Flowee tidak dapat dimuat.";
                        if (typeof done === "function") done();
                    }
                })
                .error(function () {
                    $scope.flowee.error = "Konfigurasi Flowee tidak dapat dimuat.";
                    if (attempt < 2) {
                        $timeout(function () {
                            loadFloweeConfig(attempt + 1, done);
                        }, 300);
                    } else if (typeof done === "function") {
                        done();
                    }
                });
        }

        $scope.loadSyncStatus = function () {
            if (!isSuperAdmin() || !$scope.model.outlet) return;
            $scope.statusLoading = true;
            $scope.records = [];
            $scope.summary = {};
            loadClosingSummaryStatus();
            var url =
                "php/get_reportdata.php?f=getFloweeSyncStatus&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                periodKey() +
                "&mode=" +
                $scope.model.reportMode +
                "&flowee_type=" +
                $scope.model.floweeType;
            $http.get(url).success(function (data) {
                $scope.statusLoading = false;
                if (data && data.success) {
                    $scope.summary = data.summary || {};
                    $scope.records = data.records || [];
                    angular.forEach($scope.records, function (row) {
                        row.selected = false;
                    });
                } else {
                    toaster.pop("error", "Error", data && data.message ? data.message : "Status Flowee tidak dapat dimuat.");
                }
            }).error(function () {
                $scope.statusLoading = false;
                toaster.pop("error", "Error", "Status Flowee tidak dapat dimuat.");
            });
        };

        function loadClosingSummaryStatus() {
            if (!isSuperAdmin() || !$scope.model.outlet) return;
            $scope.closingSummary.loading = true;
            $scope.closingSummary.error = null;
            var url =
                "php/get_reportdata.php?f=getFloweeClosingSummaryStatus&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                periodKey() +
                "&mode=" +
                $scope.model.reportMode;
            $http.get(url).success(function (data) {
                $scope.closingSummary.loading = false;
                if (data && data.success) {
                    $scope.closingSummary.data = data;
                } else {
                    $scope.closingSummary.error = data && data.message ? data.message : "Closing summary tidak dapat dimuat.";
                }
            }).error(function () {
                $scope.closingSummary.loading = false;
                $scope.closingSummary.error = "Closing summary tidak dapat dimuat.";
            });
        }

        $scope.sendClosingSummary = function (forceResync) {
            if (!isSuperAdmin() || !$scope.model.outlet) return;
            if (!$scope.flowee.config || !$scope.flowee.config.has_api_key) {
                toaster.pop("error", "Flowee belum connected", "API key Flowee outlet belum diset atau konfigurasi belum selesai dimuat.");
                return;
            }
            var action = forceResync ? "Resync" : "Kirim";
            if (!confirm(action + " closing summary " + periodKey() + " (" + $scope.model.reportMode + ") ke Flowee?")) return;
            $scope.closingSummary.sending = true;
            $http.post(
                "php/get_reportdata.php?f=sendFloweeClosingSummary&outlet=" +
                $scope.model.outlet +
                "&user=" +
                $scope.user.id +
                "&date=" +
                periodKey() +
                "&mode=" +
                $scope.model.reportMode,
                { force_resync: !!forceResync }
            ).success(function (data) {
                $scope.closingSummary.sending = false;
                if (data && data.success) {
                    toaster.pop("success", "Success", data.message || "Closing summary terkirim ke Flowee.");
                    loadClosingSummaryStatus();
                } else {
                    toaster.pop("error", "Error", data && data.message ? data.message : "Closing summary gagal dikirim.");
                    loadClosingSummaryStatus();
                }
            }).error(function () {
                $scope.closingSummary.sending = false;
                toaster.pop("error", "Error", "Closing summary gagal dikirim.");
                loadClosingSummaryStatus();
            });
        };

        $scope.refreshAll = function () {
            loadFloweeConfig(0, function () {
                $scope.loadSyncStatus();
            });
        };

        // The shared page state restores the selected outlet after the outlet list loads.
        $scope.$watch("model.outlet", function (value, previous) {
            if (!value || String(value) === String(previous)) return;
            $timeout(function () {
                if (String(value) === String($scope.model.outlet)) $scope.refreshAll();
            }, 0);
        });

        $scope.saveFloweeConfig = function () {
            if (!isSuperAdmin()) return;
            $scope.flowee.saving = true;
            var payload = angular.copy($scope.flowee.config);
            payload.replace_api_key = !!$scope.flowee.allowApiKeyEdit;
            if (!payload.replace_api_key) payload.api_key = "";
            $http
                .post(
                    "php/get_reportdata.php?f=saveFloweeOutletConfig&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id,
                    payload
                )
                .success(function (data) {
                    $scope.flowee.saving = false;
                    if (data && data.success) {
                        if (data.config) {
                            $scope.flowee.config = angular.extend($scope.flowee.config, data.config);
                            $scope.flowee.config.api_key = "";
                            $scope.flowee.allowApiKeyEdit = false;
                            ensureFloweeCategoryAccounts();
                            ensureFloweeChannelAccounts();
                        }
                        toaster.pop("success", "Success", data.message || "Konfigurasi Flowee tersimpan.");
                        $scope.loadSyncStatus();
                    } else {
                        toaster.pop("error", "Error", data && data.message ? data.message : "Gagal menyimpan konfigurasi Flowee.");
                    }
                })
                .error(function () {
                    $scope.flowee.saving = false;
                    toaster.pop("error", "Error", "Gagal menyimpan konfigurasi Flowee.");
                });
        };

        $scope.matchFloweeChannelAccounts = function () {
            if (!isSuperAdmin() || !$scope.flowee.config.has_api_key) {
                toaster.pop("error", "Flowee belum connected", "API key Flowee outlet belum diset atau konfigurasi belum selesai dimuat.");
                return;
            }
            $scope.flowee.channelMatching = true;
            $http.post(
                "php/get_reportdata.php?f=matchFloweeChannelAccounts&outlet=" +
                $scope.model.outlet + "&user=" + $scope.user.id,
                { channels: $scope.flowee.config.channel_accounts || [] }
            ).success(function (data) {
                $scope.flowee.channelMatching = false;
                if (!data || !data.success) {
                    toaster.pop("error", "Error", data && data.message ? data.message : "Akun kanal Flowee gagal dimuat.");
                    return;
                }
                var matches = {};
                angular.forEach(data.matches || [], function (match) {
                    matches[floweeChannelKey(match.channel_key)] = match;
                });
                angular.forEach($scope.flowee.config.channel_accounts || [], function (channel) {
                    var match = matches[floweeChannelKey(channel.channel_key)];
                    if (!match) return;
                    channel.suggested_account_code = match.suggested_account_code || "";
                    channel.suggested_account_name = match.suggested_account_name || "";
                    channel.account_options = match.account_options || [];
                    if (!channel.account_code && match.suggested_account_code) channel.account_code = match.suggested_account_code;
                });
                toaster.pop("success", "Berhasil", data.message || "Akun kanal Flowee berhasil ditarik.");
            }).error(function (data) {
                $scope.flowee.channelMatching = false;
                toaster.pop("error", "Error", data && data.message ? data.message : "Akun kanal Flowee gagal dimuat.");
            });
        };

        $scope.sendFlowee = function (forceResync, selectedOnly) {
            if (!isSuperAdmin()) return;
            var action = forceResync ? "Resync ulang" : "Sync";
            var syncLabel = $scope.model.floweeType === "revenue"
                ? "Pendapatan per kanal periode "
                : ($scope.model.floweeType === "expense" ? "Expense periode " : "Cash Flow periode ");
            var targetLabel = selectedOnly ? ($scope.selectedFloweeCount() + " transaksi terpilih") : syncLabel + periodKey();
            if (selectedOnly && !$scope.selectedFloweeCount()) {
                toaster.pop("warning", "Info", "Pilih minimal satu transaksi dulu.");
                return;
            }
            if (!confirm(action + " " + targetLabel + " ke Flowee?")) return;
            var queue = [];
            angular.forEach($scope.records || [], function (row) {
                if (!row || !row.external_id) return;
                if (selectedOnly && !row.selected) return;
                if (!row.account_code) return;
                if (!forceResync && row.sync_status === "SUCCESS") return;
                queue.push(row);
            });
            if (!queue.length) {
                toaster.pop("warning", "Info", "Tidak ada baris yang perlu disync.");
                return;
            }
            $scope.sending = true;
            $scope.flowee.lastResult = null;
            $scope.syncProgress = {
                active: true,
                total: queue.length,
                done: 0,
                percent: 0,
                success: 0,
                failed: 0,
                skipped: 0,
                current: null,
                message: "Menyiapkan sync...",
            };

            var batchSize = 10;
            var batches = chunkRows(queue, batchSize);

            function syncNext(batchIndex) {
                if (batchIndex >= batches.length) {
                    $scope.sending = false;
                    $scope.syncProgress.active = false;
                    $scope.syncProgress.percent = 100;
                    $scope.syncProgress.message =
                        "Selesai. Sukses " +
                        $scope.syncProgress.success +
                        ", skipped " +
                        $scope.syncProgress.skipped +
                        ", gagal " +
                        $scope.syncProgress.failed +
                        ".";
                    $scope.flowee.lastResult = {
                        success: $scope.syncProgress.failed === 0 ? 1 : 0,
                        message: ($scope.model.floweeType === "revenue"
                            ? "Pendapatan per kanal Flowee: "
                            : ($scope.model.floweeType === "expense" ? "Expense Flowee: " : "Cash Flow Flowee: ")) + $scope.syncProgress.success + " terkirim, " + $scope.syncProgress.skipped + " skipped, " + $scope.syncProgress.failed + " gagal.",
                    };
                    if ($scope.syncProgress.failed === 0) {
                        toaster.pop("success", "Success", "Sync Flowee selesai.");
                    } else {
                        toaster.pop("warning", "Perhatian", "Sync selesai dengan " + $scope.syncProgress.failed + " gagal.");
                    }
                    refreshSummaryFromRows();
                    return;
                }

                var batch = batches[batchIndex];
                var firstRow = batch[0];
                var externalIds = [];
                angular.forEach(batch, function (row) {
                    externalIds.push(row.external_id);
                });
                $scope.syncProgress.current = firstRow;
                $scope.syncProgress.message =
                    "Memproses batch " +
                    (batchIndex + 1) +
                    "/" +
                    batches.length +
                    " (" +
                    batch.length +
                    " baris)";

                $http.post(
                    "php/get_reportdata.php?f=sendFloweeExpense&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id +
                    "&date=" +
                    periodKey() +
                    "&mode=" +
                    $scope.model.reportMode,
                    {
                        flowee_type: $scope.model.floweeType,
                        force_resync: !!forceResync,
                        external_ids: externalIds,
                    }
                )
                .success(function (data) {
                    var processed = parseInt((data && data.processed) || batch.length, 10);
                    $scope.syncProgress.done += processed;
                    if ($scope.syncProgress.done > $scope.syncProgress.total) $scope.syncProgress.done = $scope.syncProgress.total;
                    $scope.syncProgress.percent = Math.round(($scope.syncProgress.done / $scope.syncProgress.total) * 100);
                    $scope.syncProgress.success += parseInt((data && data.sent) || 0, 10);
                    $scope.syncProgress.skipped += parseInt((data && data.skipped) || 0, 10);
                    $scope.syncProgress.failed += parseInt((data && data.failed) || 0, 10);
                    angular.forEach((data && data.results) || [], function (result) {
                        var resultRow = findFloweeRow(result.external_id);
                        if (!resultRow) return;
                        resultRow.sync_status = result.status || resultRow.sync_status;
                        resultRow.message = result.message || resultRow.message;
                        resultRow.sent_at = result.sent_at || resultRow.sent_at;
                    });
                    refreshSummaryFromRows();
                    syncNext(batchIndex + 1);
                })
                .error(function () {
                    $scope.syncProgress.done += batch.length;
                    if ($scope.syncProgress.done > $scope.syncProgress.total) $scope.syncProgress.done = $scope.syncProgress.total;
                    $scope.syncProgress.failed += batch.length;
                    $scope.syncProgress.percent = Math.round(($scope.syncProgress.done / $scope.syncProgress.total) * 100);
                    angular.forEach(batch, function (row) {
                        row.sync_status = "FAILED";
                        row.message = "Request sync batch gagal.";
                    });
                    refreshSummaryFromRows();
                    syncNext(batchIndex + 1);
                });
            }

            syncNext(0);
        };

        $scope.deleteSelectedFlowee = function () {
            if (!isSuperAdmin()) return;
            var selectedRows = [];
            angular.forEach($scope.records || [], function (row) {
                if (row && row.selected && row.external_id) selectedRows.push(row);
            });
            if (!selectedRows.length) {
                toaster.pop("warning", "Info", "Pilih minimal satu transaksi dulu.");
                return;
            }
            if (!confirm("Hapus " + selectedRows.length + " transaksi terpilih dari Flowee? Setelah itu pilih Laporan Adjusted dan sync ulang.")) return;

            $scope.sending = true;
            $scope.flowee.lastResult = null;
            $scope.syncProgress = {
                active: true,
                total: selectedRows.length,
                done: 0,
                percent: 0,
                success: 0,
                failed: 0,
                skipped: 0,
                current: null,
                message: "Menyiapkan delete Flowee...",
            };

            function deleteNext(index) {
                if (index >= selectedRows.length) {
                    $scope.sending = false;
                    $scope.syncProgress.active = false;
                    $scope.syncProgress.percent = 100;
                    $scope.syncProgress.message =
                        "Delete selesai. Dihapus " +
                        $scope.syncProgress.success +
                        ", skipped " +
                        $scope.syncProgress.skipped +
                        ", gagal " +
                        $scope.syncProgress.failed +
                        ".";
                    $scope.flowee.lastResult = {
                        success: $scope.syncProgress.failed === 0 ? 1 : 0,
                        message: "Delete Flowee: " + $scope.syncProgress.success + " dihapus, " + $scope.syncProgress.skipped + " skipped, " + $scope.syncProgress.failed + " gagal.",
                    };
                    $scope.loadSyncStatus();
                    return;
                }

                var row = selectedRows[index];
                $scope.syncProgress.current = row;
                $scope.syncProgress.message =
                    "Menghapus baris " +
                    (index + 1) +
                    "/" +
                    selectedRows.length +
                    " - " +
                    (row.category_name || row.external_id);

                $http.post(
                    "php/get_reportdata.php?f=deleteFloweeExpense&outlet=" +
                    $scope.model.outlet +
                    "&user=" +
                    $scope.user.id +
                    "&date=" +
                    periodKey(),
                    {
                        flowee_type: $scope.model.floweeType,
                        external_ids: [row.external_id],
                        reason: "Wrong report version sync",
                    }
                )
                .success(function (data) {
                    $scope.syncProgress.done++;
                    $scope.syncProgress.percent = Math.round(($scope.syncProgress.done / $scope.syncProgress.total) * 100);
                    $scope.syncProgress.success += parseInt((data && data.deleted) || 0, 10);
                    $scope.syncProgress.skipped += parseInt((data && data.skipped) || 0, 10);
                    $scope.syncProgress.failed += parseInt((data && data.failed) || 0, 10);
                    row.sync_status = data && data.success ? "DELETED" : "FAILED";
                    row.message = data && data.message ? data.message : row.message;
                    deleteNext(index + 1);
                })
                .error(function () {
                    $scope.syncProgress.done++;
                    $scope.syncProgress.failed++;
                    $scope.syncProgress.percent = Math.round(($scope.syncProgress.done / $scope.syncProgress.total) * 100);
                    row.sync_status = "FAILED";
                    row.message = "Request delete Flowee gagal.";
                    deleteNext(index + 1);
                });
            }

            deleteNext(0);
        };

        function activate() {
            $scope.loading = true;
            $http.get("php/get_user.php").success(function (user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go("app.login");
                    return;
                }
                if (!isSuperAdmin()) {
                    $scope.loading = false;
                    return;
                }
                loadCashFlowCategories();
                $http.get("php/get_outlet.php").success(function (data) {
                    $scope.outletList = data && data.records ? data.records : [];
                    if ($scope.outletList.length) {
                        var current = $scope.outletList.filter(function (row) {
                            return row && String(row.id) === String($scope.model.outlet);
                        })[0];
                        $scope.model.outlet = current ? current.id : $scope.outletList[0].id;
                        $timeout(function () {
                            if (!$scope.model.outlet && $scope.outletList.length) {
                                $scope.model.outlet = $scope.outletList[0].id;
                            }
                        }, 0);
                        [250, 750, 1500].forEach(function (delay) {
                            $timeout(function () {
                                var valid = $scope.outletList.some(function (row) {
                                    return row && String(row.id) === String($scope.model.outlet);
                                });
                                if (!valid && $scope.outletList.length) {
                                    $scope.model.outlet = $scope.outletList[0].id;
                                }
                            }, delay);
                        });
                    }
                    $scope.loading = false;
                }).error(function () {
                    $scope.loading = false;
                    toaster.pop("error", "Error", "Outlet tidak dapat dimuat.");
                });
            });
        }

        activate();
    },
]);
