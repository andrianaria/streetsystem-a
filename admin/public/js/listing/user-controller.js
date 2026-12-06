angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('UserController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.suppliers = [];
            $scope.model = {
                outlet: {}
            };

            $scope.qcksearch = {
                query:""
            };

            $scope.filters = {
                active: "1",
                role_id: "",
                outlet_id: ""
            };

            $scope.blank = {
                user_id:"",
                user_password:"",
                outlet_id:[],
                role_id:"3",
                name:""
            };

            $scope.activeList = [
                {id : "1", name : "Aktif"},
                {id : "0", name : "Tidak Aktif"}
            ];

            $scope.searchUser = searchUser;
            $scope.openCreate = false;

            activate();

            function activate() {

                $scope.new = angular.copy($scope.blank);

                $scope.qcksearch = {
                    query:""
                };
                $scope.filters = {
                    active: "1",
                    role_id: "",
                    outlet_id: ""
                };

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    if($scope.user.role_id != '1' ) {
                        $state.go('app.login');
                    }
                    console.dir($scope.user);

                    var url = 'php/get_outlet.php?all=1';
                    console.log(url);
                    $scope.outletList=[];

                    $http.get(url).success(function(data){
                        $scope.outletList = data && data.records ? data.records : [];
                        angular.forEach($scope.outletList, function(outlet) {
                            outlet.id = String(outlet.id);
                        });
                    }).error(function() {
                        $scope.outletList = [];
                        toaster.pop('error', 'Error', 'Daftar outlet tidak dapat dimuat.');
                    });

                    var url = 'php/get_userlist.php?f=readRole';
                    console.log(url);
                    $scope.roleList=[];

                    $http.get(url).success(function(data){
                        $scope.roleList = data.records;
                        angular.forEach($scope.roleList, function(role) {
                            role.id = String(role.id);
                        });
                        console.dir($scope.roleList);
                    });

                   listUser();


                });


            }

            function listUser() {
                var url = 'php/get_userlist.php?f=readUser';
                console.log(url);
                $scope.users=[];

                $http.get(url).success(function(data){
                    $scope.users = data.records;
                    angular.forEach($scope.users, function(user) {
                        user.outlet_id = normalizeOutletList(user.outlet_id);
                        user.role_id = normalizeRoleId(user.effective_role_id || user.role_id);
                        user.active = user.active === null || user.active === undefined ? "1" : String(user.active);
                    });
                    console.dir($scope.users);
                });
            }

            function normalizeOutletList(value) {
                if (angular.isArray(value)) return value.map(function(v) { return String(v); });
                if (value === null || value === undefined || value === '') return [];
                return String(value).split(',').map(function(v) {
                    return v.trim();
                }).filter(function(v) {
                    return v !== '';
                });
            }

            function normalizeRoleId(value) {
                value = String(value || '');
                if (value !== '1' && value !== '2' && value !== '3' && value !== '5') {
                    return '3';
                }
                return value;
            }

            $scope.outletSummary = function(user) {
                if (!user) return '-';
                var assigned = normalizeOutletList(user.outlet_id);
                if (!assigned.length) return 'Belum ada outlet';
                var names = [];
                angular.forEach($scope.outletList || [], function(outlet) {
                    if (assigned.indexOf(String(outlet.id)) !== -1) {
                        names.push(outlet.name);
                    }
                });
                if (!names.length && user.outlet_name) return user.outlet_name;
                if (names.length <= 2) return names.join(', ');
                return names.slice(0, 2).join(', ') + ' +' + (names.length - 2) + ' outlet';
            };

            $scope.isOutletAssigned = function(user, outlet) {
                if (!user || !outlet) return false;
                return normalizeOutletList(user.outlet_id).indexOf(String(outlet.id)) !== -1;
            };

            $scope.toggleOutletAssignment = function(user, outlet) {
                if (!user || !outlet) return;
                var assigned = normalizeOutletList(user.outlet_id);
                var outletId = String(outlet.id);
                var idx = assigned.indexOf(outletId);
                if (idx === -1) {
                    assigned.push(outletId);
                } else {
                    assigned.splice(idx, 1);
                }
                user.outlet_id = assigned;
                user._outletDirty = true;
            };

            $scope.toggleOutletEditor = function(user) {
                if (!user) return;
                user._showOutletEditor = !user._showOutletEditor;
            };

            $scope.saveOutletAccess = function(user) {
                if (!user) return;
                $scope.saveData(user.outlet_id, 'outlet_id', user.user_id);
                user._outletDirty = false;
                user._showOutletEditor = false;
            };

            $scope.newOutletSummary = function() {
                return $scope.outletSummary($scope.new);
            };



            function searchUser(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var user_id = ""
                    if( item.user_id != null ) user_id = item.user_id.toString().toLowerCase();
                    var name = "";
                    if ( item.name != null ) name = item.name.toString().toLowerCase();

                    var roleName = "";
                    if (item.role_name != null) roleName = item.role_name.toString().toLowerCase();
                    var outletName = "";
                    if (item.outlet_name != null) outletName = item.outlet_name.toString().toLowerCase();
                    var stringSearch = user_id + name + roleName + outletName;

                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                if($scope.filters.active !== "") {
                    if(String(item.active) !== String($scope.filters.active)) {
                        return false;
                    }
                }
                if($scope.filters.role_id !== "") {
                    if(String(item.role_id) !== String($scope.filters.role_id)) return false;
                }
                if($scope.filters.outlet_id !== "") {
                    if(normalizeOutletList(item.outlet_id).indexOf(String($scope.filters.outlet_id)) === -1) return false;
                }

                return true;
            }

            $scope.saveData = function (val, field, id) {
                if (field === 'outlet_id') {
                    val = angular.toJson(normalizeOutletList(val));
                }
                if (field === 'role_id') {
                    val = normalizeRoleId(val);
                }

                var url = 'php/get_userlist.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+encodeURIComponent(id);
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'User tersimpan');
                });
            }

            $scope.createUser = function () {
                $scope.openCreate = !$scope.openCreate;
            }

            $scope.saveUser = function () {
                $scope.new.outlet_id = normalizeOutletList($scope.new.outlet_id);
                var url = 'php/get_userlist.php?f=newUser&data='+JSON.stringify($scope.new);
                console.log(url);

                $http.get(url).success(function (data) {
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'User tersimpan');
                        $scope.new = angular.copy($scope.blank);
                        $scope.openCreate = false;
                        listUser();
                    } else {
                        toaster.pop('error', 'Error', 'Something wrong.');
                    }
                    //console.log("stock saved");
                });
            }



        }]);
