angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('PendingSOController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.list = [];
            $scope.searchStock = searchStock;
            $scope.type = [
                "default", "outlet"
            ];
            $scope.delivery = [
                "finished", "void"
            ];
            $scope.status = [
                "active", "pending", "void"
            ]

            activate();
            function activate() {
                $scope.qcksearch = {
                    query:""
                };
                $scope.input = [];
                //$scope.type = 'INCOME';
                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    getReportData();
                });
            }

            function searchStock(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var code = ""
                    if( item.code != null ) code = item.code.toString().toLowerCase();
                    var outlet = item.name != null ? item.name.toString().toLowerCase() : '';
                    var stringSearch = code + ' ' + outlet;
                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            function getReportData () {
                var url = "php/get_salesdata.php?f=getPendingSo";
                $http.get(url).success(function(data) {
                    $scope.list = data.records;
                });
            }

            $scope.saveChanges = function(row) {
                var shipping = parseFloat(row["shipping_charges"]);
                var total = parseFloat(row["shipping_charges"]) + parseFloat(row["subtotal_nett"]);
                row["total_bill"] = total;
                $http({
                    method: 'POST',
                    url: "php/get_salesdata.php?f=saveSalesOrder",
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    data: {
                        input: row
                    }
                })
                .success(function (data) {
                    toaster.pop('success', 'Success', 'Data tersimpan');
                    if (String(row.order_status).toLowerCase() === 'cancelled') {
                        var index = $scope.list.indexOf(row);
                        if (index !== -1) $scope.list.splice(index, 1);
                    }
                });
            }

        }]);
