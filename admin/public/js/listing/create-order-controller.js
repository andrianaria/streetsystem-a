angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('CreateOrderController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', '$location',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, $location) {
            $scope.suppliers = [];
            $scope.model = {
                outlet: {}
            };

            $scope.qcksearch = {
                query:""
            };

            $scope.remarks = "-";


            $scope.searchIngredient = searchIngredient;
            $scope.fillStock = false;

            activate();

            function activate() {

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

                    var url = 'php/get_outlet.php';
                    console.log(url);
                    $scope.outletList=[];

                    $http.get(url).success(function(data){
                        if($scope.user.role_id == '1' || $scope.user.role_id == '4'  ) {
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

            $scope.checkChange = function(field) {
                if(field != null && field != "" && field > 0) {
                    $scope.enableButton = true;
                }
            }

            $scope.changeOutlet = function () {
                $scope.submitted = false;
                var outlet = $scope.model.outlet;
                getList(outlet);
            }

            function getList(outlet) {
                var url = 'php/get_orderlist.php?f=getOrderList&outlet=' + outlet;
                console.log(url);
                $scope.ingredients = [];

                $http.get(url).success(function (data) {
                    $scope.ingredients = data.records;
                });
            }

            $scope.createStock = function () {
                var outlet = $scope.model.outlet;

                var url = 'php/get_stocklist.php?f=create&outlet=' + outlet+"&user="+$scope.user.id;
                console.log(url);

                $http.get(url).success(function (data) {
                    $scope.fillStock = true;
                    $scope.changeOutlet();
                });
            }

            function searchIngredient(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var product = ""
                    if( item.product != null ) product = item.product.toString().toLowerCase();
                    var supplier = "";
                    if ( item.supplier != null )supplier = item.supplier.toString().toLowerCase();
                    var stringSearch = product + supplier;
                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.getTotal = function(){
                var total = 0;
                if($scope.ingredients) {
                    for (var i = 0; i < $scope.ingredients.length; i++) {
                        var product = $scope.ingredients[i];
                        total += (product.price * product.quantity);
                    }
                }
                return total;
            }

            $scope.submitOrder = function() {
                if($scope.ingredients) {
                    var supplier_id = "";
                    var result = [];
                    var orderArray = [];
                    var total = [];
                    var total_amount = 0;
                    for (var i = 0; i < $scope.ingredients.length; i++) {
                        var product = $scope.ingredients[i];
                        if(supplier_id != "" && supplier_id != product.supplier_id) {
                            orderArray.push(result);
                            total.push({
                                supplier_id: supplier_id,
                                total_amount: total_amount,
                            });
                            total_amount = 0;
                            result = [];
                        }
                        supplier_id = product.supplier_id;
                        if(product.quantity > 0) {
                            result.push(product);
                            total_amount += (product.quantity * product.price);
                        }
                    }
                    orderArray.push(result);
                    total.push({
                        supplier_id: supplier_id,
                        total_amount: total_amount,
                    });
                    //console.dir(orderArray);

                    $scope.stringDate = $scope.getDate();

                    $http({
                        method: 'POST',
                        url: "php/get_orderlist.php?f=submitOrder&outlet=" + $scope.model.outlet+"&date="+$scope.stringDate+"&user="+$scope.user.id,
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        data: {
                            order: orderArray,
                            total: total,
                            remarks: $scope.remarks,
                        }
                    })
                    .success(function (data) {
                        console.dir(data);
                        if(data == "") {
                            toaster.pop('success', 'Success', 'Order Terkirim');
                            $scope.enableButton = false;
                            $window.location.href = '#/Roll&amp;Rock/order';
                        } else {
                            toaster.pop('error', 'Order tidak terkirim', data);
                            $scope.enableButton = true;
                        }
                    });
                }
            }

            $scope.getDate = function() {
                var date = new Date();
                var mo = date.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var dt = date.getDate();
                if(dt < 10) {
                    dt = "0"+dt;
                }
                return date.getFullYear() +"-"+mo+"-"+dt;
            }

        }]);
