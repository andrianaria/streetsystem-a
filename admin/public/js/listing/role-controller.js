angular.module('RollRock')
    .controller('RoleController', ['$scope', '$http', '$state', 'toaster',
        function ($scope, $http, $state, toaster) {
            $scope.roles = [];
            $scope.model = { role: null };
            $scope.saving = false;

            // Known app pages (ui-router state names)
            $scope.pages = [
                { key: 'app.dashboard', label: 'Dashboard Penjualan', can_view: true, can_edit: false },
                { key: 'app.kinerjaoutlet', label: 'Kinerja Outlet', can_view: true, can_edit: false },
                { key: 'app.inputexternal', label: 'Isi Income/Expense', can_view: true, can_edit: true },
                { key: 'app.bankreconciliation', label: 'Rekonsiliasi Bank', can_view: true, can_edit: true },
                { key: 'app.bankmutations', label: 'Mutasi Bank', can_view: true, can_edit: false },
                { key: 'app.cashflow', label: 'Laporan Cash Flow', can_view: true, can_edit: false },
                { key: 'app.performancereport', label: 'Performance Report', can_view: true, can_edit: true },
                { key: 'app.stockusage', label: 'Penggunaan Bahan Baku', can_view: true, can_edit: false },
                { key: 'app.stockopnamehistory', label: 'History Stock Opname', can_view: true, can_edit: false },
                { key: 'app.inputstok', label: 'Input Data Stok', can_view: true, can_edit: true },
                { key: 'app.laporanharian', label: 'Laporan Harian', can_view: true, can_edit: true },
                { key: 'app.dashboardmonitoring', label: 'Dashboard Monitoring', can_view: true, can_edit: true },
                { key: 'app.operationalanalysis', label: 'Operational Analysis', can_view: true, can_edit: false },
                { key: 'app.warehouse', label: 'Sales Bahan Baku', can_view: true, can_edit: false },
                { key: 'app.purchasingbudget', label: 'Purchasing Budget', can_view: true, can_edit: true },
                { key: 'app.restock', label: 'List Restock Bahan Baku', can_view: true, can_edit: false },
                { key: 'app.equipment', label: 'List Restock Equipment', can_view: true, can_edit: false },
                { key: 'app.pending', label: 'List Pending SO', can_view: true, can_edit: false },
                { key: 'app.po', label: 'List PO', can_view: true, can_edit: false },
                { key: 'app.outletpurchasingbudget', label: 'Budget Belanja Outlet', can_view: true, can_edit: true },
                { key: 'app.royalty', label: 'Invoice Fee', can_view: true, can_edit: true },

                // Admin-only pages
                { key: 'app.outlet', label: 'Setting Outlet', can_view: false, can_edit: true },
                { key: 'app.outletedit', label: 'Edit Outlet', can_view: false, can_edit: true },
                { key: 'app.outletperformance', label: 'Setting Performance Outlet', can_view: false, can_edit: true },
                { key: 'app.payment', label: 'Payment', can_view: false, can_edit: true },
                { key: 'app.categorysetup', label: 'Category Setup', can_view: false, can_edit: true },
                { key: 'app.syncpurchase', label: 'Sync Purchase Data', can_view: false, can_edit: true },
                { key: 'app.user', label: 'User', can_view: false, can_edit: true },
                { key: 'app.role', label: 'Role Permissions', can_view: false, can_edit: true },
            ];

            function ensureBooleans() {
                angular.forEach($scope.pages, function(p) {
                    p.can_view = !!p.can_view;
                    p.can_edit = !!p.can_edit;
                });
            }

            function loadRoles() {
                $http.get('php/role_admin.php?f=listRoles').success(function(res) {
                    $scope.roles = (res && res.records) ? res.records : [];
                    if ($scope.roles.length > 0 && !$scope.model.role) {
                        $scope.model.role = $scope.roles[0].id;
                        $scope.loadPermissions();
                    }
                }).error(function(err) {
                    console.error(err);
                    toaster.pop('error', 'Error', 'Gagal load roles');
                });
            }

            $scope.loadPermissions = function() {
                ensureBooleans();
                if (!$scope.model.role) return;
                $http.get('php/role_admin.php?f=getPermissions&role_id=' + encodeURIComponent($scope.model.role))
                    .success(function(res) {
                        var map = {};
                        if (res && res.records) {
                            angular.forEach(res.records, function(r) {
                                map[r.page_key] = r;
                            });
                        }
                        angular.forEach($scope.pages, function(p) {
                            var r = map[p.key];
                            if (r) {
                                p.can_view = (r.can_view == 1);
                                p.can_edit = (r.can_edit == 1);
                            } else {
                                // default: keep initial defaults from list above
                                p.can_view = !!p.can_view;
                                p.can_edit = !!p.can_edit;
                            }
                            if (!p.can_view) p.can_edit = false;
                        });
                    })
                    .error(function(err) {
                        console.error(err);
                        toaster.pop('error', 'Error', 'Gagal load permissions');
                    });
            };

            $scope.save = function() {
                if (!$scope.model.role) return;
                $scope.saving = true;
                var payload = {
                    role_id: $scope.model.role,
                    permissions: $scope.pages.map(function(p) {
                        return { page_key: p.key, can_view: p.can_view ? 1 : 0, can_edit: (p.can_view && p.can_edit) ? 1 : 0 };
                    })
                };
                $http({
                    method: 'POST',
                    url: 'php/role_admin.php?f=savePermissions',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    data: payload
                }).success(function(res) {
                    $scope.saving = false;
                    if (res && res.success == 1) {
                        toaster.pop('success', 'Success', 'Permissions saved');
                    } else {
                        toaster.pop('error', 'Error', (res && (res.message || res.error)) ? (res.message || res.error) : 'Save failed');
                    }
                }).error(function(err) {
                    $scope.saving = false;
                    console.error(err);
                    toaster.pop('error', 'Error', 'Save failed');
                });
            };

            // auth guard
            $http.get('php/get_user.php').success(function(user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                if ($scope.user.role_id != '1') {
                    $state.go('app.home');
                    return;
                }
                loadRoles();
            });
        }]);
