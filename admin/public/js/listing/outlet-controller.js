angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('OutletController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout,$state) {

            $scope.outlets = [];
            $scope.model = {
                outlet: {}
            };

            $scope.statuses =[
                'ACTIVE', 'INACTIVE'
            ];

            $scope.qcksearch = {
                query:""
            };

            $scope.blank = {
                name:"",
                address:"",
                contact_number:"",
                contact_person:"",
                email:"",
                remarks:"",
                status:"ACTIVE"
            };

            $scope.searchOutlet = searchOutlet;
            $scope.openCreate = false;
            $scope.showInactive = false;

            activate();

            function activate() {

                $scope.new = $scope.blank;

                $scope.qcksearch = {
                    query:""
                };

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                        $state.go('app.login');
                    }
                    console.dir($scope.user);


                   listOutlet();


                });


            }

            function listOutlet() {
                var url = 'php/get_outletlist.php?f=readOutlet';
                console.log(url);
                $scope.outlets=[];

                $http.get(url).success(function(data){
                    $scope.outlets = data.records;
                    angular.forEach($scope.outlets, function(o) {
                        o.operating_label = formatOperatingLabel(o.opening_date);
                        if (o.nett_revenue_target == null || o.nett_revenue_target === '') {
                            o.nett_revenue_target = 20000000;
                        }
                    });
                    console.dir($scope.outlets);
                });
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



            function searchOutlet(item) {
                if (!$scope.showInactive) {
                    var st = (item && item.status) ? item.status.toString().toUpperCase() : "";
                    if (st === "INACTIVE") {
                        return false;
                    }
                }
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var name = ""
                    if( item.name != null ) name = item.name.toString().toLowerCase();
                    var email = "";
                    if ( item.email != null ) email = item.email.toString().toLowerCase();
                    var address = "";
                    if ( item.address != null ) address = item.address.toString().toLowerCase();
                    var contact_number= "";
                    if ( item.contact_number != null ) contact_number = item.contact_number.toString().toLowerCase();
                    var contact_person = "";
                    if ( item.contact_person != null ) contact_person = item.contact_person.toString().toLowerCase();
                    var remarks = "";
                    if ( item.remarks != null ) remarks = item.remarks.toString().toLowerCase();
                    var status = "";
                    if ( item.status != null ) status = item.status.toString().toLowerCase();

                    var stringSearch = name + email+address +contact_number+contact_person+remarks+status;

                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.saveData = function (val, field, id) {

                var url = 'php/get_outletlist.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    // update operating label if opening date changed
                    if (field === 'opening_date') {
                        angular.forEach($scope.outlets, function(o) {
                            if (o.id == id) {
                                o.operating_label = formatOperatingLabel(val);
                            }
                        });
                    }
                    toaster.pop('success', 'Success', 'Outlet tersimpan');
                    //console.log("stock saved");
                });
            }

            $scope.createOutlet = function () {
                $scope.openCreate = !$scope.openCreate;
            }

            $scope.openPerformanceSetting = function(outlet) {
                if (!outlet || !outlet.id) return;
                $state.go('app.outletperformance', { outletId: outlet.id });
            };

            $scope.openOutletEdit = function(outlet) {
                if (!outlet || !outlet.id) return;
                $state.go('app.outletedit', { outletId: outlet.id });
            };

            $scope.saveOutlet = function () {
                var myJSONString = JSON.stringify($scope.new);
                var myEscapedJSONString = encodeURIComponent(myJSONString);
                var url = 'php/get_outletlist.php?f=newOutlet&data='+myEscapedJSONString+'&user='+$scope.user.id;
                console.log(url);

                $http.get(url).success(function (data) {
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Outlet tersimpan');
                        $scope.new = $scope.blank;
                        $scope.openCreate = false;
                        listOutlet();
                    } else {
                        toaster.pop('error', 'Error', 'Something wrong.');
                    }
                    //console.log("stock saved");
                });
            }



        }]);

