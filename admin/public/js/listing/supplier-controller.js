angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('SupplierController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.suppliers = [];
            $scope.model = {
                outlet: {}
            };

            $scope.qcksearch = {
                query:""
            };

            $scope.blank = {
                supplier_name:"",
                address:"",
                contact_number:"",
                contact_person:"",
                email:"",
                order_by:""
            };


            $scope.searchSupplier = searchSupplier;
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
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                        $state.go('app.login');
                    }
                    console.dir($scope.user);


                   listSupplier();


                });


            }

            function listSupplier() {
                var url = 'php/get_supplier.php?f=readSupplier';
                console.log(url);
                $scope.suppliers=[];

                $http.get(url).success(function(data){
                    $scope.suppliers = data.records;
                    console.dir($scope.suppliers);
                });
            }



            function searchSupplier(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var supplier_name = ""
                    if( item.supplier_name != null ) supplier_name = item.supplier_name.toString().toLowerCase();
                    var email = "";
                    if ( item.email != null ) email = item.email.toString().toLowerCase();
                    var address = "";
                    if ( item.address != null ) address = item.address.toString().toLowerCase();
                    var contact_number= "";
                    if ( item.contact_number != null ) contact_number = item.contact_number.toString().toLowerCase();
                    var contact_person = "";
                    if ( item.contact_person != null ) contact_person = item.contact_person.toString().toLowerCase();
                    var order_by = "";
                    if ( item.order_by != null ) order_by = item.order_by.toString().toLowerCase();

                    var stringSearch = supplier_name + email+address +contact_number+contact_person+order_by;

                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.saveData = function (val, field, id) {

                var url = 'php/get_supplier.php?f=save&field=' + field+"&val="+encodeURIComponent(val)+"&id="+id;
                console.log(url);

                $http.get(url).success(function (data) {
                    toaster.pop('success', 'Success', 'Supplier tersimpan');
                    //console.log("stock saved");
                });
            }

            $scope.createSupplier = function () {
                $scope.openCreate = !$scope.openCreate;
            }

            $scope.saveSupplier = function () {
                var myJSONString = JSON.stringify($scope.new);
                var myEscapedJSONString = encodeURIComponent(myJSONString);
                var url = 'php/get_supplier.php?f=newSupplier&data='+myEscapedJSONString+'&user='+$scope.user.id;
                console.log(url);

                $http.get(url).success(function (data) {
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Supplier tersimpan');
                        $scope.new = $scope.blank;
                        $scope.openCreate = false;
                        listSupplier();
                    } else {
                        toaster.pop('error', 'Error', 'Something wrong.');
                    }
                    //console.log("stock saved");
                });
            }



        }]);
