angular.module('RollRock')
    .controller('PerformanceReportController', ['$scope', '$http', '$state', 'toaster',
        function ($scope, $http, $state, toaster) {
            $scope.user = null;
            $scope.outletList = [];
            $scope.tab = 'snapshot';
            $scope.loading = false;
            $scope.saving = false;
            $scope.canManage = false;
            $scope.model = {
                outlet: '',
                period: new Date(),
                mode: 'original'
            };
            $scope.setting = {};
            $scope.investments = [];
            $scope.investmentForm = {};
            $scope.manualItem = { label: '', amount: 0, notes: '' };
            $scope.snapshotInput = {
                google_rating: '',
                google_review_count: '',
                google_rating_delta: '',
                notes: '',
                disable_pb1_for_period: false,
                investment_return_amount: 0,
                manual_calc: []
            };
            $scope.snapshot = null;
            $scope.generated = null;
            $scope.investmentReturns = { rows: [], investment_total: 0, returned_total: 0, remaining_investment: 0 };
            $scope.reserveAdjustments = { rows: [], total: 0 };
            $scope.reserveAdjustmentForm = { adjustment_type: 'investment_increase', description: '', amount: 0 };
            var selectionStorageKey = 'RollRock.performanceReport.selection';

            function persistSelection() {
                try {
                    localStorage.setItem(selectionStorageKey, JSON.stringify({
                        outlet: $scope.model.outlet,
                        period: periodKey(),
                        mode: $scope.model.mode
                    }));
                } catch (e) {}
            }

            function restoreSelection() {
                try {
                    var saved = JSON.parse(localStorage.getItem(selectionStorageKey) || '{}');
                    if (saved.period && /^\d{4}-\d{2}$/.test(saved.period)) {
                        var parts = saved.period.split('-');
                        $scope.model.period = new Date(Number(parts[0]), Number(parts[1]) - 1, 1);
                    }
                    if (saved.mode === 'adjusted' || saved.mode === 'original') $scope.model.mode = saved.mode;
                    return saved;
                } catch (e) { return {}; }
            }

            var savedSelection = restoreSelection();

            $scope.dateOptions = {
                formatYear: 'yyyy',
                startingDay: 1,
                minMode: 'month',
                datepickerMode: 'month'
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

            $scope.changeTab = function(tab) {
                $scope.tab = tab;
            };

            $scope.changeOutlet = function() {
                if (!$scope.model.outlet) return;
                persistSelection();
                $scope.loadSettings();
                $scope.loadInvestmentReturns();
                $scope.loadReserveAdjustments();
                $scope.loadSnapshot();
            };

            $scope.changePeriod = function() {
                persistSelection();
                $scope.loadSnapshot();
                $scope.loadReserveAdjustments();
            };

            $scope.changeMode = function() {
                persistSelection();
                $scope.loadSnapshot();
            };

            $scope.loadReserveAdjustments = function() {
                if (!$scope.model.outlet) return;
                var url = 'php/performance_report.php?f=getReserveAdjustments&outlet=' + encodeURIComponent($scope.model.outlet) + '&period=' + encodeURIComponent(periodKey());
                $http.get(url).success(function(data) {
                    if (data && data.success == 1) $scope.reserveAdjustments = data;
                });
            };

            $scope.downloadHighlight = function() {
                if (!$scope.model.outlet || !$scope.generated) return;
                var url = 'php/performance_report.php?f=downloadHighlight'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&mode=' + encodeURIComponent($scope.model.mode);
                window.location.href = url;
            };

            $scope.saveReserveAdjustment = function() {
                if (!$scope.canManage) return;
                var payload = angular.copy($scope.reserveAdjustmentForm);
                payload.outlet_id = $scope.model.outlet;
                payload.period = periodKey();
                $http.post('php/performance_report.php?f=saveReserveAdjustment', payload).success(function(data) {
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal simpan reserve', data && data.message ? data.message : 'Penyesuaian reserve tidak tersimpan.');
                        return;
                    }
                    toaster.pop('success', 'Tersimpan', data.message);
                    $scope.reserveAdjustmentForm = { adjustment_type: 'investment_increase', description: '', amount: 0 };
                    $scope.loadReserveAdjustments();
                });
            };

            $scope.deleteReserveAdjustment = function(row) {
                if (!$scope.canManage || !row || !row.id || !confirm('Hapus penyesuaian reserve ini?')) return;
                $http.get('php/performance_report.php?f=deleteReserveAdjustment&id=' + encodeURIComponent(row.id)).success(function(data) {
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal hapus reserve', data && data.message ? data.message : 'Penyesuaian reserve tidak terhapus.');
                        return;
                    }
                    $scope.loadReserveAdjustments();
                });
            };

            $scope.loadInvestmentReturns = function() {
                if (!$scope.model.outlet) return;
                $http.get('php/performance_report.php?f=getInvestmentReturns&outlet=' + encodeURIComponent($scope.model.outlet))
                    .success(function(data) {
                        if (data && data.success == 1) $scope.investmentReturns = data;
                    });
            };

            $scope.loadSettings = function() {
                if (!$scope.model.outlet) return;
                $http.get('php/performance_report.php?f=getSettings&outlet=' + encodeURIComponent($scope.model.outlet))
                    .success(function(data) {
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal load setting', data && data.message ? data.message : 'Setting performance tidak dapat dimuat.');
                            return;
                        }
                        $scope.setting = data.setting || {};
                        $scope.investments = data.investments || [];
                    });
            };

            $scope.saveSettings = function() {
                if (!$scope.canManage) return;
                $scope.saving = true;
                $scope.setting.outlet_id = $scope.model.outlet;
                $http.post('php/performance_report.php?f=saveSettings', $scope.setting)
                    .success(function(data) {
                        $scope.saving = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal simpan', data && data.message ? data.message : 'Setting tidak tersimpan.');
                            return;
                        }
                        toaster.pop('success', 'Tersimpan', data.message || 'Setting performance tersimpan.');
                        $scope.loadSettings();
                    })
                    .error(function(data) {
                        $scope.saving = false;
                        toaster.pop('error', 'Gagal simpan', data && data.message ? data.message : 'Setting tidak tersimpan.');
                    });
            };

            $scope.editInvestment = function(row) {
                $scope.investmentForm = angular.copy(row || {});
            };

            $scope.resetInvestmentForm = function() {
                $scope.investmentForm = {};
            };

            $scope.saveInvestment = function() {
                if (!$scope.canManage) return;
                var payload = angular.copy($scope.investmentForm || {});
                payload.outlet_id = $scope.model.outlet;
                $http.post('php/performance_report.php?f=saveInvestment', payload)
                    .success(function(data) {
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal simpan investasi', data && data.message ? data.message : 'Investasi tidak tersimpan.');
                            return;
                        }
                        toaster.pop('success', 'Tersimpan', data.message || 'Investasi tersimpan.');
                        $scope.resetInvestmentForm();
                        $scope.loadSettings();
                    })
                    .error(function(data) {
                        toaster.pop('error', 'Gagal simpan investasi', data && data.message ? data.message : 'Investasi tidak tersimpan.');
                    });
            };

            $scope.deleteInvestment = function(row) {
                if (!$scope.canManage || !row || !row.id) return;
                if (!confirm('Hapus investasi awal ini?')) return;
                $http.get('php/performance_report.php?f=deleteInvestment&id=' + encodeURIComponent(row.id))
                    .success(function(data) {
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal hapus', data && data.message ? data.message : 'Investasi tidak terhapus.');
                            return;
                        }
                        $scope.loadSettings();
                    });
            };

            $scope.addManualCalc = function() {
                if (!$scope.manualItem.label) {
                    toaster.pop('warning', 'Keterangan wajib diisi', 'Isi keterangan CALK manual.');
                    return;
                }
                $scope.snapshotInput.manual_calc.push(angular.copy($scope.manualItem));
                $scope.manualItem = { label: '', amount: 0, notes: '' };
            };

            $scope.removeManualCalc = function(index) {
                $scope.snapshotInput.manual_calc.splice(index, 1);
            };

            $scope.loadSnapshot = function() {
                if (!$scope.model.outlet) return;
                var url = 'php/performance_report.php?f=getSnapshot'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&mode=' + encodeURIComponent($scope.model.mode);
                $http.get(url).success(function(data) {
                    $scope.snapshot = data && data.snapshot ? data.snapshot : null;
                    $scope.generated = null;
                    if ($scope.snapshot) {
                        $scope.snapshotInput.google_rating = $scope.snapshot.google_rating;
                        $scope.snapshotInput.google_review_count = $scope.snapshot.google_review_count;
                        $scope.snapshotInput.google_rating_delta = $scope.snapshot.google_rating_delta;
                        $scope.snapshotInput.notes = $scope.snapshot.notes || '';
                        $scope.snapshotInput.manual_calc = $scope.snapshot.manual_calc_json || [];
                        $scope.snapshotInput.disable_pb1_for_period = !!($scope.snapshot.metrics_json
                            && $scope.snapshot.metrics_json.effective_tax_download_mode === 'sc_only'
                            && Number($scope.snapshot.metrics_json.pb1_deducted_from_profit || 0) === 0);
                        $scope.snapshotInput.investment_return_amount = Number($scope.snapshot.metrics_json.investment_return_amount || 0);
                        $scope.generated = {
                            metrics: $scope.snapshot.metrics_json || {},
                            so_fhr_comparison: $scope.snapshot.so_fhr_comparison_json || [],
                            unrecorded_mutations: $scope.snapshot.unrecorded_mutation_json || []
                        };
                    }
                });
            };

            $scope.generateSnapshot = function() {
                if (!$scope.model.outlet) return;
                $scope.loading = true;
                var url = 'php/performance_report.php?f=generateSnapshot'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&mode=' + encodeURIComponent($scope.model.mode);
                $http.post(url, $scope.snapshotInput)
                    .success(function(data) {
                        $scope.loading = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal generate', data && data.message ? data.message : 'Snapshot tidak dibuat.');
                            return;
                        }
                        toaster.pop('success', 'Snapshot dibuat', data.message || 'Snapshot performance berhasil dibuat.');
                        $scope.generated = {
                            metrics: data.metrics || {},
                            so_fhr_comparison: data.so_fhr_comparison || [],
                            unrecorded_mutations: data.unrecorded_mutations || []
                        };
                        $scope.loadSnapshot();
                    })
                    .error(function(data) {
                        $scope.loading = false;
                        toaster.pop('error', 'Gagal generate', data && data.message ? data.message : 'Snapshot tidak dibuat.');
                    });
            };

            $scope.finalizeSnapshot = function() {
                if (!$scope.canManage || !$scope.snapshot) return;
                if (!confirm('Finalize snapshot bulan ini? Data akan dianggap final untuk laporan performance.')) return;
                var url = 'php/performance_report.php?f=finalizeSnapshot'
                    + '&outlet=' + encodeURIComponent($scope.model.outlet)
                    + '&period=' + encodeURIComponent(periodKey())
                    + '&mode=' + encodeURIComponent($scope.model.mode);
                $http.get(url).success(function(data) {
                    if (!data || data.success != 1) {
                        toaster.pop('error', 'Gagal finalize', data && data.message ? data.message : 'Snapshot tidak difinalisasi.');
                        return;
                    }
                    toaster.pop('success', 'Final', data.message || 'Snapshot difinalisasi.');
                    $scope.loadSnapshot();
                    $scope.loadInvestmentReturns();
                });
            };

            $http.get('php/get_user.php').success(function(user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                $scope.canManage = String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5';
                $http.get('php/get_outlet.php').success(function(data) {
                    var records = data && data.records ? data.records : [];
                    if (String($scope.user.role_id) === '1' || String($scope.user.role_id) === '5') {
                        $scope.outletList = records;
                    } else {
                        var assigned = String($scope.user.outlet_id || '').split(',');
                        angular.forEach(records, function(row) {
                            if (assigned.indexOf(String(row.id)) !== -1) $scope.outletList.push(row);
                        });
                    }
                    if ($scope.outletList.length) {
                        var savedOutlet = null;
                        angular.forEach($scope.outletList, function(row) {
                            if (String(row.id) === String(savedSelection.outlet)) savedOutlet = row.id;
                        });
                        $scope.model.outlet = savedOutlet || $scope.outletList[0].id;
                        $scope.changeOutlet();
                    }
                });
            });
        }]);