angular.module('RollRock')
    .controller('OutletEditController', ['$scope', '$http', '$q', '$state', '$stateParams', 'toaster',
        function ($scope, $http, $q, $state, $stateParams, toaster) {
            $scope.user = null;
            $scope.outlet = {};
            $scope.loading = false;
            $scope.saving = false;
            $scope.statuses = ['ACTIVE', 'INACTIVE'];

            var editableFields = [
                'name',
                'opening_date',
                'nett_revenue_target',
                'address',
                'contact_number',
                'contact_person',
                'primary_email',
                'email',
                'remarks',
                'status'
            ];

            $scope.goBack = function() {
                $state.go('app.outlet');
            };

            $scope.toggleStatus = function() {
                $scope.outlet.status = $scope.outlet.status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
            };

            function loadOutlet() {
                $scope.loading = true;
                $http.get('php/get_outletlist.php?f=readOutlet')
                    .success(function(data) {
                        $scope.loading = false;
                        var records = data && data.records ? data.records : [];
                        var found = null;
                        angular.forEach(records, function(row) {
                            if (String(row.id) === String($stateParams.outletId)) {
                                found = row;
                            }
                        });
                        if (!found) {
                            toaster.pop('error', 'Outlet tidak ditemukan', 'Data outlet tidak tersedia.');
                            $scope.goBack();
                            return;
                        }
                        $scope.outlet = angular.copy(found);
                        if (!$scope.outlet.status) $scope.outlet.status = 'ACTIVE';
                    })
                    .error(function() {
                        $scope.loading = false;
                        toaster.pop('error', 'Gagal load outlet', 'Data outlet tidak dapat dimuat.');
                    });
            }

            $scope.saveOutletEdit = function() {
                if (!$scope.outlet || !$scope.outlet.id) return;
                $scope.saving = true;
                var requests = [];
                angular.forEach(editableFields, function(field) {
                    var val = $scope.outlet[field] == null ? '' : $scope.outlet[field];
                    var url = 'php/get_outletlist.php?f=save&field=' + field
                        + '&val=' + encodeURIComponent(val)
                        + '&id=' + encodeURIComponent($scope.outlet.id);
                    requests.push($http.get(url));
                });
                $q.all(requests)
                    .then(function() {
                        $scope.saving = false;
                        toaster.pop('success', 'Tersimpan', 'Outlet berhasil diperbarui.');
                        $scope.goBack();
                    }, function() {
                        $scope.saving = false;
                        toaster.pop('error', 'Gagal simpan', 'Sebagian data outlet tidak tersimpan.');
                    });
            };

            $http.get('php/get_user.php').success(function(user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                if (String($scope.user.role_id) !== '1') {
                    $state.go('app.login');
                    return;
                }
                loadOutlet();
            });
        }]);

