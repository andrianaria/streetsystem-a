angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('OrderDetailsController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state ) {
            $scope.details = [];
            $scope.order = [];
            activate();

            function activate() {
                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;

                    if($scope.user == null || $scope.user.id == null ) {
                        $state.go('app.login');
                    }
                    var url = 'php/get_outletlist.php?f=getOutletData&outlet='+$scope.user.outlet_id;
                    console.log(url);
                    $http.get(url).success(function(data){
                        $scope.outlet = data.records;
                    });
                    $scope.getData();
                });
            }

            $scope.getData = function () {
                var id = $state.params['id'];
                var url = 'php/get_orderlist.php?f=getOrderParent&id='+id;
                console.log(url);

                $scope.order = [];

                $http.get(url).success(function(data){
                    $scope.order = data.records;
                });

                var url = 'php/get_orderlist.php?f=getOrderDetails&id='+id;
                console.log(url);

                $scope.details = [];

                $http.get(url).success(function(data){
                    $scope.details = data.records;
                });
            }

            $scope.saveDataDetail = function (detail, val, field, id) {
                detail.delivery_total = detail.delivery_quantity * detail.delivery_price;
                $scope.saveData(val,field,id);
                $scope.saveData(detail.delivery_total,'delivery_total',id);
                calculateTotal();
            }

            $scope.saveData = function ( val, field, id) {
                var url = 'php/get_orderlist.php?f=saveDetail&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    //toaster.pop('success', 'Success', 'Data tersimpan');
                    //console.log("stock saved");
                });
            }

            $scope.saveDataOrderParent = function (val, field, id) {
                $scope.saveDataOrder(val, field, id);
                calculateTotal();
            }

            $scope.saveDataOrder = function (val, field, id) {

                var url = 'php/get_orderlist.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'Data tersimpan');
                    //console.log("stock saved");
                });
            }

            function calculateTotal() {
                var total = 0;
                if($scope.details) {
                    for (var i = 0; i < $scope.details.length; i++) {
                        var product = $scope.details[i];
                        total += (product.delivery_total);
                    }
                }
                total = total + parseFloat($scope.order[0].shipping_fee) + parseFloat($scope.order[0].other_fee) - parseFloat($scope.order[0].discount);
                $scope.order[0].delivery_total = total;
                $scope.saveDataOrder($scope.order[0].delivery_total, 'delivery_total', $scope.order[0].order_id);
            }
        }]);
