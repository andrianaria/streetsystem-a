angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('OrderListController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', '$location',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, $location) {
            $scope.orders = [];
            $scope.model = {
                outlet: {}
            };
            $scope.qcksearch = {
                query:""
            };

            $scope.activeList = [
                {id : "1", name : "Aktif"},
                {id : "0", name : "Tidak Aktif"}
            ];


            $scope.searchOrder = searchOrder;
            activate();

            function activate() {
                $scope.qcksearch = {
                    query:""
                };

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;

                    if($scope.user == null || $scope.user.id == null ) {
                        $state.go('app.login');
                    }
                    var url = 'php/get_outlet.php';
                    console.log(url);
                    $scope.outletList=[];

                    $http.get(url).success(function(data){
                        if($scope.user.role_id == '1' || $scope.user.role_id == '4') {
                            $scope.outletList = data.records;
                        } else {
                            var res = $scope.user.outlet_id.split(",");
                            angular.forEach(res, function(outlet) {
                                angular.forEach(data.records, function (row) {
                                    if (row.id == outlet) {
                                        $scope.outletList.push(row);
                                    }
                                })
                            })
                        }
                        $scope.model.outlet = $scope.outletList[0].id;

                        $scope.changeOutlet();
                    });
                });
            }

            $scope.changeOutlet = function () {
                var outlet = $scope.model.outlet;
                var url = 'php/get_orderlist.php?f=getOrder&outlet='+outlet;
                console.log(url);

                $scope.orders = [];

                $http.get(url).success(function(data){
                    $scope.orders = data.records;
                    //console.dir($scope.orders);
                });
            }


            function searchOrder(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var number = ""
                    if( item.number != null ) number = item.number.toString().toLowerCase();
                    var supplier_name = "";
                    if ( item.supplier_name != null ) supplier_name = item.supplier_name.toString().toLowerCase();

                    var stringSearch = number + supplier_name;

                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.saveData = function (val, field, id) {
                var url = 'php/get_orderlist.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'Data diupdate');
                    $scope.changeOutlet();
                });
            }

            $scope.void = function (id) {
                var url = 'php/get_orderlist.php?f=void&id='+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'Order ini telah divoid dan info dikirimkan ke supplier');
                    $scope.changeOutlet();
                });
            }

        }]);