angular.module('RollRock')
    .controller('OutletPerformanceSettingController', ['$scope', '$http', '$state', '$stateParams', 'toaster',
        function ($scope, $http, $state, $stateParams, toaster) {
            $scope.user = null;
            $scope.outlets = [];
            $scope.model = {
                outlet_id: $stateParams.outletId || ""
            };
            $scope.setting = {};
            $scope.investments = [];
            $scope.investmentForm = {};
            $scope.loading = false;
            $scope.saving = false;
            $scope.savingInvestment = false;

            function selectedOutletName() {
                var name = '';
                angular.forEach($scope.outlets, function(outlet) {
                    if (String(outlet.id) === String($scope.model.outlet_id)) {
                        name = outlet.name;
                    }
                });
                return name;
            }

            $scope.selectedOutletName = selectedOutletName;

            $scope.goBack = function() {
                $state.go('app.outlet');
            };

            $scope.changeOutlet = function() {
                if (!$scope.model.outlet_id) return;
                $scope.loadSetting();
            };

            $scope.loadSetting = function() {
                if (!$scope.model.outlet_id) return;
                $scope.loading = true;
                var url = 'php/performance_report.php?f=getSettings&outlet=' + encodeURIComponent($scope.model.outlet_id);
                $http.get(url)
                    .success(function(data) {
                        $scope.loading = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal load setting', data && data.message ? data.message : 'Setting performance tidak dapat dimuat.');
                            return;
                        }
                        $scope.setting = data.setting || {};
                        $scope.investments = data.investments || [];
                        $scope.investmentForm = {};
                    })
                    .error(function(data) {
                        $scope.loading = false;
                        toaster.pop('error', 'Gagal load setting', data && data.message ? data.message : 'Setting performance tidak dapat dimuat.');
                    });
            };

            $scope.saveSetting = function() {
                if (!$scope.model.outlet_id) return;
                $scope.saving = true;
                var payload = angular.copy($scope.setting || {});
                payload.outlet_id = $scope.model.outlet_id;
                $http.post('php/performance_report.php?f=saveSettings', payload)
                    .success(function(data) {
                        $scope.saving = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal simpan', data && data.message ? data.message : 'Setting tidak tersimpan.');
                            return;
                        }
                        toaster.pop('success', 'Tersimpan', data.message || 'Setting performance tersimpan.');
                        $scope.loadSetting();
                    })
                    .error(function(data) {
                        $scope.saving = false;
                        toaster.pop('error', 'Gagal simpan', data && data.message ? data.message : 'Setting tidak tersimpan.');
                    });
            };

            $scope.editInvestment = function(row) {
                $scope.investmentForm = angular.copy(row || {});
            };

            $scope.totalInvestment = function() {
                var total = 0;
                angular.forEach($scope.investments || [], function(row) {
                    total += Number(row.amount || 0);
                });
                return total;
            };

            $scope.resetInvestmentForm = function() {
                $scope.investmentForm = {};
            };

            $scope.saveInvestment = function() {
                if (!$scope.model.outlet_id) return;
                var payload = angular.copy($scope.investmentForm || {});
                payload.outlet_id = $scope.model.outlet_id;
                $scope.savingInvestment = true;
                $http.post('php/performance_report.php?f=saveInvestment', payload)
                    .success(function(data) {
                        $scope.savingInvestment = false;
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal simpan investasi', data && data.message ? data.message : 'Investasi tidak tersimpan.');
                            return;
                        }
                        toaster.pop('success', 'Tersimpan', data.message || 'Investasi awal tersimpan.');
                        $scope.resetInvestmentForm();
                        $scope.loadSetting();
                    })
                    .error(function(data) {
                        $scope.savingInvestment = false;
                        toaster.pop('error', 'Gagal simpan investasi', data && data.message ? data.message : 'Investasi tidak tersimpan.');
                    });
            };

            $scope.deleteInvestment = function(row) {
                if (!row || !row.id) return;
                if (!confirm('Hapus investasi awal ini?')) return;
                $http.get('php/performance_report.php?f=deleteInvestment&id=' + encodeURIComponent(row.id))
                    .success(function(data) {
                        if (!data || data.success != 1) {
                            toaster.pop('error', 'Gagal hapus', data && data.message ? data.message : 'Investasi tidak terhapus.');
                            return;
                        }
                        toaster.pop('success', 'Terhapus', data.message || 'Investasi awal dihapus.');
                        $scope.loadSetting();
                    })
                    .error(function(data) {
                        toaster.pop('error', 'Gagal hapus', data && data.message ? data.message : 'Investasi tidak terhapus.');
                    });
            };

            $http.get('php/get_user.php').success(function(user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go('app.login');
                    return;
                }
                if (String($scope.user.role_id) !== '1') {
                    $state.go('app.login');
                    return;
                }
                $http.get('php/get_outletlist.php?f=readOutlet').success(function(data) {
                    $scope.outlets = data && data.records ? data.records : [];
                    if (!$scope.model.outlet_id && $scope.outlets.length) {
                        $scope.model.outlet_id = $scope.outlets[0].id;
                    }
                    $scope.loadSetting();
                });
            });
        }]);
