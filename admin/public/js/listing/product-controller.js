angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('ProductController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.products = [];
            $scope.suppliers = [];
            $scope.model = {
                outlet: {}
            };



            $scope.qcksearch = {
                query:""
            };

            $scope.blank = {
                ingredient_name:"",
                supplier_id:"",
                min_stock:0,
                order_stock:0,
                price:0,
                unit:"",
                remarks:""
            };
            $scope.activeList = [
                {id : "1", name : "Aktif"},
                {id : "0", name : "Tidak Aktif"}
            ];


            $scope.searchProduct = searchProduct;
            $scope.openCreate = false;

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

                        var url = 'php/get_supplier.php?f=readSupplierDropdown';
                        console.log(url);
                        $scope.supplierList=[];

                        $http.get(url).success(function(data){
                            $scope.supplierList = data.records;
                            //console.log($scope.supplierList);
                            $scope.changeOutlet();
                        });

                    });



                });

            }

            $scope.changeOutlet = function () {
                var outlet = $scope.model.outlet;
                var url = 'php/get_product.php?f=readProduct&outlet='+outlet;
                console.log(url);

                $scope.ingredients = [];

                $http.get(url).success(function(data){
                    $scope.ingredients = data.records;
                    console.dir($scope.ingredients);
                });
            }


            function searchProduct(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var ingredient_name = ""
                    if( item.ingredient_name != null ) ingredient_name = item.ingredient_name.toString().toLowerCase();
                    var supplier_name = "";
                    if ( item.supplier_name != null ) supplier_name = item.supplier_name.toString().toLowerCase();
                    var unit = "";
                    if ( item.unit != null ) unit = item.unit.toString().toLowerCase();
                    var remarks = "";
                    if ( item.remarks != null ) remarks = item.remarks.toString().toLowerCase();


                    var stringSearch = ingredient_name + supplier_name+unit +remarks;

                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.saveData = function (val, field, id) {

                var url = 'php/get_product.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'Produk tersimpan');
                    //console.log("stock saved");
                });
            }

            $scope.createProduct = function () {
                $scope.openCreate = !$scope.openCreate;
            }

            $scope.saveIngredient = function () {
                var outlet = $scope.model.outlet;

                var myJSONString = JSON.stringify($scope.new);
                var myEscapedJSONString = encodeURIComponent(myJSONString);
                var url = 'php/get_product.php?f=newProduct&data='+myEscapedJSONString+'&outlet='+outlet+'&user='+$scope.user.id;
                console.log(url);

                $http.get(url).success(function (data) {
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Product tersimpan');
                        $scope.new = $scope.blank;
                        $scope.openCreate = false;
                        $scope.changeOutlet();
                    } else {
                        toaster.pop('error', 'Error', 'Something wrong.');
                    }
                    //console.log("stock saved");
                });
            }



        }]);
